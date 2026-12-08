<?php

declare(strict_types=1);

/**
 * Concede al usuario de ejecucion (DB_USERNAME) solo lo que necesita, tabla por
 * tabla: SELECT/INSERT/UPDATE/DELETE y EXECUTE, y SELECT/INSERT sobre
 * `auditoria`. Se conecta con el usuario de migracion (DB_MIGRATE_USERNAME).
 *
 *   php scripts/sincronizar-permisos-bd.php
 *
 * Lo invocan scripts/migrar.php (tras migrar) y scripts/setup.sh. Sin
 * DB_MIGRATE_USERNAME en .env no hace nada (instalacion local con un solo usuario).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

App\Core\App::boot($base);

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Support\PermisosBd;

$migra = (string) Env::get('DB_MIGRATE_USERNAME', '');

if ($migra === '') {
    fwrite(STDOUT, "Sin DB_MIGRATE_USERNAME: instalacion de un solo usuario, no se ajustan permisos.\n");
    exit(0);
}

$conexion = (string) Config::get('database.default', 'mysql');
Config::set("database.connections.{$conexion}.username", $migra);
Config::set("database.connections.{$conexion}.password", (string) Env::get('DB_MIGRATE_PASSWORD', ''));
Database::purge();

$pdo = Database::connection()->pdo();
$bd = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$usuario = (string) Env::get('DB_USERNAME', '');
$host = PermisosBd::hostDelUsuario((string) Env::get('DB_HOST', '127.0.0.1'), (string) Env::get('DB_USER_HOST', ''));

if ($usuario === '' || $usuario === $migra) {
    fwrite(STDERR, "DB_USERNAME vacio o igual al usuario de migracion: nada que ajustar.\n");
    exit(1);
}

$resultado = PermisosBd::sincronizar($pdo, $bd, $usuario, $host);
fwrite(STDOUT, "Permisos de '{$usuario}'@'{$host}' sobre '{$bd}': {$resultado['ejecutadas']} sentencias aplicadas.\n");

foreach ($resultado['errores'] as $error) {
    fwrite(STDERR, "  ERROR {$error}\n");
}

exit($resultado['errores'] === [] ? 0 : 1);
