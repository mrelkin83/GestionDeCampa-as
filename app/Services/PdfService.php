<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\View;
use Dompdf\Dompdf;
use RuntimeException;

/**
 * Generacion de PDF a partir de una vista.
 *
 * Es la parte comun de los reportes (ReporteService) y de las credenciales
 * de testigos: renderiza una plantilla de views/ con los datos dados y la
 * pasa por dompdf, que no ejecuta JavaScript ni descarga recursos externos
 * (todo el estilo va en linea en la plantilla).
 */
final class PdfService
{
    /**
     * Devuelve el contenido binario de un PDF.
     *
     * @param string $vista plantilla sin extension, por ejemplo 'reportes/pdf'
     * @param array<string, mixed> $datos variables de la plantilla
     * @param string $papel tamano de papel de dompdf ('letter', 'a4', 'a5'...)
     * @param string $orientacion 'portrait' o 'landscape'
     * @throws RuntimeException si falta dompdf
     */
    public static function desdeVista(
        string $vista,
        array $datos,
        string $papel = 'letter',
        string $orientacion = 'portrait'
    ): string {
        if (!class_exists(Dompdf::class)) {
            throw new RuntimeException('Falta la libreria dompdf: ejecute "composer install".');
        }

        $html = View::render($vista, $datos);

        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($papel, $orientacion);
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
