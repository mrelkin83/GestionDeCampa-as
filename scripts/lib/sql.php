<?php

declare(strict_types=1);

/**
 * Utilidades SQL compartidas por los scripts de carga y recuperacion
 * (generar-escenario-nacional.php, medir-consultas-nacional.php, ...).
 */
final class SqlLib
{
    /** Conexion al servidor MySQL con las credenciales del .env (sin elegir base). */
    public static function conectarServidor(): PDO
    {
        // Con la instalacion de produccion (setup.sh) el usuario de ejecucion no tiene DDL: se usa el de migracion.
        $migra = (string) App\Core\Env::get('DB_MIGRATE_USERNAME', '');
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', (string) App\Core\Env::get('DB_HOST', '127.0.0.1'), (int) App\Core\Env::get('DB_PORT', 3306)),
            $migra !== '' ? $migra : (string) App\Core\Env::get('DB_USERNAME', 'root'),
            $migra !== '' ? (string) App\Core\Env::get('DB_MIGRATE_PASSWORD', '') : (string) App\Core\Env::get('DB_PASSWORD', ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]
        );
        $pdo->exec('SET NAMES utf8mb4');

        return $pdo;
    }

    /** Aplica schema.sql, semillas y migraciones pendientes sobre la base activa (USE ya hecho). */
    public static function aplicarEsquema(PDO $pdo, string $base, callable $log): void
    {
        $hayTablas = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn() > 0;

        if (!$hayTablas) {
            self::ejecutarArchivo($pdo, $base . '/database/schema.sql');
            $log('Esquema aplicado.');
        }

        if ((int) $pdo->query('SELECT COUNT(*) FROM `roles`')->fetchColumn() === 0) {
            $semillas = glob($base . '/database/seeds/*.sql') ?: [];
            sort($semillas, SORT_STRING);

            foreach ($semillas as $semilla) {
                self::ejecutarArchivo($pdo, $semilla);
            }

            $log('Semillas aplicadas.');
        }

        $pdo->exec('CREATE TABLE IF NOT EXISTS `schema_migrations` (`migracion` VARCHAR(255) NOT NULL, `aplicada_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`migracion`)) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci');
        $aplicadas = array_flip(array_map('strval', $pdo->query('SELECT `migracion` FROM `schema_migrations`')->fetchAll(PDO::FETCH_COLUMN)));
        $registrar = $pdo->prepare('INSERT INTO `schema_migrations` (`migracion`) VALUES (?)');
        $archivos = glob($base . '/database/migrations/*.sql') ?: [];
        sort($archivos, SORT_STRING);
        $hechas = 0;

        foreach ($archivos as $archivo) {
            if (!isset($aplicadas[basename($archivo)])) {
                self::ejecutarArchivo($pdo, $archivo);
                $registrar->execute([basename($archivo)]);
                ++$hechas;
            }
        }

        $log("Migraciones aplicadas: {$hechas}.");
    }

    public static function dividirSentencias(string $sql): array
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

    public static function ejecutarArchivo(PDO $pdo, string $archivo): void
    {
        $contenido = file_get_contents($archivo);

        if ($contenido === false) {
            throw new RuntimeException("No se pudo leer {$archivo}.");
        }

        foreach (self::dividirSentencias($contenido) as $sentencia) {
            $pdo->query($sentencia)->closeCursor();
        }
    }
}
