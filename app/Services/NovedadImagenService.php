<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Model;
use App\Core\Response;

/**
 * Fotos de las incidencias y de las reclamaciones.
 *
 * Mismo criterio que las fotos de las actas (ActaImagenService): base64
 * desde la aplicacion, validacion por el contenido real, SHA-256 de la
 * imagen decodificada y nunca una ruta estatica. Viven en la subcarpeta
 * 'novedades' del almacen de actas (ActaAlmacen::directorio()) y se
 * entregan solo por el controlador, con la guarda de NovedadService.
 */
final class NovedadImagenService
{
    /** Fotos por incidencia o reclamacion. */
    public const MAX_IMAGENES = 5;

    private const MIMES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(private readonly ActaImagenService $validador = new ActaImagenService())
    {
    }

    public static function directorio(): string
    {
        return ActaAlmacen::directorio() . '/novedades';
    }

    /**
     * Guarda una imagen y devuelve su fila de evidencia, o null si el base64
     * o el tipo de imagen no son validos.
     *
     * @param 'incidencia'|'reclamacion' $entidad
     * @return array<string, mixed>|null
     */
    public function guardar(string $entidad, int $entidadId, string $imagenBase64, ?int $usuarioId): ?array
    {
        $crudo = $this->validador->decodificar($imagenBase64);

        if ($crudo === null) {
            Logger::warning('Foto de novedad descartada: base64 invalido', ['entidad' => $entidad, 'id' => $entidadId]);

            return null;
        }

        $extension = $this->validador->extension($crudo);

        if ($extension === null) {
            Logger::warning('Foto de novedad descartada: tipo no admitido', ['entidad' => $entidad, 'id' => $entidadId]);

            return null;
        }

        $hash = hash('sha256', $crudo);
        $nombre = $entidad[0] . $entidadId . '-' . substr($hash, 0, 16) . '.' . $extension;
        $directorio = self::directorio();

        if (!is_dir($directorio) && !mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            Logger::error('No se pudo crear el directorio de novedades', ['directorio' => $directorio]);

            return null;
        }

        if (file_put_contents($directorio . '/' . $nombre, $crudo) === false) {
            Logger::error('No se pudo escribir la foto de la novedad', ['archivo' => $nombre]);

            return null;
        }

        $mime = self::MIMES[$extension] ?? 'application/octet-stream';
        $ahora = Dates::nowString();
        $id = Database::connection()->insert(
            'INSERT INTO `novedad_evidencias` (`entidad`, `entidad_id`, `ruta`, `mime`, `tamano`, `sha256`, `creada_por`, `created_at`)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$entidad, $entidadId, $nombre, $mime, strlen($crudo), $hash, $usuarioId, $ahora]
        );

        return ['id' => $id, 'entidad' => $entidad, 'entidad_id' => $entidadId, 'ruta' => $nombre,
            'mime' => $mime, 'tamano' => strlen($crudo), 'sha256' => $hash];
    }

    /** Ruta absoluta de la foto, o null si no existe o el nombre se sale de la carpeta. */
    public function ruta(string $nombre): ?string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $nombre) !== 1 || str_contains($nombre, '..')) {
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

    /** Entrega la foto de una evidencia con la guarda de acceso de NovedadService. */
    public function responder(int $evidenciaId, ?Model $usuario, NovedadService $novedades): Response
    {
        if ($usuario === null) {
            return Response::error('No autenticado.', 401);
        }

        $evidencia = $novedades->evidencia($evidenciaId);

        if ($evidencia === null) {
            return Response::error('Evidencia no encontrada.', 404);
        }

        if (!$novedades->puedeVerEvidencia($usuario, $evidencia)) {
            return Response::error('No tienes permiso para ver esta imagen.', 403);
        }

        $ruta = $this->ruta((string) $evidencia['ruta']);
        $contenido = $ruta === null ? false : file_get_contents($ruta);

        if ($contenido === false) {
            return Response::error('La imagen no esta disponible.', 404);
        }

        // Integridad: el archivo servido es el que se subio.
        if (!hash_equals((string) $evidencia['sha256'], hash('sha256', $contenido))) {
            Auditoria::registrar('evidencia.alterada', 'novedad_evidencia', (int) $evidencia['id'], [
                'entidad' => $evidencia['entidad'], 'entidad_id' => (int) $evidencia['entidad_id'],
            ]);

            return Response::error('La foto no supera la verificacion de integridad y no se entrega.', 409);
        }

        return Response::make($contenido, 200)->withHeaders([
            'Content-Type' => (string) $evidencia['mime'],
            'Content-Length' => (string) strlen($contenido),
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Foto reducida como data URI (para el PDF: dompdf no descarga recursos). */
    public function dataUri(string $nombre, int $anchoMaximo = 640): ?string
    {
        $ruta = $this->ruta($nombre);
        $crudo = $ruta === null ? false : file_get_contents($ruta);

        if ($crudo === false) {
            return null;
        }

        if (function_exists('imagecreatefromstring')) {
            $imagen = \App\Support\ImagenSegura::crear($crudo);

            if ($imagen !== false) {
                $ancho = imagesx($imagen);
                $alto = imagesy($imagen);

                if ($ancho > 0 && $alto > 0) {
                    $nuevoAncho = min($anchoMaximo, $ancho);
                    $reducida = imagescale($imagen, $nuevoAncho, (int) max(1, round($alto * ($nuevoAncho / $ancho))), IMG_BILINEAR_FIXED);

                    if ($reducida !== false) {
                        ob_start();
                        imagejpeg($reducida, null, 78);
                        $jpeg = (string) ob_get_clean();
                        imagedestroy($reducida);
                        imagedestroy($imagen);

                        return 'data:image/jpeg;base64,' . base64_encode($jpeg);
                    }
                }

                imagedestroy($imagen);
            }
        }

        $mime = self::MIMES[strtolower(pathinfo($nombre, PATHINFO_EXTENSION))] ?? 'image/jpeg';

        return 'data:' . $mime . ';base64,' . base64_encode($crudo);
    }
}
