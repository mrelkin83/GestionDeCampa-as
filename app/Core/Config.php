<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Configuracion de la aplicacion con acceso por notacion de puntos,
 * por ejemplo: config('database.connections.mysql.host')
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    public static function loadDirectory(string $dir): void
    {
        $pattern = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '*.php';

        foreach (glob($pattern) ?: [] as $file) {
            $key = basename($file, '.php');
            $values = require $file;

            if (is_array($values)) {
                self::$items[$key] = $values;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;

        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }

            $ref = &$ref[$segment];
        }

        $ref = $value;
    }

    public static function has(string $key): bool
    {
        return self::get($key, '__missing__') !== '__missing__';
    }

    /** Solo para los tests: limpia el estado global entre casos. */
    public static function flush(): void
    {
        self::$items = [];
    }
}
