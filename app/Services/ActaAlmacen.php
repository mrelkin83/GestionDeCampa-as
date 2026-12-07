<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Config;
use App\Models\PrecountEvidence;

/**
 * Ubicacion de las fotos de las actas en disco.
 *
 * El directorio sale de la configuracion (ACTAS_PATH), de modo que en
 * produccion puede vivir fuera del docroot. Las fotos nunca se sirven como
 * archivos estaticos: se entregan por el endpoint autenticado de
 * evidencias, y es aqui donde se resuelve la ruta real de cada una con
 * proteccion contra path traversal.
 */
final class ActaAlmacen
{
    /** Nombre de archivo admitido: el que genera ActaImagenService. */
    private const PATRON_NOMBRE = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    /** Tipos de imagen que se sirven, segun la extension guardada. */
    private const MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /** Directorio configurado (puede no existir todavia). */
    public static function directorio(): string
    {
        $configurado = trim((string) Config::get('app.actas_path', ''));

        if ($configurado === '') {
            $configurado = 'storage/uploads/actas';
        }

        // Ruta absoluta: unidad de Windows (C:\ o C:/), raiz de Unix o UNC.
        $absoluta = preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\\\\\)#', $configurado) === 1;

        return rtrim($absoluta ? $configurado : App::instance()->basePath($configurado), '/\\');
    }

    /** URL del endpoint autenticado que sirve la foto de una evidencia. */
    public static function urlImagen(int $evidenciaId, bool $miniatura = false): string
    {
        return '/api/internal/preconteo/evidencia/' . $evidenciaId . '/imagen' . ($miniatura ? '?miniatura=1' : '');
    }

    /**
     * Ruta absoluta del archivo de una evidencia, o null si no existe o si
     * el nombre guardado intenta salirse del directorio de actas.
     *
     * Se usa solo el ultimo segmento del nombre guardado, se valida contra
     * una lista cerrada de caracteres y se comprueba con realpath que el
     * archivo quede dentro del directorio.
     */
    public static function rutaDe(PrecountEvidence $evidencia, bool $miniatura = false): ?string
    {
        $url = (string) $evidencia->getAttribute($miniatura ? 'thumbnail_url' : 'imagen_url');

        if ($url === '' || $url === 'pendiente') {
            return null;
        }

        return self::resolver($url);
    }

    /** Resuelve un nombre (o URL antigua con ese nombre al final) dentro del directorio. */
    public static function resolver(string $nombreOUrl): ?string
    {
        $nombre = basename(str_replace('\\', '/', (string) parse_url($nombreOUrl, PHP_URL_PATH)));

        if ($nombre === '' || preg_match(self::PATRON_NOMBRE, $nombre) !== 1 || str_contains($nombre, '..')) {
            return null;
        }

        $base = realpath(self::directorio());

        if ($base === false) {
            return null;
        }

        $real = realpath($base . DIRECTORY_SEPARATOR . $nombre);

        if ($real === false || !is_file($real) || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    public static function mimeDe(string $ruta): string
    {
        return self::MIMES[strtolower(pathinfo($ruta, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}
