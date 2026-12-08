<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lector de archivos .env sin dependencias.
 *
 * Soporta comentarios (#), valores entrecomillados, lineas vacias y
 * referencias a variables ya definidas (${OTRA_VAR}).
 */
final class Env
{
    /** @var array<string, string> */
    private static array $vars = [];

    private static bool $loaded = false;

    public static function load(string $path): void
    {
        self::$loaded = true;

        self::read($path);

        // Modo pruebas (lo activa tests/bootstrap.php): las suites borran y
        // recrean filas, asi que jamas deben apuntar a la base principal.
        if (defined('APP_TESTING') && APP_TESTING === true) {
            self::read($path . '.testing');
            self::applyTesting();
        }
    }

    /**
     * Redirige la conexion por defecto a la base de pruebas (DB_TEST_*, con
     * respaldo en DB_*) y aborta si su nombre no termina en `_test`.
     */
    private static function applyTesting(): void
    {
        $base = self::get('DB_DATABASE', 'gestion_campanas');
        $nombre = (string) self::get('DB_TEST_DATABASE', 'gestion_campanas_test');

        if (!str_ends_with($nombre, '_test')) {
            fwrite(STDERR, "ABORTADO: en modo pruebas la base de datos debe terminar en '_test' (efectiva: '{$nombre}', "
                . "principal: '" . (string) $base . "'). Revise DB_TEST_DATABASE.
");
            exit(1);
        }

        self::$vars['APP_ENV'] = 'testing';
        self::$vars['DB_CONNECTION'] = 'mysql';
        self::$vars['DB_DATABASE'] = $nombre;

        foreach (['HOST', 'PORT', 'USERNAME', 'PASSWORD'] as $campo) {
            $valor = self::$vars['DB_TEST_' . $campo] ?? getenv('DB_TEST_' . $campo);

            if ($valor === false) {
                $valor = self::$vars['DB_' . $campo] ?? getenv('DB_' . $campo);
            }

            if ($valor !== false) {
                self::$vars['DB_' . $campo] = (string) $valor;
            }
        }
    }

    private static function read(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $pos = strpos($line, '=');

            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if ($key === '') {
                continue;
            }

            $value = self::unquote($value);
            $value = self::expand($value);

            self::$vars[$key] = $value;
        }
    }

    /**
     * Quita comillas envolventes y, si el valor no estaba entrecomillado,
     * descarta el comentario final (`FOO=bar # nota`).
     */
    private static function unquote(string $value): string
    {
        if (strlen($value) > 1) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];

            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $inner = substr($value, 1, -1);

                return $first === '"' ? stripcslashes($inner) : $inner;
            }
        }

        $hash = strpos($value, ' #');

        return $hash === false ? $value : rtrim(substr($value, 0, $hash));
    }

    private static function expand(string $value): string
    {
        return (string) preg_replace_callback(
            '/\$\{([A-Z0-9_]+)\}/i',
            static fn (array $m): string => self::$vars[$m[1]] ?? (string) getenv($m[1]),
            $value
        );
    }

    /**
     * Devuelve una variable de entorno con conversion de los literales
     * true/false/null/empty, igual que hacia `env()` en Laravel -de esto
     * dependen los booleanos de config (APP_DEBUG, etc.).
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$vars[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }

    /**
     * Lee un archivo .env con el mismo analizador, SIN cargarlo en el entorno de la aplicacion,
     * y devuelve las variables tal cual (cadenas, sin conversion de true/false). Lo usan las
     * herramientas que auditan un .env (scripts/verificar-env-produccion.php).
     *
     * @return array<string, string>
     */
    public static function leerArchivo(string $path): array
    {
        $guardadas = self::$vars;
        self::$vars = [];

        try {
            self::read($path);

            return self::$vars;
        } finally {
            self::$vars = $guardadas;
        }
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }
}
