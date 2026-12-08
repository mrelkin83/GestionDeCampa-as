<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Models\PrecountEvidence;

/**
 * Guarda las fotos de las actas de preconteo.
 *
 * El testigo las envia en base64 desde la aplicacion, incluso despues de
 * horas sin conexion. Aqui se escriben a disco, se les calcula el hash
 * SHA-256 -que es la prueba de que el archivo servido es el que se
 * reporto- y se genera la miniatura con GD, la misma extension de PHP que
 * usaba el trabajo anterior.
 *
 * Se hace en el momento, no en segundo plano: una foto de acta que se
 * pierde no se recupera, y el proceso trabajador aun no existe.
 */
final class ActaImagenService
{
    /** Ancho maximo de la miniatura, en pixeles. */
    private const ANCHO_MINIATURA = 320;

    /** Tipos de imagen que se aceptan. */
    private const TIPOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Guarda una imagen y devuelve su fila de evidencia.
     *
     * $imagenBase64 admite tanto el base64 crudo como el formato
     * 'data:image/jpeg;base64,...' que envian los navegadores.
     */
    public function guardar(int $recordId, string $imagenBase64, bool $legible = true): ?PrecountEvidence
    {
        $crudo = $this->decodificar($imagenBase64);

        if ($crudo === null) {
            Logger::warning('Imagen de acta descartada: base64 invalido', ['record_id' => $recordId]);

            return null;
        }

        // El hash se calcula sobre la imagen decodificada, no sobre el
        // texto base64: asi coincide con el archivo que queda en disco.
        $hash = hash('sha256', $crudo);
        $extension = $this->extension($crudo);

        if ($extension === null) {
            Logger::warning('Imagen de acta descartada: tipo no admitido', ['record_id' => $recordId]);

            return null;
        }

        $nombre = $recordId . '-' . substr($hash, 0, 16) . '.' . $extension;
        $directorio = ActaAlmacen::directorio();

        if (!is_dir($directorio) && !mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            return $this->evidenciaFallida($recordId, $hash, 'No se pudo crear el directorio de actas.');
        }

        if (file_put_contents($directorio . '/' . $nombre, $crudo) === false) {
            return $this->evidenciaFallida($recordId, $hash, 'No se pudo escribir la imagen en disco.');
        }

        $miniatura = $this->miniatura($crudo, $directorio, $nombre);

        return PrecountEvidence::create([
            'precount_record_id' => $recordId,
            'imagen_url' => '/storage/uploads/actas/' . $nombre,
            'thumbnail_url' => $miniatura === null ? null : '/storage/uploads/actas/' . $miniatura,
            'hash_imagen' => $hash,
            'legible' => $legible,
            // Guardar no es procesar: lo pone en true el lector de IA al terminar.
            'procesado' => false,
            'tamanio_kb' => round(strlen($crudo) / 1024, 2),
        ]);
    }

    /** Decodifica el base64, con o sin prefijo de tipo de dato. */
    public function decodificar(string $valor): ?string
    {
        $valor = trim($valor);

        if ($valor === '') {
            return null;
        }

        if (str_starts_with($valor, 'data:')) {
            $coma = strpos($valor, ',');

            if ($coma === false) {
                return null;
            }

            $valor = substr($valor, $coma + 1);
        }

        $crudo = base64_decode($valor, true);

        return $crudo === false || $crudo === '' ? null : $crudo;
    }

    /** Extension segun el tipo real del contenido, no segun lo que diga el cliente. */
    public function extension(string $crudo): ?string
    {
        if (!function_exists('getimagesizefromstring')) {
            return 'jpg';
        }

        $info = @getimagesizefromstring($crudo);

        // Tope de megapixeles: una bomba de descompresion se rechaza aqui, antes de decodificar.
        if ($info === false || !\App\Support\ImagenSegura::dimensionesAceptables($crudo)) {
            return null;
        }

        return self::TIPOS[$info['mime'] ?? ''] ?? null;
    }

    /** Genera la miniatura. Devuelve su nombre, o null si no se pudo. */
    private function miniatura(string $crudo, string $directorio, string $nombre): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $imagen = \App\Support\ImagenSegura::crear($crudo);

        if ($imagen === false) {
            return null;
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);

        if ($ancho <= 0 || $alto <= 0) {
            imagedestroy($imagen);

            return null;
        }

        $nuevoAncho = min(self::ANCHO_MINIATURA, $ancho);
        $nuevoAlto = (int) max(1, round($alto * ($nuevoAncho / $ancho)));

        // imagescale bilinear fijo: ~6x mas rapido que imagecopyresampled
        // (que pesa ~160 ms en un acta) y suficiente para una vista previa.
        $destino = imagescale($imagen, $nuevoAncho, $nuevoAlto, IMG_BILINEAR_FIXED);

        if ($destino === false) {
            imagedestroy($imagen);

            return null;
        }

        $nombreMiniatura = 'thumb-' . pathinfo($nombre, PATHINFO_FILENAME) . '.jpg';
        $escrita = imagejpeg($destino, $directorio . '/' . $nombreMiniatura, 80);

        imagedestroy($destino);
        imagedestroy($imagen);

        return $escrita ? $nombreMiniatura : null;
    }

    private function evidenciaFallida(int $recordId, string $hash, string $error): PrecountEvidence
    {
        Logger::error('No se pudo guardar la imagen del acta', ['record_id' => $recordId, 'error' => $error]);

        return PrecountEvidence::create([
            'precount_record_id' => $recordId,
            'imagen_url' => 'pendiente',
            'hash_imagen' => $hash,
            'legible' => false,
            'procesado' => false,
            'error_procesamiento' => $error,
        ]);
    }
}
