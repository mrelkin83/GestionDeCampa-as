<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\ReporteCne;
use App\Services\Auditoria;
use App\Services\Finanzas\LibroIngresosGastosService;
use App\Support\Descarga;
use RuntimeException;

/**
 * /finanzas/reporte-cne: libro de ingresos y gastos de campana (permiso finanzas.reporte_cne).
 *
 * NO es el formato oficial de Cuentas Claras. Generar el libro NO marca nada como reportado: eso es una accion
 * explicita y separada ("Marcar como reportados"), auditada y reversible solo por un super_admin.
 */
final class ReporteCneWebController extends WebController
{
    private const MIME = [
        'pdf' => Descarga::MIME_PDF,
        'xlsx' => Descarga::MIME_XLSX,
        'csv' => Descarga::MIME_CSV,
    ];

    public function index(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));
        $servicio = new LibroIngresosGastosService();

        [$desde, $hasta] = $this->periodo($request);
        $vista = null;
        $historial = ['data' => [], 'meta' => []];

        if ($campana !== null) {
            $vista = $servicio->construir((int) $campana->getKey(), $desde, $hasta);
            $historial = ReporteCne::with('generadoPor')
                ->where('reportes_cne.campana_id', '=', (int) $campana->getKey())
                ->orderBy('reportes_cne.id', 'desc')
                ->paginate(10, max(1, $request->integer('page', 1)));
        }

        return $this->vista($request, 'pages/finanzas/reporte-cne', [
            'titulo' => 'Reporte CNE',
            'desde' => $desde,
            'hasta' => $hasta,
            'libro' => $vista,
            'historial' => $historial,
            'esSuperAdmin' => $this->nombreDelRol($request->user()) === 'super_admin',
        ]);
    }

    public function generar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/finanzas/reporte-cne', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'desde' => 'required|date',
            'hasta' => 'required|date',
            'tipo' => 'required|in:' . implode(',', LibroIngresosGastosService::TIPOS),
            'formato' => 'required|in:' . implode(',', LibroIngresosGastosService::FORMATOS),
        ]);

        if ($datos === null) {
            return $this->redirigir('/finanzas/reporte-cne');
        }

        if (strtotime((string) $datos['hasta']) < strtotime((string) $datos['desde'])) {
            return $this->conError('/finanzas/reporte-cne', 'La fecha final no puede ser anterior a la inicial.');
        }

        try {
            $reporte = (new LibroIngresosGastosService())->generar(
                $campanaId,
                $request->user(),
                (string) $datos['desde'],
                (string) $datos['hasta'],
                (string) $datos['tipo'],
                (string) $datos['formato'],
                $request->boolean('incluir_codigo')
            );
        } catch (RuntimeException $e) {
            return $this->conError('/finanzas/reporte-cne', 'No se pudo generar el libro: ' . $e->getMessage());
        }

        return $this->conExito(
            '/finanzas/reporte-cne',
            'Libro generado (SHA-256 ' . substr((string) $reporte->getAttribute('archivo_hash'), 0, 16) . '...). Todavia no se marco nada como reportado.'
        );
    }

    public function descargar(Request $request, string $id): Response
    {
        $reporte = $this->reporte($request, $id);

        if ($reporte === null) {
            return $this->conError('/finanzas/reporte-cne', 'Ese libro no existe o no es de tu campana.');
        }

        $servicio = new LibroIngresosGastosService();
        $ruta = $servicio->rutaAbsoluta($reporte);

        if ($ruta === null) {
            return $this->conError('/finanzas/reporte-cne', 'El archivo del libro ya no existe.');
        }

        // Si el archivo cambio desde que se genero, no se entrega como si fuera el original.
        if (!$servicio->integro($reporte)) {
            Auditoria::registrar('finanzas.libro_alterado', 'reporte_cne', (int) $reporte->getKey(), ['campana_id' => (int) $reporte->getAttribute('campana_id')]);

            return $this->conError('/finanzas/reporte-cne', 'El archivo no coincide con el hash registrado al generarlo: no se entrega.');
        }

        $formato = (string) $reporte->getAttribute('formato');
        Auditoria::registrar('finanzas.libro_descargado', 'reporte_cne', (int) $reporte->getKey(), ['formato' => $formato]);

        return Descarga::respuesta(
            (string) file_get_contents($ruta),
            'libro-ingresos-gastos-' . $reporte->getKey() . '.' . $formato,
            self::MIME[$formato] ?? 'application/octet-stream'
        );
    }

    public function marcar(Request $request, string $id): Response
    {
        $reporte = $this->reporte($request, $id);

        if ($reporte === null) {
            return $this->conError('/finanzas/reporte-cne', 'Ese libro no existe o no es de tu campana.');
        }

        try {
            $resultado = (new LibroIngresosGastosService())->marcarReportados($reporte, $request->user());
        } catch (RuntimeException $e) {
            return $this->conError('/finanzas/reporte-cne', $e->getMessage());
        }

        return $this->conExito(
            '/finanzas/reporte-cne',
            'Marcados como reportados: ' . $resultado['gastos'] . ' gastos y ' . $resultado['donaciones'] . ' donaciones.'
        );
    }

    /** Solo super_admin (lo exige la ruta). Exige un motivo. */
    public function desmarcar(Request $request, string $id): Response
    {
        $reporte = $this->reporte($request, $id);

        if ($reporte === null) {
            return $this->conError('/finanzas/reporte-cne', 'Ese libro no existe o no es de tu campana.');
        }

        $motivo = trim($request->string('motivo'));

        if (mb_strlen($motivo) < 5) {
            return $this->conError('/finanzas/reporte-cne', 'Indica el motivo de la reversion (minimo 5 caracteres).');
        }

        try {
            $resultado = (new LibroIngresosGastosService())->desmarcarReportados($reporte, $request->user(), $motivo);
        } catch (RuntimeException $e) {
            return $this->conError('/finanzas/reporte-cne', $e->getMessage());
        }

        return $this->conExito(
            '/finanzas/reporte-cne',
            'Marca revertida: ' . $resultado['gastos'] . ' gastos y ' . $resultado['donaciones'] . ' donaciones vuelven a "sin reportar".'
        );
    }

    // -----------------------------------------------------------------

    private function reporte(Request $request, string $id): ?ReporteCne
    {
        if (!ctype_digit($id)) {
            return null;
        }

        /** @var ReporteCne|null $reporte */
        $reporte = ReporteCne::find((int) $id);

        if ($reporte === null || !$this->puedeVer($request, $reporte)) {
            return null;
        }

        return $reporte;
    }

    /** @return array{0: string, 1: string} periodo pedido o, por omision, el ano en curso hasta hoy */
    private function periodo(Request $request): array
    {
        $hoy = Dates::today();
        $desde = $request->string('desde');
        $hasta = $request->string('hasta');

        $valido = static fn (string $f): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) === 1 && strtotime($f) !== false;

        $desde = $valido($desde) ? $desde : substr($hoy, 0, 4) . '-01-01';
        $hasta = $valido($hasta) ? $hasta : $hoy;

        if (strtotime($hasta) < strtotime($desde)) {
            $hasta = $desde;
        }

        return [$desde, $hasta];
    }
}
