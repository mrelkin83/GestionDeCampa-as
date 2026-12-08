<?php

declare(strict_types=1);

/**
 * Prueba de carga HTTP concurrente sobre una base de escala nacional.
 *
 *   php scripts/carga-http.php --url=http://127.0.0.1:8082 --modo=envios --envios=5000 --concurrencia=50
 *
 * Modos (--modo):
 *   envios      N envios distintos de actas (POST /api/internal/preconteo/acta), cada uno con su
 *               uuid_cliente y el token de un testigo asignado a la mesa. Mide actas/s, p50/p95/p99.
 *   duplicados  K actas (--grupos, 200 por omision) enviadas CADA UNA --copias veces (5) a la vez con el
 *               mismo uuid_cliente. Comprueba en la base que quedo EXACTAMENTE un acta por uuid y
 *               que ninguna copia dio 5xx.
 *               Con --misma-mesa las copias llevan uuid DISTINTO pero la misma mesa y cargo (un testigo que
 *               reenvia una correccion mientras el primer envio sigue en curso): comprueba que no haya
 *               5xx y que las versiones asignadas sean distintas y consecutivas.
 *   validar     validaciones concurrentes de actas REPORTADA de un departamento (--depto, el mayor por
 *               omision) por un administrador. Mide bloqueos/interbloqueos y comprueba despues que
 *               los agregados del departamento coinciden con la suma real de las actas VALIDADA.
 *   mixto       envios + validaciones a la vez.
 *
 * Otras opciones:
 *   --concurrencia=50   peticiones en vuelo. --envios=5000. --semilla=1.
 *   --foto=ruta.jpg     adjunta esa foto a cada envio (por omision, sin fotos).
 *   --tokens=ruta       tokens.json generado por generar-escenario-nacional.php (storage/carga/tokens.json).
 *   --etiqueta=E        nombre del informe: storage/carga/carga-E.json y .md.
 *   --help              esta ayuda.
 *
 * Debe ejecutarse desde la copia de carga (la base debe terminar en _carga). Escribe actas y
 * validaciones en esa base. Lee los contadores de bloqueos de InnoDB antes y despues.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();
App\Core\Env::load($base . '/.env');

$o = getopt('', ['url:', 'modo::', 'envios::', 'concurrencia::', 'semilla::', 'foto::', 'tokens::', 'etiqueta::', 'grupos::', 'copias::', 'misma-mesa', 'depto::', 'validaciones::', 'help']);

if (isset($o['help']) || !isset($o['url'])) {
    $cab = (string) file_get_contents(__FILE__);
    preg_match('/\/\*\*(.*?)\*\//s', $cab, $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(isset($o['help']) ? 0 : 1);
}

set_time_limit(0);
ini_set('memory_limit', '2G');

$bd = (string) App\Core\Env::get('DB_DATABASE');

if (!str_ends_with($bd, '_carga')) {
    fwrite(STDERR, "ABORTADO: la base '{$bd}' no termina en _carga.\n");
    exit(1);
}

$url = rtrim((string) $o['url'], '/');
$modo = (string) ($o['modo'] ?? 'envios');
$N = max(1, (int) ($o['envios'] ?? 5000));
$C = max(1, (int) ($o['concurrencia'] ?? 50));
$semilla = (int) ($o['semilla'] ?? 1);
$etiqueta = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($o['etiqueta'] ?? $modo));
$foto = isset($o['foto']) ? base64_encode((string) file_get_contents((string) $o['foto'])) : null;
mt_srand($semilla);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', App\Core\Env::get('DB_HOST', '127.0.0.1'), (int) App\Core\Env::get('DB_PORT', 3306), $bd),
    (string) App\Core\Env::get('DB_USERNAME', 'root'),
    (string) App\Core\Env::get('DB_PASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function dec(string $m): void
{
    fwrite(STDOUT, $m . "\n");
}

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function percentil(array $v, float $p): float
{
    if ($v === []) {
        return 0.0;
    }

    sort($v);

    return $v[max(0, min(count($v) - 1, (int) ceil($p / 100 * count($v)) - 1))];
}

/** @return array<string, int> contadores de InnoDB (acumulados del servidor) */
function contadores(PDO $pdo): array
{
    $r = [];

    foreach ($pdo->query("SHOW GLOBAL STATUS WHERE Variable_name IN ('Innodb_row_lock_waits', 'Innodb_row_lock_time', 'Innodb_row_lock_current_waits', 'Threads_connected', 'Max_used_connections')")->fetchAll() as $f) {
        $r[$f['Variable_name']] = (int) $f['Value'];
    }

    try {
        foreach ($pdo->query("SELECT NAME, COUNT FROM information_schema.INNODB_METRICS WHERE NAME IN ('lock_deadlocks', 'lock_timeouts')")->fetchAll() as $f) {
            $r[$f['NAME']] = (int) $f['COUNT'];
        }
    } catch (PDOException) {
        // Sin privilegio PROCESS (usuario de ejecucion de produccion): no hay contador de interbloqueos.
    }

    return $r;
}

/**
 * Ejecuta las peticiones con curl_multi y devuelve una fila por peticion.
 *
 * @param list<array{metodo: string, ruta: string, cuerpo: ?string, token: string, tag: string}> $peticiones
 * @return array{filas: list<array<string, mixed>>, segundos: float}
 */
function ejecutar(array $peticiones, string $url, int $concurrencia): array
{
    $mh = curl_multi_init();
    $activos = [];
    $filas = [];
    $i = 0;
    $n = count($peticiones);
    $t0 = microtime(true);

    while ($i < $n || $activos !== []) {
        while ($i < $n && count($activos) < $concurrencia) {
            $p = $peticiones[$i];
            $ch = curl_init($url . $p['ruta']);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $p['metodo'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $p['token']],
            ]);

            if ($p['cuerpo'] !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $p['cuerpo']);
            }

            curl_multi_add_handle($mh, $ch);
            $activos[spl_object_id($ch)] = [$ch, $i];
            ++$i;
        }

        do {
            $estado = curl_multi_exec($mh, $corriendo);
        } while ($estado === CURLM_CALL_MULTI_PERFORM);

        while (($info = curl_multi_info_read($mh)) !== false) {
            $ch = $info['handle'];
            [, $idx] = $activos[spl_object_id($ch)];
            $cuerpo = (string) curl_multi_getcontent($ch);
            $filas[$idx] = [
                'i' => $idx, 'tag' => $peticiones[$idx]['tag'], 'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                'ms' => (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000,
                'error' => $info['result'] !== CURLE_OK ? curl_error($ch) : null,
                'duplicada' => str_contains($cuerpo, '"duplicada":true'),
                'cuerpo' => ($info['result'] === CURLE_OK && (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) >= 400) ? substr($cuerpo, 0, 300) : '',
            ];
            curl_multi_remove_handle($mh, $ch);
            unset($activos[spl_object_id($ch)]);
        }

        if ($activos !== []) {
            curl_multi_select($mh, 0.2);
        }
    }

    curl_multi_close($mh);
    ksort($filas);

    return ['filas' => array_values($filas), 'segundos' => microtime(true) - $t0];
}

/** @param list<array<string, mixed>> $filas @return array<string, mixed> */
function resumir(array $filas, float $segundos): array
{
    $ok = array_values(array_filter($filas, static fn (array $f): bool => $f['error'] === null && $f['status'] > 0 && $f['status'] < 400));
    $msOk = array_column($ok, 'ms');
    $porEstado = [];

    foreach ($filas as $f) {
        $k = $f['error'] !== null ? 'curl:' . substr((string) $f['error'], 0, 40) : (string) $f['status'];
        $porEstado[$k] = ($porEstado[$k] ?? 0) + 1;
    }

    ksort($porEstado);

    return [
        'peticiones' => count($filas), 'segundos' => round($segundos, 2), 'por_segundo' => round(count($filas) / max(0.001, $segundos), 1),
        'exitosas' => count($ok), 'estados' => $porEstado,
        'p50' => round(percentil($msOk, 50), 1), 'p95' => round(percentil($msOk, 95), 1), 'p99' => round(percentil($msOk, 99), 1),
        'max' => round($msOk === [] ? 0 : max($msOk), 1), 'media' => round($msOk === [] ? 0 : array_sum($msOk) / count($msOk), 1),
        'muestras_error' => array_slice(array_values(array_filter(array_map(static fn (array $f): ?string => $f['cuerpo'] !== '' ? $f['status'] . ' ' . $f['cuerpo'] : ($f['error'] ?? null), $filas))), 0, 3),
    ];
}

$ruta = (string) ($o['tokens'] ?? $base . '/storage/carga/tokens.json');
$meta = json_decode((string) file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
$testigos = $meta['testigos'];
shuffle($testigos);
$presId = (int) $meta['presidencia_id'];
$gob = $meta['gobernacion_por_departamento'];
$cand = $meta['candidatos'];

/** Cuerpo de un envio valido: la suma de votos cuadra con los sufragantes. */
$cuerpoActa = static function (int $mesaId, int $cargoId, ?string $uuid = null) use ($cand, $foto): string {
    $votos = [];
    $suma = 0;

    foreach ($cand[$cargoId] ?? $cand[(string) $cargoId] as $cid) {
        $v = mt_rand(0, 60);
        $votos[] = ['candidate_id' => (int) $cid, 'votos' => $v];
        $suma += $v;
    }

    $nulos = mt_rand(0, 5);
    $blanco = mt_rand(0, 8);
    $nm = mt_rand(0, 3);
    $b = [
        'polling_table_id' => $mesaId, 'election_position_id' => $cargoId, 'total_sufragantes' => $suma + $nulos + $blanco + $nm,
        'votos_nulos' => $nulos, 'votos_no_marcados' => $nm, 'votos_blanco' => $blanco, 'resultados' => $votos,
        'uuid_cliente' => $uuid ?? uuid(), 'gps' => ['lat' => 4.6 + mt_rand(-1000, 1000) / 1000, 'lng' => -74.1 + mt_rand(-1000, 1000) / 1000], 'offline' => false,
    ];

    if ($foto !== null) {
        $b['imagenes_acta'] = [$foto];
    }

    return json_encode($b, JSON_THROW_ON_ERROR);
};

/** @return array{0: int, 1: int} [mesa, cargo] para el envio $k del testigo $t */
$escoger = static function (array $t, int $k) use ($presId, $gob): array {
    $mesa = $t['mesas'][$k % count($t['mesas'])];
    $cargo = (intdiv($k, count($t['mesas'])) % 2 === 0) ? $presId : (int) $gob[(string) $mesa[1]];

    return [(int) $mesa[0], $cargo];
};

$informe = ['modo' => $modo, 'base' => $bd, 'fecha' => date('c'), 'concurrencia' => $C, 'con_fotos' => $foto !== null];
$antes = contadores($pdo);
$recordsAntes = (int) $pdo->query('SELECT COUNT(*) FROM precount_records')->fetchColumn();

if ($modo === 'envios' || $modo === 'mixto') {
    $pet = [];

    for ($k = 0; $k < $N; ++$k) {
        $t = $testigos[$k % count($testigos)];
        [$mesa, $cargo] = $escoger($t, intdiv($k, count($testigos)) + 0);
        $pet[] = ['metodo' => 'POST', 'ruta' => '/api/internal/preconteo/acta', 'cuerpo' => $cuerpoActa($mesa, $cargo), 'token' => $t['token'], 'tag' => 'envio'];
    }

    if ($modo === 'mixto') {
        // Validaciones de actas REPORTADA del departamento mayor, mezcladas con los envios.
        $admin = json_decode((string) @file_get_contents($url . '/api/auth/login', false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAccept: application/json", 'content' => json_encode(['email' => 'admin@carga.test', 'password' => 'Carga#2026']), 'ignore_errors' => true]])), true);
        $tokenAdmin = (string) ($admin['data']['token'] ?? '');
        $ids = $pdo->query("SELECT id FROM precount_records WHERE estado = 'REPORTADA' AND version = 1 ORDER BY id LIMIT " . (int) max(1, intdiv($N, 5)))->fetchAll(PDO::FETCH_COLUMN);

        foreach ($ids as $id) {
            $pet[] = ['metodo' => 'POST', 'ruta' => "/api/internal/preconteo/acta/{$id}/validar", 'cuerpo' => json_encode(['accion' => 'VALIDAR']), 'token' => $tokenAdmin, 'tag' => 'validar'];
        }

        shuffle($pet);
    }

    dec("Enviando {$N} actas (modo {$modo}), concurrencia {$C}...");
    $r = ejecutar($pet, $url, $C);
    $informe['global'] = resumir($r['filas'], $r['segundos']);

    foreach (['envio', 'validar'] as $tag) {
        $f = array_values(array_filter($r['filas'], static fn (array $x): bool => $x['tag'] === $tag));

        if ($f !== []) {
            $informe[$tag] = resumir($f, $r['segundos']);
        }
    }
}

if ($modo === 'duplicados') {
    $K = max(1, (int) ($o['grupos'] ?? 200));
    $copias = max(2, (int) ($o['copias'] ?? 5));
    $pet = [];
    $uuids = [];

    $mismaMesa = isset($o['misma-mesa']);

    for ($g = 0; $g < $K; ++$g) {
        $t = $testigos[$g % count($testigos)];
        [$mesa, $cargo] = $escoger($t, intdiv($g, count($testigos)));
        $u = uuid();
        $uuids[] = $u;
        $cuerpo = $cuerpoActa($mesa, $cargo, $u);

        if ($mismaMesa) {
            array_pop($uuids);
        }

        // Las copias de un grupo van seguidas: con concurrencia suficiente llegan a la vez.
        for ($c = 0; $c < $copias; ++$c) {
            if ($mismaMesa) {
                $u = uuid();
                $uuids[] = $u;
                $cuerpo = $cuerpoActa($mesa, $cargo, $u);
            }

            $pet[] = ['metodo' => 'POST', 'ruta' => '/api/internal/preconteo/acta', 'cuerpo' => $cuerpo, 'token' => $t['token'], 'tag' => 'dup:' . $g];
        }
    }

    $r = ejecutar($pet, $url, max($C, $copias * 8));
    $informe['global'] = resumir($r['filas'], $r['segundos']);
    $creadas = array_filter($r['filas'], static fn (array $f): bool => $f['status'] === 201);
    $informe['respuestas_201'] = count($creadas);
    $informe['respuestas_200_duplicada'] = count(array_filter($r['filas'], static fn (array $f): bool => $f['status'] === 200 && $f['duplicada']));
    $informe['respuestas_5xx'] = count(array_filter($r['filas'], static fn (array $f): bool => $f['status'] >= 500));
    $marcas = implode(',', array_fill(0, count($uuids), '?'));
    $st = $pdo->prepare("SELECT uuid_cliente, COUNT(*) AS n FROM precount_records WHERE uuid_cliente IN ({$marcas}) GROUP BY uuid_cliente");
    $st->execute($uuids);
    $filasBd = $st->fetchAll();
    $informe['uuids_enviados'] = count($uuids);
    $informe['uuids_con_acta'] = count($filasBd);
    $informe['uuids_con_mas_de_una'] = count(array_filter($filasBd, static fn (array $f): bool => (int) $f['n'] > 1));
    $versionesDup = $pdo->prepare(
        "SELECT COUNT(*) FROM (SELECT polling_table_id, election_position_id, version FROM precount_records WHERE uuid_cliente IN ({$marcas}) GROUP BY 1, 2, 3 HAVING COUNT(*) > 1) t"
    );
    $versionesDup->execute($uuids);
    $informe['versiones_repetidas'] = (int) $versionesDup->fetchColumn();
}

if ($modo === 'validar') {
    $login = json_decode((string) @file_get_contents($url . '/api/auth/login', false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAccept: application/json", 'content' => json_encode(['email' => 'admin@carga.test', 'password' => 'Carga#2026']), 'ignore_errors' => true]])), true);
    $tokenAdmin = (string) ($login['data']['token'] ?? '');
    $depto = (int) ($o['depto'] ?? $pdo->query('SELECT mu.departamento_id FROM mesas m JOIN puestos_votacion p ON p.id = m.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1')->fetchColumn());
    $V = max(1, (int) ($o['validaciones'] ?? 300));
    $ids = $pdo->query(
        "SELECT r.id FROM precount_records r JOIN mesas m ON m.id = r.polling_table_id JOIN puestos_votacion p ON p.id = m.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id"
        . " WHERE r.estado = 'REPORTADA' AND r.version = 1 AND mu.departamento_id = {$depto} AND r.election_position_id = {$presId} ORDER BY r.id LIMIT {$V}"
    )->fetchAll(PDO::FETCH_COLUMN);
    $pet = [];

    foreach ($ids as $id) {
        $pet[] = ['metodo' => 'POST', 'ruta' => "/api/internal/preconteo/acta/{$id}/validar", 'cuerpo' => json_encode(['accion' => 'VALIDAR']), 'token' => $tokenAdmin, 'tag' => 'validar'];
    }

    dec('Validando ' . count($pet) . " actas REPORTADA del departamento {$depto} (concurrencia {$C})...");
    $r = ejecutar($pet, $url, $C);
    $informe['global'] = resumir($r['filas'], $r['segundos']);

    // Los agregados del departamento deben ser la suma real de las actas VALIDADA.
    $verdad = $pdo->query(
        "SELECT v.candidate_id, SUM(v.votos) AS votos FROM precount_records r JOIN precount_votes v ON v.precount_record_id = r.id JOIN mesas m ON m.id = r.polling_table_id"
        . " JOIN puestos_votacion p ON p.id = m.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id"
        . " WHERE r.estado = 'VALIDADA' AND r.election_position_id = {$presId} AND mu.departamento_id = {$depto} GROUP BY v.candidate_id ORDER BY 1"
    )->fetchAll();
    $agg = $pdo->query("SELECT candidate_id, votos FROM precount_aggregates WHERE scope_type = 'DEPARTAMENTO' AND scope_id = {$depto} AND election_position_id = {$presId} ORDER BY 1")->fetchAll();
    $a = array_column($agg, 'votos', 'candidate_id');
    $dif = [];

    foreach ($verdad as $f) {
        $esperado = (int) $f['votos'];
        $real = (int) ($a[$f['candidate_id']] ?? 0);

        if ($esperado !== $real) {
            $dif[] = ['candidato' => (int) $f['candidate_id'], 'esperado' => $esperado, 'agregado' => $real, 'faltan' => $esperado - $real];
        }
    }

    $informe['agregados_departamento_coinciden'] = $dif === [];
    $informe['agregados_diferencias'] = $dif;
}

$despues = contadores($pdo);
$informe['innodb'] = [
    'deadlocks' => ($despues['lock_deadlocks'] ?? 0) - ($antes['lock_deadlocks'] ?? 0),
    'lock_timeouts' => ($despues['lock_timeouts'] ?? 0) - ($antes['lock_timeouts'] ?? 0),
    'row_lock_waits' => ($despues['Innodb_row_lock_waits'] ?? 0) - ($antes['Innodb_row_lock_waits'] ?? 0),
    'row_lock_time_ms' => ($despues['Innodb_row_lock_time'] ?? 0) - ($antes['Innodb_row_lock_time'] ?? 0),
    'max_conexiones_usadas' => $despues['Max_used_connections'] ?? 0,
];
$informe['actas_creadas'] = (int) $pdo->query('SELECT COUNT(*) FROM precount_records')->fetchColumn() - $recordsAntes;

$dir = $base . '/storage/carga';
@mkdir($dir, 0777, true);
file_put_contents("{$dir}/carga-{$etiqueta}.json", json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
dec(json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
