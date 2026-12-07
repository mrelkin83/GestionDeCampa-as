<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use App\Core\Dates;

/**
 * Saneamiento de los metadatos de foto que declara la PWA del testigo.
 *
 * La PWA recomprime la foto con canvas y el EXIF se pierde, asi que antes de
 * comprimir lee un subconjunto y lo manda aparte (`metadatos_imagenes[i]`).
 * Son INDICIOS que aporta el telefono, no prueba: se pueden manipular.
 *
 * Nunca lanza ni rechaza: lo malformado se descarta y el acta se guarda igual.
 */
final class MetadatosCliente
{
    public const ORIGENES = ['camara', 'galeria'];

    /**
     * @return array{origen: ?string, file_last_modified: ?string, exif: array<string, mixed>}|null
     *         null si no queda nada utilizable
     */
    public static function sanear(mixed $entrada): ?array
    {
        if (!is_array($entrada)) {
            return null;
        }

        $origen = $entrada['origen'] ?? null;
        $origen = is_string($origen) && in_array($origen, self::ORIGENES, true) ? $origen : null;
        $archivo = self::fecha($entrada['file_last_modified'] ?? null);

        $exifEntrada = is_array($entrada['exif'] ?? null) ? $entrada['exif'] : [];
        $exif = [];

        if (($fecha = self::fecha($exifEntrada['fecha'] ?? null)) !== null) {
            $exif['fecha'] = $fecha;
        }

        foreach (['software', 'make', 'model'] as $campo) {
            if (($texto = self::texto($exifEntrada[$campo] ?? null)) !== null) {
                $exif[$campo] = $texto;
            }
        }

        foreach (['gps_lat' => 90.0, 'gps_lng' => 180.0] as $campo => $limite) {
            $valor = $exifEntrada[$campo] ?? null;

            if ((is_int($valor) || is_float($valor)) && is_finite((float) $valor) && abs((float) $valor) <= $limite) {
                $exif[$campo] = round((float) $valor, 6);
            }
        }

        if ($origen === null && $archivo === null && $exif === []) {
            return null;
        }

        return ['origen' => $origen, 'file_last_modified' => $archivo, 'exif' => $exif];
    }

    /** Fecha legible por strtotime, normalizada a la zona de la aplicacion ('Y-m-d H:i:s'), o null. */
    private static function fecha(mixed $valor): ?string
    {
        if (!is_string($valor) || strlen($valor) > 40 || trim($valor) === '') {
            return null;
        }

        $fecha = Dates::parse(trim($valor));

        if ($fecha === null) {
            return null;
        }

        $anio = (int) $fecha->format('Y');

        // Fechas absurdas (EXIF en blanco "0000:00:00", reloj sin configurar) no sirven como indicio.
        if ($anio < 2000 || $anio > 2100) {
            return null;
        }

        return $fecha->setTimezone(Dates::timezone())->format('Y-m-d H:i:s');
    }

    private static function texto(mixed $valor): ?string
    {
        if (!is_string($valor)) {
            return null;
        }

        $limpio = trim((string) preg_replace('/[^\P{C}]/u', '', $valor));

        return $limpio === '' ? null : mb_substr($limpio, 0, 100);
    }
}
