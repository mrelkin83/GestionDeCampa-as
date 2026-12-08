<?php

declare(strict_types=1);

/**
 * Generador de un escenario SINTETICO a escala nacional (Colombia ~ 120.000
 * mesas, ~ 13.000 puestos) para pruebas de carga. No usa datos reales.
 *
 *   php scripts/generar-escenario-nacional.php --bd=gestion_campanas_carga [opciones]
 *
 * Opciones:
 *   --bd=NOMBRE        base a crear/llenar. OBLIGATORIO y debe terminar en _carga.
 *   --recrear          DROP + CREATE de la base antes de generar.
 *   --mesas=120000     numero de mesas.
 *   --puestos=13000    numero de puestos (las mesas se reparten con una cola larga).
 *   --testigos=60000   testigos con usuario, perfil y asignacion (cada uno cubre ceil(mesas/testigos) mesas).
 *   --pct-actas=0      porcentaje de mesas con acta YA cargada en cada cargo (0, 50, 100...).
 *   --pct-validadas=50 de las actas cargadas, porcentaje en estado VALIDADA (5 % quedan OBSERVADA, el resto REPORTADA).
 *   --tokens=20000     tokens de API de testigos para la prueba HTTP (se escriben en storage/carga/tokens.json).
 *   --semilla=1        semilla de la parte pseudoaleatoria (la generacion es reproducible).
 *   --solo-actas       no toca la geografia: solo (re)genera actas (requiere --pct-actas > 0 y que no haya actas).
 *   --sin-esquema      no aplica esquema/semillas/migraciones (la base ya los tiene).
 *   --help             esta ayuda.
 *
 * Que crea: departamentos/municipios reales (semillas DANE), puestos y mesas
 * sinteticos, una eleccion con la Presidencia (nacional, 8 candidatos) y una
 * Gobernacion por departamento (6 candidatos), una campana nacional, usuarios
 * administrador (admin@carga.test) y coordinador (coord@carga.test) con clave
 * "Carga#2026", testigos asignados por mesa (70 % con llegada registrada) y,
 * segun --pct-actas, actas con votos, metadatos, evidencia (hash simulado, sin
 * archivos), autenticidad, lecturas IA, alertas, estado por mesa y agregados.
 *
 * Credenciales de MySQL: las del .env de la carpeta desde la que se ejecuta.
 * Jamas toca otra base que la indicada en --bd.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();
App\Core\Env::load($base . '/.env');
require __DIR__ . '/lib/sql.php';

set_time_limit(0);
ini_set('memory_limit', '2G');

$o = getopt('', ['bd:', 'recrear', 'mesas::', 'puestos::', 'testigos::', 'pct-actas::', 'pct-validadas::', 'tokens::', 'semilla::', 'solo-actas', 'sin-esquema', 'help']);

if (isset($o['help']) || !isset($o['bd'])) {
    $cab = file_get_contents(__FILE__);
    preg_match('/\/\*\*(.*?)\*\//s', (string) $cab, $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(isset($o['help']) ? 0 : 1);
}

$bd = (string) $o['bd'];

if (!preg_match('/^[A-Za-z0-9_]+_carga$/', $bd) || $bd === 'gestion_campanas') {
    fwrite(STDERR, "ERROR: --bd debe terminar en _carga (y no puede ser la base principal).\n");
    exit(1);
}

$M = max(100, (int) ($o['mesas'] ?? 120000));
$P = max(50, min($M, (int) ($o['puestos'] ?? 13000)));
$T = max(0, (int) ($o['testigos'] ?? 60000));
$pctActas = max(0, min(100, (int) ($o['pct-actas'] ?? 0)));
$pctVal = max(0, min(95, (int) ($o['pct-validadas'] ?? 50)));
$nTokens = max(0, (int) ($o['tokens'] ?? 20000));
$semilla = (int) ($o['semilla'] ?? 1);
$soloActas = isset($o['solo-actas']);

function dec(string $m): void
{
    fwrite(STDOUT, '[' . date('H:i:s') . "] {$m}\n");
}

$t0 = microtime(true);
$pdo = SqlLib::conectarServidor();
$id = '`' . $bd . '`';

if (isset($o['recrear'])) {
    $pdo->exec("DROP DATABASE IF EXISTS {$id}");
    dec("Base {$bd} eliminada.");
}

$pdo->exec("CREATE DATABASE IF NOT EXISTS {$id} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE {$id}");
$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
$pdo->exec("SET time_zone = '-05:00'");

if (!isset($o['sin-esquema'])) {
    SqlLib::aplicarEsquema($pdo, $base, 'dec');
}

mt_srand($semilla);
$ahora = date('Y-m-d H:i:s');
$val = static fn (string $sql, array $p = []): mixed => (function () use ($pdo, $sql, $p) {
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetchColumn();
})();
$rolId = static fn (string $n): int => (int) $val('SELECT id FROM roles WHERE name = ?', [$n]);

if (!$soloActas) {
    if ((int) $val('SELECT COUNT(*) FROM puestos_votacion') > 0) {
        fwrite(STDERR, "ERROR: la base ya tiene puestos. Use --recrear.\n");
        exit(1);
    }

    // ------------------------------------------------------------------
    // 1. Puestos: reparto con cola larga, las capitales grandes primero.
    // ------------------------------------------------------------------
    $munis = $pdo->query('SELECT id, codigo FROM municipios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $grandes = ['11001', '05001', '76001', '08001', '13001', '68001', '23001', '54001', '66001', '17001'];
    $orden = [];
    $resto = [];

    foreach ($munis as $mu) {
        if (in_array($mu['codigo'], $grandes, true)) {
            $orden[array_search($mu['codigo'], $grandes, true)] = $mu;
        } else {
            $resto[] = $mu;
        }
    }

    ksort($orden);
    mt_srand($semilla);
    shuffle($resto);
    $orden = array_slice(array_merge(array_values($orden), $resto), 0, $P); // con pocos puestos no todos los municipios tienen
    $w = [];
    $suma = 0.0;

    foreach ($orden as $i => $mu) {
        $w[$i] = 1.0 / (($i + 1) ** 0.85);
        $suma += $w[$i];
    }

    $cuenta = [];
    $asignados = 0;

    foreach ($orden as $i => $mu) {
        $cuenta[$i] = max(1, (int) floor($P * $w[$i] / $suma));
        $asignados += $cuenta[$i];
    }

    for ($i = 0; $asignados < $P; $i = ($i + 1) % count($orden)) {
        ++$cuenta[$i];
        ++$asignados;
    }

    for ($i = 0; $asignados > $P; $i = ($i + 1) % count($orden)) {
        if ($cuenta[$i] > 1) {
            --$cuenta[$i];
            --$asignados;
        }
    }

    // Mesas por puesto: exponencial con media M/P, minimo 1, ajustado a M exacto.
    $mesasPuesto = [];
    $media = $M / $P;

    for ($i = 0; $i < $P; ++$i) {
        $u = max(1e-9, mt_rand() / mt_getrandmax());
        $mesasPuesto[$i] = max(1, min(120, (int) round(1 + (-log($u)) * ($media - 1))));
    }

    $s = array_sum($mesasPuesto);

    while ($s !== $M) {
        $k = mt_rand(0, $P - 1);

        if ($s < $M) {
            ++$mesasPuesto[$k];
            ++$s;
        } elseif ($mesasPuesto[$k] > 1) {
            --$mesasPuesto[$k];
            --$s;
        }
    }

    dec("Insertando {$P} puestos y {$M} mesas...");
    $pdo->beginTransaction();
    $n = 0;
    $filas = [];
    $meta = []; // [municipio_id, mesas]
    $ins = static function (PDO $pdo, string $cab, array $filas): void {
        if ($filas !== []) {
            $pdo->exec($cab . implode(',', $filas));
        }
    };

    foreach ($orden as $i => $mu) {
        for ($j = 0; $j < $cuenta[$i]; ++$j) {
            ++$n;
            $mp = $mesasPuesto[$n - 1];
            $lat = round(1.5 + mt_rand() / mt_getrandmax() * 9, 7);
            $lng = round(-77.5 + mt_rand() / mt_getrandmax() * 6, 7);
            $codigo = sprintf('S%s%05d', $mu['codigo'], $n);
            $filas[] = sprintf(
                "('%s', %d, 'Puesto sintetico %d', 'Calle %d # %d-%d', %d, %d, '%s', %s, %s, '%s', '%s')",
                $codigo, $mu['id'], $n, mt_rand(1, 99), mt_rand(1, 99), mt_rand(1, 99), $mp, $mp * 350,
                mt_rand(0, 9) < 7 ? 'urbana' : 'rural', $lat, $lng, $ahora, $ahora
            );
            $meta[$n] = $mp;

            if (count($filas) >= 1000) {
                $ins($pdo, 'INSERT INTO puestos_votacion (codigo, municipio_id, nombre, direccion, numero_mesas, votantes_habilitados, zona, latitud, longitud, created_at, updated_at) VALUES ', $filas);
                $filas = [];
            }
        }
    }

    $ins($pdo, 'INSERT INTO puestos_votacion (codigo, municipio_id, nombre, direccion, numero_mesas, votantes_habilitados, zona, latitud, longitud, created_at, updated_at) VALUES ', $filas);
    $pdo->commit();

    $puestoIds = $pdo->query('SELECT id FROM puestos_votacion ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->beginTransaction();
    $filas = [];

    foreach ($puestoIds as $k => $pid) {
        $mp = $meta[$k + 1];

        for ($j = 1; $j <= $mp; ++$j) {
            $filas[] = sprintf("('%03d', %d, %d, '%s', '%s')", $j, $pid, mt_rand(280, 420), $ahora, $ahora);

            if (count($filas) >= 5000) {
                $ins($pdo, 'INSERT INTO mesas (numero, puesto_votacion_id, votantes_habilitados, created_at, updated_at) VALUES ', $filas);
                $filas = [];
            }
        }
    }

    $ins($pdo, 'INSERT INTO mesas (numero, puesto_votacion_id, votantes_habilitados, created_at, updated_at) VALUES ', $filas);
    $pdo->commit();
    dec('Mesas insertadas: ' . $val('SELECT COUNT(*) FROM mesas'));

    // ------------------------------------------------------------------
    // 2. Eleccion, cargos, candidatos, campana, usuarios de gestion.
    // ------------------------------------------------------------------
    $pdo->exec("INSERT INTO elections (year, tipo, fecha, nombre, activa, created_at, updated_at) VALUES (2026, 'presidencial', '2026-05-31', 'Eleccion sintetica de carga', 1, '{$ahora}', '{$ahora}')");
    $eleccionId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO election_positions (election_id, tipo, nombre, nivel, departamento_id, created_at, updated_at) VALUES ({$eleccionId}, 'presidencia', 'Presidencia', 'nacional', NULL, '{$ahora}', '{$ahora}')");
    $presId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO election_positions (election_id, tipo, nombre, nivel, departamento_id, created_at, updated_at)"
        . " SELECT {$eleccionId}, 'gobernacion', CONCAT('Gobernacion de ', nombre), 'departamental', id, '{$ahora}', '{$ahora}' FROM departamentos"
    );
    $pdo->exec(
        "INSERT INTO candidates (election_position_id, nombre, partido_politico, numero_tarjeton, activo, created_at, updated_at)"
        . " SELECT p.id, CONCAT('Candidato ', n.i, ' (', p.nombre, ')'), CONCAT('Partido ', n.i), LPAD(n.i, 2, '0'), 1, '{$ahora}', '{$ahora}'"
        . " FROM election_positions p JOIN (SELECT 1 i UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8) n"
        . " ON n.i <= IF(p.tipo = 'presidencia', 8, 6) WHERE p.election_id = {$eleccionId}"
    );
    $pdo->exec("INSERT INTO cargos_electorales (nombre, tipo_eleccion, nivel, periodo_anos, created_at, updated_at) VALUES ('Presidente', 'presidencial', 'nacional', 4, '{$ahora}', '{$ahora}')");
    $cargoElId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO campanas (nombre, slug, cargo_electoral_id, fecha_eleccion, tipo_eleccion, departamento_id, candidato_nombre, estado, created_at, updated_at)"
        . " VALUES ('Campana nacional de carga', 'campana-nacional-carga', {$cargoElId}, '2026-05-31', 'primera_vuelta', NULL, 'Candidato 1', 'activa', '{$ahora}', '{$ahora}')"
    );
    $campanaId = (int) $pdo->lastInsertId();

    $hashClave = password_hash('Carga#2026', PASSWORD_BCRYPT, ['cost' => 10]);
    $hashTestigo = password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT, ['cost' => 4]);

    foreach ([['admin@carga.test', 'super_admin', 'Admin', 7000000001], ['coord@carga.test', 'coordinador', 'Coordinador', 7000000002]] as [$em, $rol, $nom, $doc]) {
        $st = $pdo->prepare("INSERT INTO users (email, password, first_name, last_name, document_type, document_number, role_id, is_active, created_at, updated_at) VALUES (?, ?, ?, 'Carga', 'CC', ?, ?, 1, ?, ?)");
        $st->execute([$em, $hashClave, $nom, (string) $doc, $rolId($rol), $ahora, $ahora]);
        $uid = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO campana_user (campana_id, user_id, role_id, is_active, fecha_asignacion, created_at, updated_at) VALUES ({$campanaId}, {$uid}, " . $rolId($rol === 'super_admin' ? 'admin_campana' : $rol) . ", 1, '{$ahora}', '{$ahora}', '{$ahora}')");
    }

    dec('Eleccion, cargos, candidatos, campana y usuarios de gestion creados.');

    // ------------------------------------------------------------------
    // 3. Testigos: usuarios, perfiles, vinculos y asignaciones por mesa.
    // ------------------------------------------------------------------
    if ($T > 0) {
        $rolTestigo = $rolId('testigo');
        $docBase = 9000000000;
        dec("Creando {$T} testigos...");
        $pdo->beginTransaction();
        $filas = [];

        for ($i = 1; $i <= $T; ++$i) {
            $doc = (string) ($docBase + $i);
            $filas[] = sprintf("('%s@testigos.invalid', '%s', 'Testigo', 'Carga %d', 'CC', '%s', %d, 1, '%s', '%s')", $doc, $hashTestigo, $i, $doc, $rolTestigo, $ahora, $ahora);

            if (count($filas) >= 5000) {
                $pdo->exec('INSERT INTO users (email, password, first_name, last_name, document_type, document_number, role_id, is_active, created_at, updated_at) VALUES ' . implode(',', $filas));
                $filas = [];
            }
        }

        if ($filas !== []) {
            $pdo->exec('INSERT INTO users (email, password, first_name, last_name, document_type, document_number, role_id, is_active, created_at, updated_at) VALUES ' . implode(',', $filas));
        }

        $pdo->commit();
        $rango = "u.document_number BETWEEN '" . ($docBase + 1) . "' AND '" . ($docBase + $T) . "'";
        $pdo->exec("INSERT INTO testigo_perfiles (campana_id, user_id, cedula, estado, created_at, updated_at) SELECT {$campanaId}, u.id, u.document_number, 'activo', '{$ahora}', '{$ahora}' FROM users u WHERE {$rango}");
        $pdo->exec("INSERT INTO campana_user (campana_id, user_id, role_id, is_active, fecha_asignacion, created_at, updated_at) SELECT {$campanaId}, u.id, {$rolTestigo}, 1, '{$ahora}', '{$ahora}', '{$ahora}' FROM users u WHERE {$rango}");

        $ratio = (int) ceil($M / $T);
        $pdo->exec('DROP TABLE IF EXISTS _gen_tu');
        $pdo->exec('CREATE TABLE _gen_tu (n INT NOT NULL PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL)');
        $pdo->exec("INSERT INTO _gen_tu SELECT ROW_NUMBER() OVER (ORDER BY u.id), u.id FROM users u WHERE {$rango}");
        $pdo->exec(
            "INSERT INTO testigo_asignaciones (campana_id, user_id, puesto_votacion_id, mesa_id, tipo, is_active, llegada_at, llegada_distancia_m, created_at, updated_at)"
            . " SELECT {$campanaId}, tu.user_id, t.puesto_id, t.mesa_id, 'principal', 1,"
            . " IF(MOD(CRC32(CONCAT(t.mesa_id, 'll', {$semilla})), 100) < 70, '{$ahora}', NULL),"
            . " IF(MOD(CRC32(CONCAT(t.mesa_id, 'll', {$semilla})), 100) < 70, MOD(CRC32(CONCAT(t.mesa_id, 'ds')), 300), NULL), '{$ahora}', '{$ahora}'"
            . " FROM (SELECT m.id AS mesa_id, m.puesto_votacion_id AS puesto_id, ROW_NUMBER() OVER (ORDER BY m.id) AS rn FROM mesas m) t"
            . " JOIN _gen_tu tu ON tu.n = FLOOR((t.rn - 1) / {$ratio}) + 1"
        );
        $pdo->exec('DROP TABLE IF EXISTS _gen_tu');
        dec('Testigos ' . $val('SELECT COUNT(*) FROM testigo_perfiles') . ', asignaciones ' . $val('SELECT COUNT(*) FROM testigo_asignaciones'));
    }
}

// ----------------------------------------------------------------------
// 4. Actas ya cargadas (en SQL puro: unos pocos INSERT ... SELECT por bloque).
// ----------------------------------------------------------------------
$campanaId = (int) $val('SELECT id FROM campanas ORDER BY id LIMIT 1');
$presId = (int) $val("SELECT id FROM election_positions WHERE tipo = 'presidencia' ORDER BY id LIMIT 1");
$adminId = (int) $val("SELECT id FROM users WHERE email = 'admin@carga.test'");

if ($pctActas > 0) {
    if ((int) $val('SELECT COUNT(*) FROM precount_records') > 0) {
        fwrite(STDERR, "ERROR: ya hay actas. Use --recrear.\n");
        exit(1);
    }

    $maxMesa = (int) $val('SELECT MAX(id) FROM mesas');
    $minMesa = (int) $val('SELECT MIN(id) FROM mesas');
    dec("Generando actas al {$pctActas} % de las mesas en 2 cargos (Presidencia y Gobernacion)...");

    $h = static fn (string $e, string $salt): string => "MOD(CRC32(CONCAT({$e}, '{$salt}', {$semilla})), 100)";

    foreach (['PRES', 'GOB'] as $tipoCargo) {
        for ($a = $minMesa; $a <= $maxMesa; $a += 15000) {
            $b = $a + 14999;
            $minRec = (int) $val('SELECT COALESCE(MAX(id), 0) FROM precount_records');
            $estadoExpr = "CASE WHEN {$h('m.id', 'e')} < {$pctVal} THEN 'VALIDADA' WHEN {$h('m.id', 'e')} < " . ($pctVal + 5) . " THEN 'OBSERVADA' ELSE 'REPORTADA' END";
            $cargoExpr = $tipoCargo === 'PRES' ? (string) $presId : 'g.id';
            $joinG = $tipoCargo === 'PRES' ? '' : " JOIN puestos_votacion pg ON pg.id = m.puesto_votacion_id JOIN municipios mg ON mg.id = pg.municipio_id JOIN election_positions g ON g.departamento_id = mg.departamento_id AND g.tipo = 'gobernacion'";
            $pdo->beginTransaction();
            $pdo->exec(
                "INSERT INTO precount_records (polling_table_id, election_position_id, version, uuid_cliente, total_sufragantes, votos_nulos, votos_blanco, blanco_reportado, votos_no_marcados, estado, created_at, updated_at)"
                . " SELECT m.id, {$cargoExpr}, 1, UUID(), 0, MOD(CRC32(CONCAT(m.id, 'n')), 6), MOD(CRC32(CONCAT(m.id, 'b')), 9), 1, MOD(CRC32(CONCAT(m.id, 'x')), 4),"
                . " {$estadoExpr}, DATE_SUB('{$ahora}', INTERVAL MOD(CRC32(CONCAT(m.id, 't')), 600) MINUTE), '{$ahora}'"
                . " FROM mesas m{$joinG} WHERE m.id BETWEEN {$a} AND {$b} AND {$h('m.id', 'p' . $tipoCargo)} < {$pctActas}"
            );
            $pdo->exec(
                "INSERT INTO precount_votes (precount_record_id, candidate_id, votos, created_at, updated_at)"
                . " SELECT r.id, c.id, FLOOR(POW(MOD(CRC32(CONCAT(r.id, '-', c.id, {$semilla})), 1000) / 1000, 2) * 70) + 3, '{$ahora}', '{$ahora}'"
                . " FROM precount_records r JOIN candidates c ON c.election_position_id = r.election_position_id WHERE r.id > {$minRec}"
            );
            // Sufragantes cuadran con la suma; las OBSERVADA llevan 7 de mas (SUMA_INVALIDA).
            $pdo->exec(
                "UPDATE precount_records r JOIN (SELECT precount_record_id, SUM(votos) s FROM precount_votes WHERE precount_record_id > {$minRec} GROUP BY precount_record_id) v ON v.precount_record_id = r.id"
                . " SET r.total_sufragantes = v.s + r.votos_nulos + r.votos_blanco + r.votos_no_marcados + IF(r.estado = 'OBSERVADA', 7, 0) WHERE r.id > {$minRec}"
            );
            $pdo->exec(
                "INSERT INTO precount_metadata (precount_record_id, reportado_por_usuario_id, rol, dispositivo, offline, sincronizado_at, created_at, updated_at)"
                . " SELECT r.id, COALESCE(a.user_id, {$adminId}), 'testigo', 'carga-sintetica', 0, r.created_at, r.created_at, r.created_at"
                . " FROM precount_records r LEFT JOIN testigo_asignaciones a ON a.mesa_id = r.polling_table_id AND a.tipo = 'principal' WHERE r.id > {$minRec}"
            );
            $pdo->exec(
                "INSERT INTO precount_evidence (precount_record_id, imagen_url, thumbnail_url, hash_imagen, legible, procesado, tamanio_kb, created_at, updated_at)"
                . " SELECT r.id, CONCAT('carga/', r.id, '.jpg'), NULL, SHA2(CONCAT(r.id, 'img', {$semilla}), 256), 1, 1, 180, r.created_at, r.created_at FROM precount_records r WHERE r.id > {$minRec}"
            );
            $pdo->exec(
                "INSERT INTO acta_autenticidad (precount_evidence_id, precount_record_id, mesa_id, election_position_id, qr_texto, qr_valido, huella_formulario, huella_copia, phash, estado, created_at, updated_at)"
                . " SELECT e.id, r.id, r.polling_table_id, r.election_position_id, TO_BASE64(UNHEX(MD5(CONCAT(r.id, 'q')))), 1,"
                . " MD5(CONCAT(r.polling_table_id, '-', r.election_position_id)), MD5(CONCAT(r.id, 'c')), SHA2(CONCAT(r.id, 'ph', {$semilla}), 256), 'procesada', r.created_at, r.created_at"
                . " FROM precount_records r JOIN precount_evidence e ON e.precount_record_id = r.id WHERE r.id > {$minRec}"
            );
            $pdo->exec(
                "INSERT INTO precount_lecturas_ia (precount_evidence_id, precount_record_id, modelo, estado, coincide, legibilidad, created_at, updated_at)"
                . " SELECT e.id, r.id, 'carga-fake', IF({$h('r.id', 'ia')} < 8, 'pendiente', 'completada'), IF({$h('r.id', 'ia')} < 8, NULL, 1),"
                . " IF({$h('r.id', 'ia')} < 8, NULL, 'buena'), r.created_at, r.created_at"
                . " FROM precount_records r JOIN precount_evidence e ON e.precount_record_id = r.id WHERE r.id > {$minRec}"
            );
            // Alertas: CRITICAL para las observadas, WARNING (foto duplicada) para el 3 % de las reportadas.
            $pdo->exec(
                "INSERT INTO precount_validations (precount_record_id, tipo, severidad, mensaje, resuelta, created_at, updated_at)"
                . " SELECT r.id, IF(r.estado = 'OBSERVADA', 'SUMA_INVALIDA', 'FOTO_DUPLICADA'), IF(r.estado = 'OBSERVADA', 'CRITICAL', 'WARNING'), 'Alerta sintetica de carga', 0, r.created_at, r.created_at"
                . " FROM precount_records r WHERE r.id > {$minRec} AND (r.estado = 'OBSERVADA' OR (r.estado = 'REPORTADA' AND {$h('r.id', 'w')} < 3))"
            );
            $pdo->exec(
                "INSERT INTO mesa_cargo_status (mesa_id, cargo_id, estado, precount_record_id, reportada_at, validada_at, created_at, updated_at)"
                . " SELECT r.polling_table_id, r.election_position_id, r.estado, r.id, r.created_at, IF(r.estado = 'VALIDADA', r.created_at, NULL), r.created_at, r.created_at"
                . " FROM precount_records r WHERE r.id > {$minRec}"
            );
            $pdo->commit();
        }

        dec("  cargo {$tipoCargo}: actas totales " . $val('SELECT COUNT(*) FROM precount_records'));
    }

    // Agregados de las actas VALIDADA, por ambito (lo que recalcula AgregadosService).
    dec('Calculando agregados...');
    $pdo->exec('DELETE FROM precount_aggregates');
    $pdo->exec('DELETE FROM precount_aggregate_totales');
    $joins = ' FROM precount_records r JOIN mesas m ON m.id = r.polling_table_id JOIN puestos_votacion p ON p.id = m.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id';

    foreach (['MESA' => 'm.id', 'PUESTO' => 'p.id', 'MUNICIPIO' => 'mu.id', 'DEPARTAMENTO' => 'mu.departamento_id'] as $ambito => $col) {
        $pdo->exec(
            "INSERT INTO precount_aggregates (scope_type, scope_id, election_position_id, candidate_id, votos, porcentaje, updated_at)"
            . " SELECT '{$ambito}', s, cargo, cand, votos, ROUND(votos * 100 / SUM(votos) OVER (PARTITION BY s, cargo), 2), '{$ahora}' FROM ("
            . " SELECT {$col} AS s, r.election_position_id AS cargo, v.candidate_id AS cand, SUM(v.votos) AS votos"
            . " FROM precount_votes v JOIN precount_records r ON r.id = v.precount_record_id JOIN mesas m ON m.id = r.polling_table_id"
            . " JOIN puestos_votacion p ON p.id = m.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id"
            . " WHERE r.estado = 'VALIDADA' GROUP BY s, cargo, cand) t"
        );
        $pdo->exec(
            "INSERT INTO precount_aggregate_totales (scope_type, scope_id, election_position_id, actas, total_sufragantes, votos_blanco, votos_nulos, votos_no_marcados, updated_at)"
            . " SELECT '{$ambito}', {$col}, r.election_position_id, COUNT(*), SUM(r.total_sufragantes), SUM(r.votos_blanco), SUM(r.votos_nulos), SUM(r.votos_no_marcados), '{$ahora}'"
            . "{$joins} WHERE r.estado = 'VALIDADA' GROUP BY {$col}, r.election_position_id"
        );
    }

    dec('Actas ' . $val('SELECT COUNT(*) FROM precount_records') . ', votos ' . $val('SELECT COUNT(*) FROM precount_votes') . ', agregados ' . $val('SELECT COUNT(*) FROM precount_aggregates'));
}

// ----------------------------------------------------------------------
// 5. Tokens para la prueba HTTP.
// ----------------------------------------------------------------------
if ($nTokens > 0 && !$soloActas) {
    dec("Emitiendo {$nTokens} tokens de testigo...");
    $dirCarga = $base . '/storage/carga';

    if (!is_dir($dirCarga)) {
        mkdir($dirCarga, 0777, true);
    }

    $users = $pdo->query(
        'SELECT a.user_id, GROUP_CONCAT(CONCAT(a.mesa_id, ":", mu.departamento_id) ORDER BY a.mesa_id) AS mesas'
        . ' FROM testigo_asignaciones a JOIN puestos_votacion p ON p.id = a.puesto_votacion_id JOIN municipios mu ON mu.id = p.municipio_id'
        . ' WHERE a.tipo = "principal" GROUP BY a.user_id ORDER BY a.user_id'
    )->fetchAll(PDO::FETCH_ASSOC);
    $paso = max(1, intdiv(count($users), max(1, $nTokens)));
    $tokens = [];
    $filas = [];
    $tid = (int) $val('SELECT COALESCE(MAX(id), 0) FROM personal_access_tokens');
    $caduca = date('Y-m-d H:i:s', time() + 7 * 86400);

    for ($i = 0; $i < count($users) && count($tokens) < $nTokens; $i += $paso) {
        $secreto = bin2hex(random_bytes(20));
        ++$tid;
        $mesas = array_map(static fn (string $p): array => array_map('intval', explode(':', $p)), explode(',', (string) $users[$i]['mesas']));
        $tokens[] = ['token' => $tid . '|' . $secreto, 'user_id' => (int) $users[$i]['user_id'], 'mesas' => $mesas];
        $filas[] = [$tid, (int) $users[$i]['user_id'], hash('sha256', $secreto)];
    }

    $tipoUsuario = 'App\Models\User';

    foreach (array_chunk($filas, 2000) as $bloque) {
        $marcas = implode(',', array_fill(0, count($bloque), "(?, ?, ?, 'carga', ?, '[\"*\"]', ?, ?, ?)"));
        $params = [];

        foreach ($bloque as [$tk, $uid, $hash]) {
            array_push($params, $tk, $tipoUsuario, $uid, $hash, $caduca, $ahora, $ahora);
        }

        $pdo->prepare('INSERT INTO personal_access_tokens (id, tokenable_type, tokenable_id, name, token, abilities, expires_at, created_at, updated_at) VALUES ' . $marcas)->execute($params);
    }

    // Candidatos por cargo y cargo de cada departamento (para componer los envios).
    $cand = [];

    foreach ($pdo->query('SELECT election_position_id AS c, id FROM candidates ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $cand[$f['c']][] = (int) $f['id'];
    }

    $gob = [];

    foreach ($pdo->query("SELECT departamento_id AS d, id FROM election_positions WHERE tipo = 'gobernacion'")->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $gob[(int) $f['d']] = (int) $f['id'];
    }

    file_put_contents($dirCarga . '/tokens.json', json_encode([
        'base_datos' => $bd, 'generado' => $ahora, 'campana_id' => $campanaId, 'presidencia_id' => $presId,
        'gobernacion_por_departamento' => $gob, 'candidatos' => $cand, 'testigos' => $tokens,
    ], JSON_THROW_ON_ERROR));
    dec(count($tokens) . ' tokens en ' . $dirCarga . '/tokens.json');
}

// ----------------------------------------------------------------------
// 6. Resumen
// ----------------------------------------------------------------------
$pdo->query('ANALYZE TABLE mesas, puestos_votacion, precount_records, precount_votes, precount_aggregates, precount_aggregate_totales, mesa_cargo_status, testigo_asignaciones, precount_validations, precount_evidence, acta_autenticidad, precount_lecturas_ia, precount_metadata')->fetchAll();
dec('Resumen:');

foreach (['departamentos', 'municipios', 'puestos_votacion', 'mesas', 'users', 'testigo_asignaciones', 'election_positions', 'candidates', 'precount_records', 'precount_votes', 'precount_aggregates', 'mesa_cargo_status', 'precount_validations'] as $tbl) {
    dec(sprintf('  %-24s %s', $tbl, number_format((int) $val("SELECT COUNT(*) FROM `{$tbl}`"))));
}

$mb = (float) $val('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) FROM information_schema.tables WHERE table_schema = ?', [$bd]);
dec("Tamano de la base: {$mb} MB. Tiempo total: " . round(microtime(true) - $t0, 1) . ' s');
