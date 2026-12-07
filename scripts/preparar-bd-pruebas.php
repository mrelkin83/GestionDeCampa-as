<?php

declare(strict_types=1);

/**
 * Prepara la base de datos de PRUEBAS (por defecto `gestion_campanas_test`).
 *
 *   php scripts/preparar-bd-pruebas.php            # crea si falta, aplica esquema/migraciones/semillas
 *   php scripts/preparar-bd-pruebas.php --recrear  # DROP + CREATE y luego lo anterior
 *
 * Se niega a trabajar si el nombre de la base no termina en `_test`. El
 * destino sale de DB_TEST_* (respaldo: DB_*), igual que las suites.
 * Orden: esquema, semillas, migraciones. Si la base ya tiene el esquema, aplica solo lo que falte (migraciones
 * pendientes); el esquema y las semillas solo se cargan en una base vacia.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_TESTING', true);

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

// En modo pruebas Env aborta (codigo 1) si la base no termina en _test.
App\Core\App::boot($base);

$cfg = App\Core\Config::get('database.connections.mysql');
$nombreBd = (string) $cfg['database'];

if (!str_ends_with($nombreBd, '_test')) {
    fwrite(STDERR, "ABORTADO: la base '{$nombreBd}' no termina en '_test'.
");
    exit(1);
}

$recrear = array_key_exists('recrear', getopt('', ['recrear']));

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

function ejecutarArchivo(PDO $pdo, string $archivo): void
{
    $contenido = file_get_contents($archivo);

    if ($contenido === false) {
        throw new RuntimeException("No se pudo leer {$archivo}.");
    }

    foreach (dividirSentencias($contenido) as $sentencia) {
        $pdo->query($sentencia)->closeCursor();
    }
}

try {
    $dsnServidor = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['host'], (int) $cfg['port']);
    $opciones = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    $pdo = new PDO($dsnServidor, (string) $cfg['username'], (string) $cfg['password'], $opciones);
    $pdo->exec('SET NAMES utf8mb4');

    fwrite(STDOUT, "Destino: {$cfg['host']}:{$cfg['port']}, base de datos '{$nombreBd}'
");

    $ident = '`' . str_replace('`', '``', $nombreBd) . '`';

    if ($recrear) {
        $pdo->exec("DROP DATABASE IF EXISTS {$ident}");
        fwrite(STDOUT, "  base eliminada
");
    }

    $pdo->exec("CREATE DATABASE IF NOT EXISTS {$ident} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE {$ident}");

    $hayTablas = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
    )->fetchColumn() > 0;

    if (!$hayTablas) {
        ejecutarArchivo($pdo, $base . '/database/schema.sql');
        fwrite(STDOUT, "  esquema aplicado (database/schema.sql)
");
    } else {
        fwrite(STDOUT, "  esquema ya presente; se omite schema.sql
");
    }

    // Semillas ANTES de las migraciones (estas ultimas anaden permisos sobre los roles
    // sembrados). Solo en una base sin roles: son INSERT sin control de duplicados.
    $roles = (int) $pdo->query('SELECT COUNT(*) FROM `roles`')->fetchColumn();

    if ($roles === 0) {
        $semillas = glob($base . '/database/seeds/*.sql') ?: [];
        sort($semillas, SORT_STRING);

        foreach ($semillas as $semilla) {
            ejecutarArchivo($pdo, $semilla);
            fwrite(STDOUT, '  semilla ' . basename($semilla) . "
");
        }
    } else {
        fwrite(STDOUT, "  semillas ya presentes; se omiten
");
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `schema_migrations` ('
        . ' `migracion` VARCHAR(255) NOT NULL,'
        . ' `aplicada_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
        . ' PRIMARY KEY (`migracion`)'
        . ') ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci'
    );

    $aplicadas = array_flip(array_map('strval', $pdo->query('SELECT `migracion` FROM `schema_migrations`')->fetchAll(PDO::FETCH_COLUMN)));
    $registrar = $pdo->prepare('INSERT INTO `schema_migrations` (`migracion`) VALUES (?)');

    $archivos = glob($base . '/database/migrations/*.sql') ?: [];
    sort($archivos, SORT_STRING);
    $hechas = 0;

    foreach ($archivos as $archivo) {
        $nombre = basename($archivo);

        if (isset($aplicadas[$nombre])) {
            continue;
        }

        ejecutarArchivo($pdo, $archivo);
        $registrar->execute([$nombre]);
        ++$hechas;
        fwrite(STDOUT, "  migracion {$nombre}
");
    }

    fwrite(STDOUT, "  {$hechas} migraciones aplicadas
");

} catch (Throwable $e) {
    fwrite(STDERR, 'FALLA: ' . $e->getMessage() . "
");
    exit(1);
}

fwrite(STDOUT, "Base de pruebas lista. Ejecute: php tests/run.php
");
exit(0);
