<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

/**
 * Huella perceptual, metadatos EXIF y distancia GPS de una foto de acta.
 *
 * Funciones puras sobre el binario de la imagen: no tocan la base de datos.
 */
final class HuellaImagen
{
    /** Lado de la rejilla del dHash: 16x16 = 256 bits. */
    private const LADO = 16;

    /**
     * dHash de 256 bits en hex (64 caracteres), o null si no se puede leer la imagen.
     *
     * Se compara cada pixel de una rejilla gris de 17x16 con su vecino de la
     * derecha. Estable ante reescalado y recompresion. Se usa 16x16 y no 8x8
     * porque los E-14 son casi todo tabla blanca: con 64 bits actas distintas
     * de la misma corporacion quedaban a menos de 4 bits (517 de 4.950 pares
     * en las 100 actas reales de prueba); con 256 bits la minima fue 16.
     */
    public static function dhash(string $binario): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $imagen = \App\Support\ImagenSegura::crear($binario);

        if ($imagen === false) {
            return null;
        }

        $pequena = imagecreatetruecolor(self::LADO + 1, self::LADO);

        if ($pequena === false) {
            return null;
        }

        imagecopyresampled($pequena, $imagen, 0, 0, 0, 0, self::LADO + 1, self::LADO, imagesx($imagen), imagesy($imagen));

        $bits = '';

        for ($y = 0; $y < self::LADO; ++$y) {
            for ($x = 0; $x < self::LADO; ++$x) {
                $bits .= self::gris((int) imagecolorat($pequena, $x, $y)) > self::gris((int) imagecolorat($pequena, $x + 1, $y)) ? '1' : '0';
            }
        }

        $hex = '';

        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int) bindec($nibble));
        }

        return $hex;
    }

    private static function gris(int $rgb): int
    {
        return (int) ((($rgb >> 16) & 255) * 299 + (($rgb >> 8) & 255) * 587 + ($rgb & 255) * 114);
    }

    /** Distancia de Hamming (bits distintos) entre dos huellas hex de igual largo; PHP_INT_MAX si no son comparables. */
    public static function hamming(string $a, string $b): int
    {
        if ($a === '' || strlen($a) !== strlen($b)) {
            return PHP_INT_MAX;
        }

        static $bitsPorNibble = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];
        $distancia = 0;

        for ($i = 0, $n = strlen($a); $i < $n; ++$i) {
            $distancia += $bitsPorNibble[hexdec($a[$i]) ^ hexdec($b[$i])];
        }

        return $distancia;
    }

    /**
     * Metadatos EXIF relevantes. 'disponible' es false si la extension no existe
     * o la imagen no trae EXIF (los PNG y las fotos recomprimidas por la PWA no lo traen).
     *
     * @return array{disponible: bool, fecha: ?string, software: ?string, modelo: ?string, nota: ?string}
     */
    public static function exif(string $binario): array
    {
        $vacio = ['disponible' => false, 'fecha' => null, 'software' => null, 'modelo' => null, 'nota' => null];

        if (!function_exists('exif_read_data')) {
            $vacio['nota'] = 'La extension exif de PHP no esta instalada: no se revisa el EXIF.';

            return $vacio;
        }

        // JPEG y TIFF son los unicos formatos con EXIF; leerlo de un PNG avisa en vano.
        if (!str_starts_with($binario, "\xFF\xD8")) {
            $vacio['nota'] = 'La foto no es JPEG: sin EXIF.';

            return $vacio;
        }

        $flujo = fopen('php://temp', 'w+b');

        if ($flujo === false) {
            return $vacio;
        }

        fwrite($flujo, $binario);
        rewind($flujo);
        $datos = @exif_read_data($flujo, 'ANY_TAG', false);
        fclose($flujo);

        if (!is_array($datos) || $datos === []) {
            $vacio['nota'] = 'La foto no trae EXIF.';

            return $vacio;
        }

        $fecha = null;

        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $clave) {
            $valor = $datos[$clave] ?? null;

            if (is_string($valor) && preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}:\d{2}:\d{2})$/', trim($valor), $m) === 1) {
                $fecha = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}";
                break;
            }
        }

        $limpio = static fn (mixed $v): ?string => is_string($v) && trim($v) !== ''
            ? mb_substr(trim((string) preg_replace('/[^\P{C}]/u', '', $v)), 0, 100)
            : null;

        return [
            'disponible' => true,
            'fecha' => $fecha,
            'software' => $limpio($datos['Software'] ?? null),
            'modelo' => $limpio($datos['Model'] ?? null),
            'nota' => null,
        ];
    }

    /** Distancia en metros entre dos coordenadas (haversine). */
    public static function distanciaMetros(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $radio = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(2 * $radio * asin(min(1.0, sqrt($a))));
    }
}
