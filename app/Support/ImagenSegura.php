<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Decodificacion de imagenes con tope de tamano.
 *
 * imagecreatefromstring reserva ancho x alto x 4 bytes: una imagen diminuta en
 * disco puede declarar decenas de miles de pixeles por lado y agotar la memoria
 * (bomba de descompresion). Se leen las dimensiones de la cabecera
 * (getimagesizefromstring no decodifica) y se rechaza antes de decodificar.
 */
final class ImagenSegura
{
    /** Maximo de pixeles aceptado (40 megapixeles). */
    public const MAX_PIXELES = 40_000_000;

    /** True si la cabecera es una imagen valida y no supera el tope de pixeles. */
    public static function dimensionesAceptables(string $crudo, int $maxPixeles = self::MAX_PIXELES): bool
    {
        if (!function_exists('getimagesizefromstring')) {
            return true;
        }

        $info = @getimagesizefromstring($crudo);

        if ($info === false) {
            return false;
        }

        $ancho = (int) ($info[0] ?? 0);
        $alto = (int) ($info[1] ?? 0);

        return $ancho > 0 && $alto > 0 && $ancho * $alto <= $maxPixeles;
    }

    /**
     * Equivale a imagecreatefromstring, pero devuelve false sin decodificar si la
     * imagen es demasiado grande.
     *
     * @return \GdImage|false
     */
    public static function crear(string $crudo, int $maxPixeles = self::MAX_PIXELES): \GdImage|false
    {
        if (!function_exists('imagecreatefromstring') || !self::dimensionesAceptables($crudo, $maxPixeles)) {
            return false;
        }

        return @imagecreatefromstring($crudo);
    }
}
