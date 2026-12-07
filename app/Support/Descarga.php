<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Response;

/**
 * Respuesta de descarga para un contenido que se genero en memoria
 * (PDF, Excel, CSV): Response::download solo sirve archivos en disco.
 */
final class Descarga
{
    public const MIME_PDF = 'application/pdf';

    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const MIME_CSV = 'text/csv; charset=utf-8';

    public static function respuesta(string $contenido, string $nombre, string $mime): Response
    {
        return Response::make($contenido)
            ->header('Content-Type', $mime)
            ->header('Content-Disposition', 'attachment; filename="' . str_replace(['"', "\r", "\n"], '', $nombre) . '"')
            ->header('Content-Length', (string) strlen($contenido))
            // Datos personales de testigos: nada en caches compartidas.
            ->header('Cache-Control', 'private, no-store');
    }
}
