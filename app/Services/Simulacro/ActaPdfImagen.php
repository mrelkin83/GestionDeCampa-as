<?php

declare(strict_types=1);

namespace App\Services\Simulacro;

/**
 * Extrae la imagen escaneada de un PDF de E-14 de la Registraduria y la
 * devuelve como PNG (o JPEG si el PDF la trae ya en DCT), sin Imagick ni GD.
 *
 * Los PDF de divulgacion traen UNA imagen: objeto /Subtype /Image,
 * /FlateDecode, DeviceGray, 1 bit por pixel, sin predictor. Cualquier otra
 * cosa se omite (devuelve null y deja el motivo en $ultimoMotivo): el
 * simulacro sigue sin foto en esa mesa.
 */
final class ActaPdfImagen
{
    /** Motivo de la ultima omision (null si la ultima llamada funciono). */
    public static ?string $ultimoMotivo = null;

    /**
     * @return array{binario: string, mime: string, ancho: int, alto: int}|null
     */
    public static function extraer(string $rutaPdf): ?array
    {
        self::$ultimoMotivo = null;

        $pdf = @file_get_contents($rutaPdf);

        if ($pdf === false || $pdf === '') {
            return self::omitir('PDF ilegible o inexistente');
        }

        // Sin regex sobre el binario (los limites de PCRE fallan con streams grandes):
        // se localiza cada 'stream' y se busca hacia atras el '<<' de su diccionario.
        $posicion = 0;

        while (preg_match('/>>\s*stream\r?\n/', $pdf, $marca, PREG_OFFSET_CAPTURE, $posicion) === 1) {
            $finDic = $marca[0][1];
            $posicion = $finDic + strlen($marca[0][0]);
            $ventana = max(0, $finDic - 4000);
            $ini = strrpos(substr($pdf, $ventana, $finDic - $ventana), '<<');

            if ($ini === false) {
                continue;
            }

            $diccionario = substr($pdf, $ventana + $ini + 2, $finDic - ($ventana + $ini + 2));

            if (preg_match('/\/Subtype\s*\/Image\b/', $diccionario) !== 1) {
                continue;
            }

            $inicio = $posicion;
            $fin = strpos($pdf, 'endstream', $inicio);

            if ($fin === false) {
                return self::omitir('stream sin endstream');
            }

            $datos = substr($pdf, $inicio, $fin - $inicio);
            $datos = rtrim($datos, "\r\n");

            return self::convertir($diccionario, $datos);
        }

        return self::omitir('el PDF no tiene objetos de imagen');
    }

    /** @return array{binario: string, mime: string, ancho: int, alto: int}|null */
    private static function convertir(string $diccionario, string $datos): ?array
    {
        $ancho = self::entero($diccionario, 'Width');
        $alto = self::entero($diccionario, 'Height');

        if ($ancho <= 0 || $alto <= 0) {
            return self::omitir('imagen sin /Width o /Height');
        }

        if (preg_match('/\/Filter\s*(?:\[\s*)?\/DCTDecode\b/', $diccionario) === 1) {
            return ['binario' => $datos, 'mime' => 'image/jpeg', 'ancho' => $ancho, 'alto' => $alto];
        }

        if (preg_match('/\/Filter\s*(?:\[\s*)?\/FlateDecode\b/', $diccionario) !== 1) {
            return self::omitir('filtro no soportado');
        }

        if (str_contains($diccionario, '/Predictor') || str_contains($diccionario, '/DecodeParms')) {
            return self::omitir('imagen con predictor');
        }

        if (self::entero($diccionario, 'BitsPerComponent') !== 1 || preg_match('/\/ColorSpace\s*\/DeviceGray\b/', $diccionario) !== 1) {
            return self::omitir('formato distinto de DeviceGray 1 bit');
        }

        $crudo = @gzuncompress($datos);

        if ($crudo === false) {
            $crudo = @zlib_decode($datos);
        }

        if ($crudo === false || $crudo === '') {
            return self::omitir('stream Flate corrupto');
        }

        $fila = intdiv($ancho + 7, 8);

        if (strlen($crudo) < $fila * $alto) {
            return self::omitir('datos insuficientes para ' . $ancho . 'x' . $alto);
        }

        $crudo = substr($crudo, 0, $fila * $alto);

        // /Decode [1 0] invierte el sentido (0 = blanco): se normaliza.
        if (preg_match('/\/Decode\s*\[\s*1\s+0\s*\]/', $diccionario) === 1) {
            $crudo = ~$crudo;
        }

        return ['binario' => self::png1Bit($crudo, $ancho, $alto, $fila), 'mime' => 'image/png', 'ancho' => $ancho, 'alto' => $alto];
    }

    /** PNG en escala de grises de 1 bit: cada fila lleva un byte de filtro 0. */
    private static function png1Bit(string $filas, int $ancho, int $alto, int $bytesPorFila): string
    {
        $crudo = '';

        for ($y = 0; $y < $alto; ++$y) {
            $crudo .= "\x00" . substr($filas, $y * $bytesPorFila, $bytesPorFila);
        }

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $ancho, $alto, 1, 0, 0, 0, 0))
            . self::chunk('IDAT', gzcompress($crudo, 6))
            . self::chunk('IEND', '');
    }

    private static function chunk(string $tipo, string $datos): string
    {
        return pack('N', strlen($datos)) . $tipo . $datos . pack('N', crc32($tipo . $datos));
    }

    private static function entero(string $diccionario, string $clave): int
    {
        return preg_match('/\/' . $clave . '\s+(\d+)/', $diccionario, $m) === 1 ? (int) $m[1] : 0;
    }

    private static function omitir(string $motivo): null
    {
        self::$ultimoMotivo = $motivo;

        return null;
    }
}
