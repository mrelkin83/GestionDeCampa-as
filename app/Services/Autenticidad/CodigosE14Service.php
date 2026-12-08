<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use Throwable;
use Zxing\QrReader;

/**
 * Lee el codigo QR del E-14 (esquina superior izquierda del formulario).
 *
 * Hechos verificados con 50 mesas reales (Arauca 2023, dos copias fisicas por
 * mesa): el QR es el base64 de 32 bytes opacos (cifrado/firma de la
 * Registraduria; no se puede descifrar). Los 16 primeros bytes son iguales en
 * las dos copias de la misma mesa y corporacion (`huella_formulario`); los 16
 * ultimos cambian por copia (`huella_copia`).
 *
 * Puro PHP (khanamiryan/qrcode-detector-decoder + GD), sin servicios externos.
 * Prueba varias estrategias de la mas barata a la mas cara y se detiene en la
 * primera que da un QR de formato oficial.
 *
 * PENDIENTE: el codigo de barras Code39 (arriba, con su numero impreso) no se
 * lee aqui; `codigo_barras` queda en null. La IA podria leer el numero impreso.
 */
class CodigosE14Service
{
    /** Recortes de la esquina superior izquierda: [ancho %, alto %, escala]. */
    private const RECORTES = [[0.35, 0.16, 2.0], [0.35, 0.16, 3.0], [0.40, 0.20, 1.0]];

    /** Lado largo al que se reduce la foto completa (fotos de celular con perspectiva). */
    private const LADO_COMPLETA = 1600;

    /** Bytes que mide un QR oficial una vez decodificado el base64. */
    public const BYTES_QR = 32;

    /**
     * @return array{qr_texto: ?string, qr_valido: bool, huella_formulario: ?string, huella_copia: ?string, codigo_barras: ?string, estrategia: string, ms: int}
     */
    public function leer(string $binarioImagen): array
    {
        $inicio = microtime(true);
        $vacio = [
            'qr_texto' => null, 'qr_valido' => false, 'huella_formulario' => null, 'huella_copia' => null,
            'codigo_barras' => null, 'estrategia' => 'ninguna', 'ms' => 0,
        ];

        if (!class_exists(QrReader::class) || !function_exists('imagecreatefromstring')) {
            $vacio['estrategia'] = 'sin_libreria';

            return $vacio;
        }

        $imagen = \App\Support\ImagenSegura::crear($binarioImagen);

        if ($imagen === false) {
            $vacio['estrategia'] = 'imagen_ilegible';
            $vacio['ms'] = (int) round((microtime(true) - $inicio) * 1000);

            return $vacio;
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $hallado = null; // [texto, estrategia] de un QR que no tiene formato oficial
        $resultado = null;

        try {
            foreach (self::RECORTES as [$fw, $fh, $escala]) {
                $lienzo = $this->recorteEscalado($imagen, $ancho, $alto, $fw, $fh, $escala);
                $texto = $lienzo === null ? null : $this->decodificar($lienzo);
                $estrategia = sprintf('esquina_%d_%d_x%s', (int) ($fw * 100), (int) ($fh * 100), rtrim(rtrim(number_format($escala, 1), '0'), '.'));

                if ($texto !== null) {
                    if (self::esFormatoOficial($texto)) {
                        $resultado = [$texto, $estrategia];
                        break;
                    }

                    $hallado ??= [$texto, $estrategia];
                }
            }

            if ($resultado === null) {
                // Foto de celular: completa y reducida, con las cuatro orientaciones.
                $reducida = $this->reducir($imagen, $ancho, $alto, self::LADO_COMPLETA);

                foreach ([0, 90, 180, 270] as $grados) {
                    $girada = $grados === 0 ? $reducida : @imagerotate($reducida, (float) $grados, 0xFFFFFF);

                    if ($girada === false) {
                        continue;
                    }

                    $texto = $this->decodificar($girada);

                    if ($texto !== null) {
                        if (self::esFormatoOficial($texto)) {
                            $resultado = [$texto, 'completa_' . $grados];
                            break;
                        }

                        $hallado ??= [$texto, 'completa_' . $grados];
                    }
                }
            }
        } catch (Throwable) {
            // Una imagen que la libreria no puede procesar equivale a "sin QR".
        }

        $resultado ??= $hallado;
        $salida = $vacio;
        $salida['ms'] = (int) round((microtime(true) - $inicio) * 1000);

        if ($resultado === null) {
            return $salida;
        }

        [$texto, $estrategia] = $resultado;
        $valido = self::esFormatoOficial($texto);
        $salida['qr_texto'] = mb_substr($texto, 0, 64);
        $salida['qr_valido'] = $valido;
        $salida['estrategia'] = $estrategia;

        if ($valido) {
            [$salida['huella_formulario'], $salida['huella_copia']] = self::huellas($texto);
        }

        return $salida;
    }

    /** ¿Es base64 estricto de exactamente 32 bytes? */
    public static function esFormatoOficial(string $texto): bool
    {
        $crudo = base64_decode(trim($texto), true);

        return $crudo !== false && strlen($crudo) === self::BYTES_QR;
    }

    /**
     * Huellas de un QR de formato oficial: [formulario (16 primeros bytes), copia (16 ultimos)].
     *
     * @return array{0: string, 1: string}
     */
    public static function huellas(string $texto): array
    {
        $hex = bin2hex((string) base64_decode(trim($texto), true));

        return [substr($hex, 0, 32), substr($hex, 32, 32)];
    }

    /** @param \GdImage $imagen */
    private function recorteEscalado($imagen, int $ancho, int $alto, float $fw, float $fh, float $escala)
    {
        $origenAncho = max(1, (int) ($ancho * $fw));
        $origenAlto = max(1, (int) ($alto * $fh));
        $destinoAncho = max(1, (int) ($origenAncho * $escala));
        $destinoAlto = max(1, (int) ($origenAlto * $escala));
        $lienzo = imagecreatetruecolor($destinoAncho, $destinoAlto);

        if ($lienzo === false) {
            return null;
        }

        imagefill($lienzo, 0, 0, 0xFFFFFF);
        imagecopyresized($lienzo, $imagen, 0, 0, 0, 0, $destinoAncho, $destinoAlto, $origenAncho, $origenAlto);

        return $lienzo;
    }

    /** @param \GdImage $imagen */
    private function reducir($imagen, int $ancho, int $alto, int $ladoMax)
    {
        $mayor = max($ancho, $alto);

        if ($mayor <= $ladoMax) {
            return $imagen;
        }

        $factor = $ladoMax / $mayor;
        $nuevoAncho = max(1, (int) round($ancho * $factor));
        $nuevoAlto = max(1, (int) round($alto * $factor));
        $reducida = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

        if ($reducida === false) {
            return $imagen;
        }

        imagecopyresampled($reducida, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        return $reducida;
    }

    /** @param \GdImage $lienzo */
    private function decodificar($lienzo): ?string
    {
        try {
            $texto = (new QrReader($lienzo, QrReader::SOURCE_TYPE_RESOURCE))->text();
        } catch (Throwable) {
            return null;
        }

        return is_string($texto) && $texto !== '' ? $texto : null;
    }
}
