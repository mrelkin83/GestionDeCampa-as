<?php

declare(strict_types=1);

/**
 * Mide las consultas criticas del Dia D contra una base de escala nacional
 * (la generada por scripts/generar-escenario-nacional.php) y las analiza con
 * EXPLAIN / EXPLAIN ANALYZE.
 *
 *   php scripts/medir-consultas-nacional.php [--iteraciones=20] [--explain] [--etiqueta=antes]
 *                                            [--solo=texto] [--http=http://127.0.0.1:8082]
 *
 * Opciones:
 *   --iteraciones=N  repeticiones por caso (por omision 20; la primera es "fria" y cuenta).
 *   --explain        para cada caso, ejecuta EXPLAIN ANALYZE de sus sentencias mas lentas y
 *                    senala full scans, filesort y tablas temporales.
 *   --etiqueta=E     nombre del informe: storage/carga/medicion-E.md (y .json).
 *   --solo=TEXTO     solo los casos cuyo nombre contenga TEXTO.
 *   --http=URL       ademas mide, por HTTP y en serie (un cliente), los endpoints del tablero
 *                    (requiere la copia de carga servida por Apache/PHP y el usuario admin@carga.test).
 *   --help           esta ayuda.
 *
 * Debe ejecutarse desde la copia de carga (scripts/crear-entorno-carga.php): se niega
 * a correr si DB_DATABASE no termina en _carga. Solo lee, salvo "agregados.recalcular",
 * que reescribe de forma idempotente los agregados de un departamento.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Models\PrecountRecord;
use App\Models\TestigoAsignacion;
use App\Services\AgregadosService;
use App\Services\Autenticidad\AutenticidadConsultaService;
use App\Services\CargoTerritorioService;
use App\Services\CoberturaService;
use App\Services\NovedadService;

$o = getopt('', ['iteraciones::', 'explain', 'etiqueta::', 'solo::', 'http::', 'help']);

if (isset($o['help'])) {
    $cab = (string) file_get_contents(__FILE__);
    preg_match('/\/\*\*(.*?)\*\//s', $cab, $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(0);
}

App::boot($base);
set_time_limit(0);
ini_set('memory_limit', '2G');

$bd = (string) Config::get('database.connections.mysql.database');

if (!str_ends_with($bd, '_carga')) {
    fwrite(STDERR, "ABORTADO: la base '{$bd}' no termina en _carga.\n");
    exit(1);
}

$iter = max(1, (int) ($o['iteraciones'] ?? 20));
$explain = isset($o['explain']);
$etiqueta = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($o['etiqueta'] ?? 'medicion'));
$solo = (string) ($o['solo'] ?? '');
$db = Database::connection();
$db->enableQueryLog();

// ------------------------- parametros del escenario -------------------------
$cargoPres = (int) $db->selectOne("SELECT id FROM election_positions WHERE tipo = 'presidencia' ORDER BY id LIMIT 1")['id'];
$deptoGrande = $db->selectOne(
    'SELECT mu.departamento_id AS id, COUNT(*) AS n FROM mesas m JOIN puestos_votacion p ON p.id = m.puesto_votacion_id'
    . ' JOIN municipios mu ON mu.id = p.municipio_id GROUP BY mu.departamento_id ORDER BY n DESC LIMIT 1'
);
$muniGrande = $db->selectOne(
    'SELECT p.municipio_id AS id, COUNT(*) AS n FROM mesas m JOIN puestos_votacion p ON p.id = m.puesto_votacion_id GROUP BY p.municipio_id ORDER BY n DESC LIMIT 1'
);
$puestoMed = $db->selectOne('SELECT id FROM puestos_votacion WHERE numero_mesas = 9 ORDER BY id LIMIT 1') ?? $db->selectOne('SELECT id FROM puestos_votacion LIMIT 1');
$cargoGob = (int) $db->selectOne("SELECT id FROM election_positions WHERE tipo = 'gobernacion' AND departamento_id = ?", [(int) $deptoGrande['id']])['id'];
$campanaId = (int) $db->selectOne('SELECT id FROM campanas ORDER BY id LIMIT 1')['id'];
$mesaEj = $db->selectOne('SELECT m.id, a.user_id FROM mesas m JOIN testigo_asignaciones a ON a.mesa_id = m.id WHERE m.id = (SELECT MIN(id) + 777 FROM mesas) LIMIT 1');
$recordGrande = PrecountRecord::where('precount_records.election_position_id', '=', $cargoPres)
    ->where('precount_records.estado', '=', 'VALIDADA')->first();
$huella = (string) $db->selectOne('SELECT huella_formulario FROM acta_autenticidad ORDER BY id LIMIT 1 OFFSET 5000')['huella_formulario'];
$phash = $db->selectOne('SELECT phash, precount_evidence_id AS e, mesa_id FROM acta_autenticidad ORDER BY id LIMIT 1 OFFSET 7000');
$hashImg = (string) $db->selectOne('SELECT hash_imagen FROM precount_evidence ORDER BY id LIMIT 1 OFFSET 9000')['hash_imagen'];

fwrite(STDOUT, sprintf(
    "Base %s | depto grande %d (%d mesas) | municipio grande %d (%d mesas) | presidencia %d | gobernacion %d | campana %d\n",
    $bd, $deptoGrande['id'], $deptoGrande['n'], $muniGrande['id'], $muniGrande['n'], $cargoPres, $cargoGob, $campanaId
));

$agg = new AgregadosService();
$cob = new CoberturaService();

$sqlAlertas = static fn (int $cargo): array => $db->select(
    'SELECT v.`severidad`, v.`tipo`, v.`mensaje`, v.`precount_record_id` AS acta_id, m.`numero` AS mesa'
    . ' FROM `precount_validations` v INNER JOIN `precount_records` r ON r.`id` = v.`precount_record_id`'
    . ' LEFT JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
    . ' WHERE v.`resuelta` = 0 AND r.`election_position_id` = ?'
    . " ORDER BY CASE v.`severidad` WHEN 'CRITICAL' THEN 0 WHEN 'WARNING' THEN 1 ELSE 2 END, v.`created_at` DESC LIMIT 10",
    [$cargo]
);

// ------------------------------- casos --------------------------------------
/** @var array<string, callable> $casos */
$casos = [
    'tablero.resultados DEPTO grande (presidencia)' => fn () => $agg->obtenerResultados('DEPARTAMENTO', (int) $deptoGrande['id'], $cargoPres),
    'tablero.infoAmbito DEPTO grande (presidencia)' => fn () => $agg->infoAmbito('DEPARTAMENTO', (int) $deptoGrande['id'], $cargoPres),
    'tablero.infoAmbito DEPTO grande (gobernacion)' => fn () => $agg->infoAmbito('DEPARTAMENTO', (int) $deptoGrande['id'], $cargoGob),
    'tablero.infoAmbito MUNICIPIO grande (presidencia)' => fn () => $agg->infoAmbito('MUNICIPIO', (int) $muniGrande['id'], $cargoPres),
    'tablero.infoAmbito PUESTO (presidencia)' => fn () => $agg->infoAmbito('PUESTO', (int) $puestoMed['id'], $cargoPres),
    'tablero.resultados MUNICIPIO grande' => fn () => $agg->obtenerResultados('MUNICIPIO', (int) $muniGrande['id'], $cargoPres),
    'tablero.alertas sin resolver (cargo presidencia)' => fn () => $sqlAlertas($cargoPres),
    'tablero.cobertura nivel departamento (campana nacional)' => fn () => $cob->cobertura($campanaId, ['nivel' => 'departamento']),
    'tablero.llegadas (campana nacional, todos los puestos)' => fn () => $cob->llegadas($campanaId, []),
    'tablero.llegadas depto grande' => fn () => $cob->llegadas($campanaId, ['departamento_id' => (int) $deptoGrande['id']]),
    'tablero.novedades resumen' => fn () => (new NovedadService())->resumen(),
    'sse.instantanea DEPTO grande (resultados+info)' => function () use ($agg, $deptoGrande, $cargoPres): void {
        $agg->obtenerResultados('DEPARTAMENTO', (int) $deptoGrande['id'], $cargoPres);
        $agg->infoAmbito('DEPARTAMENTO', (int) $deptoGrande['id'], $cargoPres);
    },
    'agregados.recalcular acta VALIDADA (4 ambitos)' => fn () => $agg->recalcular($recordGrande),
    'storeActa.cubreMesa' => fn () => TestigoAsignacion::cubreMesa((int) $mesaEj['user_id'], (int) $mesaEj['id']),
    'storeActa.aplicaAMesa' => fn () => (new CargoTerritorioService())->aplicaAMesa($cargoPres, (int) $mesaEj['id']),
    'storeActa.siguienteVersion' => fn () => PrecountRecord::siguienteVersion((int) $mesaEj['id'], $cargoPres),
    'storeActa.mesa ya validada (MESA_DUPLICADA)' => fn () => PrecountRecord::where('precount_records.polling_table_id', '=', (int) $mesaEj['id'])
        ->where('precount_records.election_position_id', '=', $cargoPres)->where('precount_records.estado', '=', 'VALIDADA')->exists(),
    'autenticidad.huella_formulario de otra mesa' => fn () => $db->selectOne(
        'SELECT a.`mesa_id`, a.`election_position_id` FROM `acta_autenticidad` a'
        . ' WHERE a.`huella_formulario` = ? AND (a.`mesa_id` <> ? OR a.`election_position_id` <> ?) LIMIT 1',
        [$huella, 1, 1]
    ),
    'autenticidad.hash_imagen exacto' => fn () => $db->selectOne(
        'SELECT r.`polling_table_id` FROM `precount_evidence` e INNER JOIN `precount_records` r ON r.`id` = e.`precount_record_id`'
        . ' WHERE e.`hash_imagen` = ? AND r.`polling_table_id` <> ? LIMIT 1',
        [$hashImg, 1]
    ),
    'autenticidad.phash lectura acotada de 100.000 (antes)' => function () use ($db, $phash): void {
        $filas = $db->select(
            'SELECT `mesa_id`, `phash` FROM `acta_autenticidad` WHERE `phash` IS NOT NULL AND `mesa_id` <> ? AND `precount_evidence_id` <> ? LIMIT '
            . max(1, (int) Config::get('autenticidad.max_comparaciones', 100000)),
            [(int) $phash['mesa_id'], (int) $phash['e']]
        );
        $mejor = 999;

        foreach ($filas as $c) {
            $mejor = min($mejor, \App\Services\Autenticidad\HuellaImagen::hamming((string) $phash['phash'], (string) $c['phash']));
        }
    },
    'autenticidad.phash candidatas por bandas indexadas (actual)' => function () use ($phash): void {
        $svc = new \App\Services\Autenticidad\AutenticidadService();
        $m = new ReflectionMethod($svc, 'candidatasPorHuella');
        $m->setAccessible(true);
        $filas = $m->invoke($svc, (string) $phash['phash'], 8, (int) $phash['mesa_id'], (int) $phash['e']);
        $mejor = 999;

        foreach ($filas as $c) {
            $mejor = min($mejor, \App\Services\Autenticidad\HuellaImagen::hamming((string) $phash['phash'], (string) $c['phash']));
        }
    },
    'autenticidad.pagina resumen()' => fn () => (new AutenticidadConsultaService())->resumen(),
    'autenticidad.pagina listar() sin filtro' => fn () => (new AutenticidadConsultaService())->listar('', 1),
    'autenticidad.pagina listar(con_alertas)' => fn () => (new AutenticidadConsultaService())->listar('con_alertas', 1),
    'ia.lecturas pendientes (conteo)' => fn () => $db->selectOne("SELECT COUNT(*) AS n FROM precount_lecturas_ia WHERE estado = 'pendiente'"),
    'ia.reencolarPerdidas candidatas' => fn () => $db->select(
        'SELECT e.`id` FROM `precount_evidence` e WHERE e.`imagen_url` <> \'pendiente\' AND e.`created_at` <= ?'
        . ' AND NOT EXISTS (SELECT 1 FROM `precount_lecturas_ia` l WHERE l.`precount_evidence_id` = e.`id`'
        . " AND l.`modelo` = ? AND l.`estado` IN ('completada', 'rechazada', 'fallida')) ORDER BY e.`id` LIMIT 200",
        [date('Y-m-d H:i:s', time() - 600), 'carga-fake']
    ),
    'cola.reclamar trabajo (jobs vacia)' => fn () => $db->selectOne(
        'SELECT `id`, `payload`, `attempts` FROM `jobs` WHERE `queue` = ? AND `reserved_at` IS NULL AND `available_at` <= ? ORDER BY `id` LIMIT 1',
        ['ia', time()]
    ),
];

function percentil(array $v, float $p): float
{
    sort($v);
    $i = (int) ceil($p / 100 * count($v)) - 1;

    return $v[max(0, min(count($v) - 1, $i))];
}

$informe = [];

foreach ($casos as $nombre => $fn) {
    if ($solo !== '' && !str_contains($nombre, $solo)) {
        continue;
    }

    $ms = [];
    $sqlCaso = [];

    for ($i = 0; $i < $iter; ++$i) {
        $logAntes = count($db->queryLog());
        $t = hrtime(true);
        $fn();
        $ms[] = (hrtime(true) - $t) / 1e6;

        if ($i === $iter - 1) {
            $sqlCaso = array_slice($db->queryLog(), $logAntes);
        }
    }

    $fila = [
        'caso' => $nombre, 'n' => $iter, 'p50' => round(percentil($ms, 50), 1), 'p95' => round(percentil($ms, 95), 1),
        'max' => round(max($ms), 1), 'primera' => round($ms[0], 1), 'sentencias' => count($sqlCaso), 'explain' => [],
    ];

    if ($explain) {
        usort($sqlCaso, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
        $vistos = [];

        foreach ($sqlCaso as $q) {
            $clave = md5(substr($q['sql'], 0, 160));

            if (isset($vistos[$clave]) || count($vistos) >= 3) {
                continue;
            }

            $vistos[$clave] = true;
            $hall = [];

            try {
                $plan = $db->select('EXPLAIN ' . $q['sql'], $q['bindings']);

                foreach ($plan as $p) {
                    $extra = (string) ($p['Extra'] ?? '');

                    if (($p['type'] ?? '') === 'ALL' && (int) ($p['rows'] ?? 0) > 5000) {
                        $hall[] = "FULL SCAN {$p['table']} (~{$p['rows']} filas)";
                    }

                    if (str_contains($extra, 'filesort')) {
                        $hall[] = "filesort ({$p['table']})";
                    }

                    if (str_contains($extra, 'temporary')) {
                        $hall[] = "tabla temporal ({$p['table']})";
                    }
                }

                $ana = $db->select('EXPLAIN ANALYZE ' . $q['sql'], $q['bindings']);
                $texto = (string) reset($ana[0]);
            } catch (Throwable $e) {
                $texto = 'EXPLAIN fallo: ' . $e->getMessage();
            }

            $fila['explain'][] = [
                'ms' => $q['ms'], 'sql' => mb_substr(preg_replace('/\s+/', ' ', $q['sql']), 0, 400),
                'hallazgos' => array_values(array_unique($hall)), 'analyze' => mb_substr($texto, 0, 2500),
            ];
        }
    }

    $informe[] = $fila;
    fwrite(STDOUT, sprintf("%-62s p50 %8.1f  p95 %8.1f  max %8.1f ms  (1a %8.1f, %d sent.)\n", $nombre, $fila['p50'], $fila['p95'], $fila['max'], $fila['primera'], $fila['sentencias']));
}

// -------------------------------- HTTP --------------------------------------
$http = [];

if (isset($o['http'])) {
    $url = rtrim((string) $o['http'], '/');
    $cookie = tempnam(sys_get_temp_dir(), 'ck');
    $curl = static function (string $metodo, string $ruta, array $cab = [], ?string $cuerpo = null) use ($url, $cookie): array {
        $ch = curl_init($url . $ruta);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $cab,
            CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => false]);

        if ($cuerpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
        }

        $t = hrtime(true);
        $r = (string) curl_exec($ch);
        $ms = (hrtime(true) - $t) / 1e6;
        $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [$st, $ms, $r];
    };

    [, , $r] = $curl('POST', '/api/auth/login', ['Content-Type: application/json', 'Accept: application/json'], json_encode(['email' => 'admin@carga.test', 'password' => 'Carga#2026']));
    $j = json_decode($r, true);
    $token = (string) ($j['data']['token'] ?? $j['token'] ?? '');
    $auth = ['Authorization: Bearer ' . $token, 'Accept: application/json'];

    // Sesion web (formulario con CSRF).
    [, , $form] = $curl('GET', '/login');
    preg_match('/name="_token" value="([^"]+)"/', $form, $mt);
    $curl('POST', '/login', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['_token' => $mt[1] ?? '', 'email' => 'admin@carga.test', 'password' => 'Carga#2026']));

    $d = (int) $deptoGrande['id'];
    $m = (int) $muniGrande['id'];
    $endpoints = [
        'GET /dia-d (web, depto grande, presidencia)' => ['/dia-d?election_position_id=' . $cargoPres . '&scope_type=DEPARTAMENTO&scope_id=' . $d, []],
        'GET /api/preconteo/resultados DEPTO' => ['/api/preconteo/resultados?election_position_id=' . $cargoPres . '&scope_type=DEPARTAMENTO&scope_id=' . $d, $auth],
        'GET /api/preconteo/progreso (depto grande)' => ['/api/preconteo/progreso?election_position_id=' . $cargoPres . '&departamento_id=' . $d, $auth],
        'GET /api/preconteo/progreso (nacional)' => ['/api/preconteo/progreso?election_position_id=' . $cargoPres, $auth],
        'GET /api/preconteo/alertas (nacional)' => ['/api/preconteo/alertas?election_position_id=' . $cargoPres, $auth],
        'GET /api/preconteo/alertas (depto grande)' => ['/api/preconteo/alertas?election_position_id=' . $cargoPres . '&departamento_id=' . $d, $auth],
        'GET /api/internal/preconteo/actas estado=REPORTADA' => ['/api/internal/preconteo/actas?estado=REPORTADA&election_position_id=' . $cargoPres, $auth],
        'GET /api/internal/preconteo/actas sin filtros' => ['/api/internal/preconteo/actas', $auth],
        'GET /api/internal/preconteo/actas municipio grande' => ['/api/internal/preconteo/actas?municipality_id=' . $m . '&election_position_id=' . $cargoPres, $auth],
        'GET /dia-d/autenticidad' => ['/dia-d/autenticidad', []],
    ];
    $nh = max(3, min($iter, 10));

    foreach ($endpoints as $nombre => [$ruta, $cab]) {
        if ($solo !== '' && !str_contains($nombre, $solo)) {
            continue;
        }

        $ms = [];
        $st = 0;

        for ($i = 0; $i < $nh; ++$i) {
            [$st, $t] = $curl('GET', $ruta, $cab);
            $ms[] = $t;
        }

        $fila = ['caso' => $nombre, 'n' => $nh, 'status' => $st, 'p50' => round(percentil($ms, 50), 1), 'p95' => round(percentil($ms, 95), 1), 'max' => round(max($ms), 1)];
        $http[] = $fila;
        fwrite(STDOUT, sprintf("HTTP %-58s [%d] p50 %8.1f  p95 %8.1f  max %8.1f ms\n", $nombre, $st, $fila['p50'], $fila['p95'], $fila['max']));
    }

    @unlink($cookie);
}

// ------------------------------- informe ------------------------------------
$dir = $base . '/storage/carga';

if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

file_put_contents("{$dir}/medicion-{$etiqueta}.json", json_encode(['base' => $bd, 'fecha' => date('c'), 'casos' => $informe, 'http' => $http], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$md = "# Medicion {$etiqueta} ({$bd}, " . date('Y-m-d H:i') . ")\n\n| Caso | n | p50 ms | p95 ms | max ms | 1a ms | sentencias |\n|---|---|---|---|---|---|---|\n";

foreach ($informe as $f) {
    $md .= "| {$f['caso']} | {$f['n']} | {$f['p50']} | {$f['p95']} | {$f['max']} | {$f['primera']} | {$f['sentencias']} |\n";
}

if ($http !== []) {
    $md .= "\n| HTTP (1 cliente) | estado | n | p50 ms | p95 ms | max ms |\n|---|---|---|---|---|---|\n";

    foreach ($http as $f) {
        $md .= "| {$f['caso']} | {$f['status']} | {$f['n']} | {$f['p50']} | {$f['p95']} | {$f['max']} |\n";
    }
}

foreach ($informe as $f) {
    foreach ($f['explain'] as $e) {
        $md .= "\n### {$f['caso']} ({$e['ms']} ms)\n\n`{$e['sql']}`\n\nHallazgos: " . ($e['hallazgos'] === [] ? 'ninguno' : implode('; ', $e['hallazgos'])) . "\n\n```\n{$e['analyze']}\n```\n";
    }
}

file_put_contents("{$dir}/medicion-{$etiqueta}.md", $md);
fwrite(STDOUT, "\nInforme: {$dir}/medicion-{$etiqueta}.md\n");
