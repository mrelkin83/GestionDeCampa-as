<?php

declare(strict_types=1);

/**
 * Aplica las migraciones pendientes de database/migrations.
 *
 *   php scripts/migrar.php           # aplica las pendientes
 *   php scripts/migrar.php --estado  # lista aplicadas y pendientes
 *
 * Los archivos se aplican en orden alfabetico (AAAA_MM_DD_NNN_nombre.sql) y
 * cada uno queda registrado en 'schema_migrations'. Es idempotente: una
 * segunda ejecucion no hace nada. Las migraciones deben escribirse tambien
 * de forma idempotente (IF NOT EXISTS, etc.) porque una instalacion limpia
 * con schema.sql ya trae sus cambios.
 *
 * MySQL confirma implicitamente cada sentencia DDL, asi que no hay
 * transaccion que deshaga una migracion a medias: si una falla, se detiene
 * y no se registra; al corregirla se vuelve a ejecutar completa.
 */

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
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

// Usuario de migracion (DDL): si .env define DB_MIGRATE_USERNAME se conecta con el;
// el usuario de ejecucion (DB_USERNAME) no tiene DDL ni TRIGGER. Sin esas variables
// se usan las credenciales normales (instalaciones locales de un solo usuario).
$usuarioMigracion = (string) App\Core\Env::get('DB_MIGRATE_USERNAME', '');

if ($usuarioMigracion !== '') {
    $nombreConexion = (string) App\Core\Config::get('database.default', 'mysql');
    App\Core\Config::set("database.connections.{$nombreConexion}.username", $usuarioMigracion);
    App\Core\Config::set("database.connections.{$nombreConexion}.password", (string) App\Core\Env::get('DB_MIGRATE_PASSWORD', ''));
    App\Core\Database::purge();
}

$opciones = getopt('', ['estado']);
$soloEstado = array_key_exists('estado', $opciones);

$pdo = App\Core\Database::connection()->pdo();

$destino = $pdo->query('SELECT DATABASE() AS base, @@hostname AS host, @@port AS puerto')->fetch(PDO::FETCH_ASSOC);
fwrite(STDOUT, sprintf("Destino: %s:%s, base de datos '%s'
", $destino['host'], $destino['puerto'], $destino['base']));

/**
 * Divide un archivo SQL en sentencias respetando comillas y comentarios.
 *
 * @return list<string>
 */
function dividirSentencias(string $sql): array
{
    $sentencias = [];
    $actual = '';
    $largo = strlen($sql);
    $comilla = null;

    for ($i = 0; $i < $largo; ++$i) {
        $c = $sql[$i];

        if ($comilla !== null) {
            $actual .= $c;

            // Dentro de backticks la barra no escapa nada.
            if ($c === '\\' && $comilla !== '`' && $i + 1 < $largo) {
                $actual .= $sql[++$i];
            } elseif ($c === $comilla) {
                $comilla = null;
            }

            continue;
        }

        // Comentario de bloque.
        if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
            $fin = strpos($sql, '*/', $i + 2);
            $i = $fin === false ? $largo : $fin + 1;
            $actual .= ' ';

            continue;
        }

        // Comentario de linea: '-- ' o '#'.
        if (($c === '-' && ($sql[$i + 1] ?? '') === '-') || $c === '#') {
            $fin = strpos($sql, "\n", $i);
            $i = $fin === false ? $largo : $fin;
            $actual .= "\n";

            continue;
        }

        if ($c === '\'' || $c === '"' || $c === '`') {
            $comilla = $c;
            $actual .= $c;

            continue;
        }

        if ($c === ';') {
            if (trim($actual) !== '') {
                $sentencias[] = trim($actual);
            }

            $actual = '';

            continue;
        }

        $actual .= $c;
    }

    if (trim($actual) !== '') {
        $sentencias[] = trim($actual);
    }

    return $sentencias;
}

// Evita dos ejecuciones simultaneas (p. ej. dos despliegues a la vez).
if ((int) $pdo->query("SELECT GET_LOCK('migrar', 10)")->fetchColumn() !== 1) {
    fwrite(STDERR, "Otra migracion esta en curso (no se obtuvo el bloqueo 'migrar').
");
    exit(1);
}

register_shutdown_function(static function () use ($pdo): void {
    try {
        $pdo->query("SELECT RELEASE_LOCK('migrar')");
    } catch (Throwable) {
    }
});

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS `schema_migrations` ('
    . ' `migracion` VARCHAR(255) NOT NULL,'
    . ' `aplicada_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
    . ' PRIMARY KEY (`migracion`)'
    . ') ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci'
);

$aplicadas = $pdo->query('SELECT `migracion` FROM `schema_migrations`')->fetchAll(PDO::FETCH_COLUMN);
$aplicadas = array_flip(array_map('strval', $aplicadas));

$archivos = glob($base . '/database/migrations/*.sql') ?: [];
sort($archivos, SORT_STRING);

$pendientes = [];

foreach ($archivos as $archivo) {
    $nombre = basename($archivo);

    if ($soloEstado) {
        fwrite(STDOUT, (isset($aplicadas[$nombre]) ? '  aplicada   ' : '  PENDIENTE  ') . $nombre . "\n");
    }

    if (!isset($aplicadas[$nombre])) {
        $pendientes[$nombre] = $archivo;
    }
}

if ($soloEstado) {
    fwrite(STDOUT, count($archivos) - count($pendientes) . ' aplicadas, ' . count($pendientes) . " pendientes.\n");
    exit(0);
}

/**
 * Tras migrar (puede haber tablas nuevas) se reajustan los permisos del usuario de
 * ejecucion: tabla por tabla, y solo SELECT/INSERT sobre `auditoria`.
 */
$sincronizarPermisos = static function () use ($pdo, $usuarioMigracion): void {
    if ($usuarioMigracion === '') {
        return;
    }

    $usuario = (string) App\Core\Env::get('DB_USERNAME', '');

    if ($usuario === '' || $usuario === $usuarioMigracion) {
        return;
    }

    $bd = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $host = App\Support\PermisosBd::hostDelUsuario((string) App\Core\Env::get('DB_HOST', '127.0.0.1'), (string) App\Core\Env::get('DB_USER_HOST', ''));
    $resultado = App\Support\PermisosBd::sincronizar($pdo, $bd, $usuario, $host);
    fwrite(STDOUT, "Permisos de '{$usuario}'@'{$host}': {$resultado['ejecutadas']} sentencias.\n");

    foreach ($resultado['errores'] as $error) {
        fwrite(STDERR, "  AVISO permisos: {$error}\n");
    }
};

if ($pendientes === []) {
    $sincronizarPermisos();
    fwrite(STDOUT, "Nada que migrar: la base esta al dia.\n");
    exit(0);
}

$registrar = $pdo->prepare('INSERT INTO `schema_migrations` (`migracion`) VALUES (?)');
$hechas = 0;

foreach ($pendientes as $nombre => $archivo) {
    $contenido = file_get_contents($archivo);

    if ($contenido === false) {
        fwrite(STDERR, "No se pudo leer {$nombre}.\n");
        exit(1);
    }

    try {
        foreach (dividirSentencias($contenido) as $sentencia) {
            $pdo->query($sentencia)->closeCursor();
        }

        $registrar->execute([$nombre]);
    } catch (PDOException $e) {
        fwrite(STDERR, "FALLA {$nombre}: {$e->getMessage()}\n");
        fwrite(STDERR, "Se detiene; las siguientes migraciones no se aplicaron.\n");
        exit(1);
    }

    ++$hechas;
    fwrite(STDOUT, "  aplicada   {$nombre}\n");
}

$sincronizarPermisos();
fwrite(STDOUT, "{$hechas} migraciones aplicadas.\n");
exit(0);
