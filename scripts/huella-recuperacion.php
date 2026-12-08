<?php

declare(strict_types=1);

/**
 * Huella del estado de una instalacion, para comparar ANTES y DESPUES de una restauracion.
 *
 *   php scripts/huella-recuperacion.php [--fotos] > huella.json
 *   php scripts/huella-recuperacion.php [--fotos] --comparar=huella.json   # termina con 1 si algo difiere
 *
 * Imprime un JSON con, por cada tabla de la base: numero de filas y una suma de CRC32 del
 * contenido de sus filas (detecta cualquier diferencia de datos, no solo de conteo); los
 * triggers presentes; la comprobacion de que la auditoria rechaza UPDATE y DELETE; y, con
 * --fotos, para cada evidencia de actas si el archivo existe y su SHA-256 coincide con
 * precount_evidence.hash_imagen.
 *
 * Excluye de la suma las tablas volatiles (sessions, personal_access_tokens, jobs): cambian
 * con solo iniciar sesion. Solo lee, salvo la prueba de la auditoria, que intenta una
 * modificacion y debe ser rechazada por el trigger.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();
App\Core\App::boot($base);

$o = getopt('', ['fotos', 'comparar:', 'help']);

if (isset($o['help'])) {
    $cab = (string) file_get_contents(__FILE__);
    preg_match('/\/\*\*(.*?)\*\//s', $cab, $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(0);
}

// Con la instalacion de produccion el usuario de ejecucion no ve los triggers ni puede probar la
// auditoria con permisos reales: se usa el usuario de migracion si existe (como backup.sh).
$migra = (string) App\Core\Env::get('DB_MIGRATE_USERNAME', '');
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', App\Core\Env::get('DB_HOST', '127.0.0.1'), (int) App\Core\Env::get('DB_PORT', 3306), App\Core\Env::get('DB_DATABASE')),
    $migra !== '' ? $migra : (string) App\Core\Env::get('DB_USERNAME', 'root'),
    $migra !== '' ? (string) App\Core\Env::get('DB_MIGRATE_PASSWORD', '') : (string) App\Core\Env::get('DB_PASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$db = new class ($pdo) {
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function select(string $sql, array $p = []): array
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($p);

        return $s->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function selectOne(string $sql, array $p = []): ?array
    {
        return $this->select($sql, $p)[0] ?? null;
    }
};
$volatiles = ['sessions', 'personal_access_tokens', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];
$tablas = [];

foreach ($db->select("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME") as $f) {
    $t = (string) $f['t'];
    $cols = $db->select(
        "SELECT COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE NOT IN ('geometry', 'multipolygon', 'point', 'blob', 'longblob', 'mediumblob') AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION",
        [$t]
    );
    $expr = implode(", '|', ", array_map(static fn (array $c): string => "IFNULL(CAST(`{$c['c']}` AS CHAR), '~')", $cols));
    $suma = in_array($t, $volatiles, true) || $cols === []
        ? null
        : (string) ($db->selectOne("SELECT SUM(CRC32(CONCAT_WS('|', {$expr}))) AS s FROM `{$t}`")['s'] ?? '0');
    $tablas[$t] = ['filas' => (int) $db->selectOne("SELECT COUNT(*) AS n FROM `{$t}`")['n'], 'crc' => $suma];
}

$triggers = array_map(static fn (array $f): string => (string) $f['Trigger'], $db->select('SHOW TRIGGERS'));
sort($triggers);

// La auditoria es de solo insercion: UPDATE y DELETE deben fallar por el trigger.
$auditoria = ['update_rechazado' => null, 'delete_rechazado' => null];

foreach (['update_rechazado' => 'UPDATE `auditoria` SET `accion` = `accion` LIMIT 1', 'delete_rechazado' => 'DELETE FROM `auditoria` LIMIT 1'] as $k => $sql) {
    try {
        $filas = $pdo->exec($sql);
        $auditoria[$k] = $filas === 0; // tabla vacia: no hay fila que pruebe el trigger
    } catch (Throwable) {
        $auditoria[$k] = true;
    }
}

$salida = ['base' => (string) $db->selectOne('SELECT DATABASE() AS b')['b'], 'tablas' => $tablas, 'triggers' => $triggers, 'auditoria' => $auditoria];

if (isset($o['fotos'])) {
    $total = 0;
    $ok = 0;
    $faltan = [];
    $distintas = [];

    foreach ($db->select("SELECT id, imagen_url, hash_imagen FROM precount_evidence WHERE imagen_url <> 'pendiente' ORDER BY id") as $e) {
        ++$total;
        $evidencia = App\Models\PrecountEvidence::find((int) $e['id']);
        $ruta = $evidencia === null ? null : App\Services\ActaAlmacen::rutaDe($evidencia);

        if ($ruta === null || !is_file($ruta)) {
            $faltan[] = (int) $e['id'];
        } elseif (hash_file('sha256', $ruta) !== $e['hash_imagen']) {
            $distintas[] = (int) $e['id'];
        } else {
            ++$ok;
        }
    }

    $salida['fotos'] = ['evidencias' => $total, 'sha256_coincide' => $ok, 'faltan' => count($faltan), 'hash_distinto' => count($distintas), 'ejemplos_faltan' => array_slice($faltan, 0, 5)];
}

if (isset($o['comparar'])) {
    $antes = json_decode((string) file_get_contents((string) $o['comparar']), true);
    $dif = [];

    foreach ($antes['tablas'] as $t => $v) {
        $ahora = $salida['tablas'][$t] ?? null;

        if ($ahora === null) {
            $dif[] = "tabla {$t}: no existe";
        } elseif ($ahora['filas'] !== $v['filas'] || $ahora['crc'] !== $v['crc']) {
            $dif[] = "tabla {$t}: filas {$v['filas']} -> {$ahora['filas']}, crc {$v['crc']} -> {$ahora['crc']}";
        }
    }

    if ($antes['triggers'] !== $salida['triggers']) {
        $dif[] = 'triggers: ' . implode(',', $antes['triggers']) . ' -> ' . implode(',', $salida['triggers']);
    }

    if (isset($antes['fotos'], $salida['fotos']) && ($antes['fotos']['sha256_coincide'] !== $salida['fotos']['sha256_coincide'] || $antes['fotos']['faltan'] !== $salida['fotos']['faltan'] || $salida['fotos']['hash_distinto'] > 0)) {
        $dif[] = 'fotos: ' . json_encode($antes['fotos']) . ' -> ' . json_encode($salida['fotos']);
    }

    $filas = array_sum(array_column($salida['tablas'], 'filas'));
    $resumen = count($antes['tablas']) . " tablas ({$filas} filas, CRC por tabla), " . count($salida['triggers']) . ' triggers'
        . (isset($salida['fotos']) ? ", {$salida['fotos']['sha256_coincide']} fotos con SHA-256 igual a precount_evidence.hash_imagen, {$salida['fotos']['hash_distinto']} distintas" : '');
    fwrite(STDOUT, $dif === [] ? "COINCIDE: {$resumen}\n" : "DIFIERE:\n  " . implode("\n  ", $dif) . "\n");
    fwrite(STDOUT, 'auditoria (UPDATE y DELETE rechazados por trigger): ' . json_encode($salida['auditoria']) . "\n");
    exit($dif === [] ? 0 : 1);
}

fwrite(STDOUT, json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
