<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Models\Reporte;
use App\Services\AnalyticsService;
use App\Services\ReporteService;

/**
 * Analitica y reportes exportables.
 *
 * Las tres vistas -resumen, votantes y financiero- usan el mismo servicio
 * que la API, de modo que las cifras de la pantalla y las del JSON no
 * pueden divergir. Los reportes se generan en el momento y quedan
 * descargables.
 */
final class AnalyticsWebController extends WebController
{
    public function __construct(
        private readonly AnalyticsService $analytics = new AnalyticsService(),
        private readonly ReporteService $reportes = new ReporteService()
    ) {
    }

    /** Resumen, votantes o financiero segun la vista pedida. */
    public function panel(Request $request, string $vista = 'resumen'): Response
    {
        $campanaId = $this->campanaId($request);
        $filtros = [
            'fecha_inicio' => $request->string('fecha_inicio'),
            'fecha_fin' => $request->string('fecha_fin'),
        ];
        $filtros = array_filter($filtros, static fn (string $v): bool => $v !== '');

        $datos = null;

        if ($campanaId !== null) {
            $datos = match ($vista) {
                'votantes' => $this->analytics->votantes($campanaId, $filtros),
                'financiero' => $this->analytics->financiero($campanaId, $filtros),
                default => $this->analytics->general($campanaId, $filtros),
            };
        }

        return $this->vista($request, 'pages/analytics/panel', [
            'titulo' => 'Analitica',
            'vista' => $vista,
            'datos' => $datos,
            'filtros' => $filtros,
        ]);
    }

    public function reportes(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $reportes = [];

        if ($campanaId !== null) {
            $query = Reporte::query();
            Reporte::scopeCampana($query, $campanaId);
            $reportes = $query
                ->orderBy('reportes.created_at', 'desc')
                ->orderBy('reportes.id', 'desc')
                ->limit(50)
                ->get();
        }

        return $this->vista($request, 'pages/analytics/reportes', [
            'titulo' => 'Reportes',
            'reportes' => $reportes,
        ]);
    }

    public function generar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/analytics/reportes', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'nombre' => 'required|string|max:200',
            'tipo' => 'required|in:votantes,financiero,comunicacion,eventos,general',
            'formato' => 'required|in:pdf,excel,csv',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
        ]);

        if ($datos === null) {
            return $this->redirigir('/analytics/reportes');
        }

        // Exportar votantes (datos personales) exige su permiso propio.
        if ($datos['tipo'] === 'votantes'
            && !($request->user()?->hasPermission(ReporteService::PERMISO_EXPORTAR_VOTANTES) ?? false)
        ) {
            return $this->conError('/analytics/reportes', 'No tienes permiso para exportar votantes.');
        }

        $reporte = Reporte::create([
            'campana_id' => $campanaId,
            'generado_por_id' => $request->user()?->getKey(),
            'nombre' => $datos['nombre'],
            'tipo' => $datos['tipo'],
            'formato' => $datos['formato'],
            'filtros' => array_filter([
                'fecha_inicio' => $datos['fecha_inicio'] ?? null,
                'fecha_fin' => $datos['fecha_fin'] ?? null,
            ]),
            'estado' => 'generando',
        ]);

        // La generacion es sincrona: el archivo queda listo antes de
        // responder, asi que no hace falta sondear.
        $this->reportes->generar($reporte);
        $reporte->refresh();

        return (string) $reporte->getAttribute('estado') === 'completado'
            ? $this->conExito('/analytics/reportes', 'Reporte generado.')
            : $this->conError('/analytics/reportes', 'No se pudo generar: ' . $reporte->getAttribute('mensaje_error'));
    }

    public function descargar(Request $request, string $id): Response
    {
        $reporte = Reporte::find((int) $id);

        if ($reporte === null || !$this->puedeVer($request, $reporte)) {
            return $this->conError('/analytics/reportes', 'Ese reporte no existe o no es de tu campana.');
        }

        if ((string) $reporte->getAttribute('tipo') === 'votantes'
            && !($request->user()?->hasPermission(ReporteService::PERMISO_EXPORTAR_VOTANTES) ?? false)
        ) {
            return $this->conError('/analytics/reportes', 'No tienes permiso para exportar votantes.');
        }

        $ruta = $reporte->getAttribute('archivo_path');

        if ((string) $reporte->getAttribute('estado') !== 'completado' || !is_string($ruta) || $ruta === '') {
            return $this->conError('/analytics/reportes', 'Ese reporte no esta listo.');
        }

        $absoluta = $this->reportes->rutaAbsoluta($ruta);

        if (!is_file($absoluta)) {
            return $this->conError('/analytics/reportes', 'El archivo del reporte ya no existe.');
        }

        return Response::download(
            $absoluta,
            $this->reportes->slug((string) $reporte->getAttribute('nombre')) . '.' . pathinfo($ruta, PATHINFO_EXTENSION)
        );
    }

    public function borrar(Request $request, string $id): Response
    {
        $reporte = Reporte::find((int) $id);

        if ($reporte === null || !$this->puedeVer($request, $reporte)) {
            return $this->conError('/analytics/reportes', 'Ese reporte no existe o no es de tu campana.');
        }

        $ruta = $reporte->getAttribute('archivo_path');

        if (is_string($ruta) && $ruta !== '') {
            $absoluta = $this->reportes->rutaAbsoluta($ruta);

            if (is_file($absoluta)) {
                unlink($absoluta);
            }
        }

        $reporte->delete();

        return $this->conExito('/analytics/reportes', 'Reporte eliminado.');
    }
}
