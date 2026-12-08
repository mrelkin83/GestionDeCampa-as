<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Config;

/**
 * Modulos activables por instalacion (config/modulos.php, variable MODULOS_ACTIVOS).
 *
 * Es la unica pieza que decide si un modulo esta encendido. La usan el Router (una ruta de un modulo inactivo no
 * existe: 404) y el menu lateral (el modulo desaparece). Un prefijo que no pertenece a ningun modulo del catalogo es
 * NUCLEO y siempre esta activo.
 */
final class Modulos
{
    /** @return array<string, array{nombre: string, prefijos: list<string>}> */
    public static function catalogo(): array
    {
        /** @var array<string, array{nombre: string, prefijos: list<string>}> $c */
        $c = (array) Config::get('modulos.catalogo', []);

        return $c;
    }

    /** @return list<string> claves de los modulos activos */
    public static function activos(): array
    {
        $catalogo = self::catalogo();
        $activos = Config::get('modulos.activos', null);

        if (!is_array($activos)) {
            return array_keys($catalogo);
        }

        return array_values(array_filter(
            array_map('strval', $activos),
            static fn (string $k): bool => isset($catalogo[$k])
        ));
    }

    public static function activo(string $clave): bool
    {
        return in_array($clave, self::activos(), true);
    }

    /** Clave del modulo al que pertenece una URI (declarada o real), o null si es nucleo. */
    public static function moduloDe(string $uri): ?string
    {
        $uri = '/' . trim($uri, '/');

        foreach (self::catalogo() as $clave => $modulo) {
            foreach ($modulo['prefijos'] as $prefijo) {
                if ($uri === $prefijo || str_starts_with($uri, $prefijo . '/')) {
                    return $clave;
                }
            }
        }

        return null;
    }

    /** False si la URI es de un modulo desactivado. Nucleo y rutas sin modulo: true. */
    public static function rutaActiva(string $uri): bool
    {
        $modulo = self::moduloDe($uri);

        return $modulo === null || self::activo($modulo);
    }

    /** Claves de MODULOS_ACTIVOS que no existen en el catalogo. */
    public static function invalidos(): array
    {
        return array_values(array_map('strval', (array) Config::get('modulos.invalidos', [])));
    }
}
