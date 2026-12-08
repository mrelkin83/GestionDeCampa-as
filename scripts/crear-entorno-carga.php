<?php

declare(strict_types=1);

/**
 * Crea una COPIA AISLADA del proyecto para las pruebas de carga y recuperacion.
 *
 *   php scripts/crear-entorno-carga.php --destino=<carpeta> --bd=<nombre>_carga [--sincronizar]
 *
 * El .env de la aplicacion siempre gana sobre las variables de entorno del
 * proceso (App\Core\Env), asi que la unica forma de apuntar la aplicacion (CLI
 * y Apache) a otra base sin tocar el .env real es ejecutarla desde otra copia
 * con su propio .env. Esta copia lleva codigo (app, config, routes, views,
 * assets, database, scripts, vendor) y un storage propio y vacio; NO copia
 * datos/, node_modules, tests ni el .env principal.
 *
 * --destino       carpeta de la copia (se crea si no existe)
 * --bd            base de datos a la que apuntara (debe terminar en _carga o _restore
 *                 y no puede ser la base principal)
 * --sincronizar   solo vuelve a copiar el codigo (no pisa .env ni storage)
 * --help          esta ayuda
 *
 * El usuario y la clave de MySQL se toman del .env del proyecto; la base, la URL y
 * APP_ENV=local se fijan aqui.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
$o = getopt('', ['destino:', 'bd:', 'sincronizar', 'help', 'url::']);

if (isset($o['help']) || !isset($o['destino'])) {
    fwrite(STDOUT, "Uso: php scripts/crear-entorno-carga.php --destino=<carpeta> --bd=<nombre>_carga [--sincronizar] [--url=http://127.0.0.1:8082]\n");
    fwrite(STDOUT, "Crea una copia aislada del codigo con .env y storage propios (ver cabecera del archivo).\n");
    exit(isset($o['help']) ? 0 : 1);
}

$destino = rtrim(str_replace('\\', '/', (string) $o['destino']), '/');
$sync = isset($o['sincronizar']);
$bd = (string) ($o['bd'] ?? '');

if (!$sync && !preg_match('/^[A-Za-z0-9]+(?:_[A-Za-z0-9]+)*_(carga|restore)$/', $bd)) {
    fwrite(STDERR, "ERROR: --bd debe terminar en _carga o _restore.\n");
    exit(1);
}

if ($bd === 'gestion_campanas') {
    fwrite(STDERR, "ERROR: jamas se apunta una copia de carga a la base principal.\n");
    exit(1);
}

if (realpath($destino) === realpath($base)) {
    fwrite(STDERR, "ERROR: el destino no puede ser el propio proyecto.\n");
    exit(1);
}

function copiar(string $origen, string $dest): int
{
    $n = 0;

    if (is_file($origen)) {
        if (!is_dir(dirname($dest))) {
            mkdir(dirname($dest), 0777, true);
        }

        // Evita recopiar lo que no cambio (vendor pesa).
        if (!is_file($dest) || filesize($dest) !== filesize($origen) || filemtime($dest) < filemtime($origen)) {
            copy($origen, $dest);
            ++$n;
        }

        return $n;
    }

    if (!is_dir($dest)) {
        mkdir($dest, 0777, true);
    }

    foreach (scandir($origen) ?: [] as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }

        $n += copiar($origen . '/' . $e, $dest . '/' . $e);
    }

    return $n;
}

$total = 0;

foreach (['app', 'config', 'routes', 'views', 'assets', 'database', 'scripts', 'vendor', 'deploy', 'composer.json', 'index.php', '.htaccess'] as $e) {
    if (file_exists($base . '/' . $e)) {
        $total += copiar($base . '/' . $e, $destino . '/' . $e);
    }
}

fwrite(STDOUT, "Archivos copiados/actualizados: {$total}\n");

if ($sync) {
    exit(0);
}

foreach (['cache/throttle', 'cache/ia-modelos', 'logs', 'importaciones', 'reportes', 'uploads/actas', 'simulacro', 'carga', 'backups'] as $d) {
    if (!is_dir($destino . '/storage/' . $d)) {
        mkdir($destino . '/storage/' . $d, 0777, true);
    }
}

// Credenciales de MySQL: las del .env del proyecto.
$env = [];

foreach (file($base . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
    if (str_starts_with(trim($l), '#') || !str_contains($l, '=')) {
        continue;
    }

    [$k, $v] = explode('=', $l, 2);
    $env[trim($k)] = trim($v);
}

$url = (string) ($o['url'] ?? 'http://127.0.0.1:8082');
$lineas = [
    'APP_NAME="Plataforma Electoral (carga)"',
    'APP_ENV=local',
    'APP_DEBUG=false',
    'APP_URL=' . $url,
    'APP_KEY=' . ($env['APP_KEY'] ?? ''),
    'APP_TIMEZONE=America/Bogota',
    'APP_LOCALE=es',
    'DB_HOST=' . ($env['DB_HOST'] ?? '127.0.0.1'),
    'DB_PORT=' . ($env['DB_PORT'] ?? '3306'),
    'DB_DATABASE=' . $bd,
    'DB_USERNAME=' . ($env['DB_USERNAME'] ?? 'root'),
    'DB_PASSWORD=' . ($env['DB_PASSWORD'] ?? ''),
    'DB_CHARSET=utf8mb4',
    'DB_COLLATION=utf8mb4_unicode_ci',
    'SESSION_LIFETIME=120',
    'TOKEN_LIFETIME_HOURS=48',
    'ACTAS_PATH=storage/uploads/actas',
    '',
];
file_put_contents($destino . '/.env', implode("\n", $lineas));
fwrite(STDOUT, "Entorno listo en {$destino} (base {$bd}). Ejecute los scripts desde esa carpeta.\n");
