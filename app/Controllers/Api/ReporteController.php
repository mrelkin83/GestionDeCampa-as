<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Models\Reporte;
use App\Services\ReporteService;

/**
 * Reportes exportables en PDF, Excel y CSV.
 *
 * La generacion es sincrona: el registro queda en 'completado' o en
 * 'error' antes de responder, asi que el cliente no tiene que sondear.
 */
final class ReporteController extends Controller
{
    public function __construct(
        private readonly ReporteService $reportes = new ReporteService()
    ) {
    }

    public function index(Request $request): Response
    {
        $campanaId = $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        if (!$this->puedeAccederACampana($request, (int) $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $query = Reporte::query();
        Reporte::scopeCampana($query, (int) $campanaId);

        /** @var list<Reporte> $reportes */
        $reportes = $query
            ->orderBy('reportes.created_at', 'desc')
            ->orderBy('reportes.id', 'desc')
            ->get();

        return $this->success(array_map(static fn (Reporte $r): array => $r->toArray(), $reportes));
    }

    public function generar(Request $request): Response
    {
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'nombre' => 'required|string|max:200',
            'descripcion' => 'nullable|string|max:500',
            'tipo' => 'required|in:votantes,financiero,comunicacion,eventos,general',
            'formato' => 'required|in:pdf,excel,csv',
            'filtros' => 'nullable|array',
            'incluir_graficos' => 'nullable|boolean',
            'incluir_tablas_detalle' => 'nullable|boolean',
            'incluir_comparativas' => 'nullable|boolean',
        ]);

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        // Exportar votantes (datos personales) exige su permiso propio.
        if ($datos['tipo'] === 'votantes'
            && !$this->user($request)->hasPermission(ReporteService::PERMISO_EXPORTAR_VOTANTES)
        ) {
            return $this->forbidden('No tiene permiso para exportar votantes');
        }

        $reporte = Reporte::create([
            'campana_id' => $campanaId,
            'generado_por_id' => $this->user($request)->getKey(),
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'tipo' => $datos['tipo'],
            'formato' => $datos['formato'],
            'filtros' => $datos['filtros'] ?? [],
            'incluir_graficos' => $request->has('incluir_graficos') ? $request->boolean('incluir_graficos') : true,
            'incluir_tablas_detalle' => $request->has('incluir_tablas_detalle') ? $request->boolean('incluir_tablas_detalle') : true,
            'incluir_comparativas' => $request->has('incluir_comparativas') ? $request->boolean('incluir_comparativas') : true,
            'estado' => 'generando',
        ]);

        $this->reportes->generar($reporte);
        $reporte->refresh();

        return $this->created(
            $reporte->toArray(),
            $reporte->getAttribute('estado') === 'completado'
                ? 'Reporte generado exitosamente'
                : 'No se pudo generar el reporte'
        );
    }

    public function descargar(Request $request, string $id): Response
    {
        $reporte = Reporte::find((int) $id);

        if ($reporte === null) {
            return $this->notFound('Reporte no encontrado');
        }

        if (!$this->puedeAcceder($request, $reporte)) {
            return $this->forbidden('No tiene acceso a este reporte');
        }

        if ((string) $reporte->getAttribute('tipo') === 'votantes'
            && !$this->user($request)->hasPermission(ReporteService::PERMISO_EXPORTAR_VOTANTES)
        ) {
            return $this->forbidden('No tiene permiso para exportar votantes');
        }

        $ruta = $reporte->getAttribute('archivo_path');

        if ($reporte->getAttribute('estado') !== 'completado' || !is_string($ruta) || $ruta === '') {
            return $this->error('El reporte todavia no esta listo para descargar', 409);
        }

        $absoluta = $this->reportes->rutaAbsoluta($ruta);

        if (!is_file($absoluta)) {
            return $this->notFound('El archivo del reporte ya no existe');
        }

        $nombre = $this->reportes->slug((string) $reporte->getAttribute('nombre'))
            . '.' . pathinfo($ruta, PATHINFO_EXTENSION);

        return Response::download($absoluta, $nombre);
    }

    public function destroy(Request $request, string $id): Response
    {
        $reporte = Reporte::find((int) $id);

        if ($reporte === null) {
            return $this->notFound('Reporte no encontrado');
        }

        if (!$this->puedeAcceder($request, $reporte)) {
            return $this->forbidden('No tiene acceso a este reporte');
        }

        $ruta = $reporte->getAttribute('archivo_path');

        // El archivo se borra con el registro: dejarlo huerfano en disco
        // solo ocupa espacio y deja datos de campana accesibles.
        if (is_string($ruta) && $ruta !== '') {
            $absoluta = $this->reportes->rutaAbsoluta($ruta);

            if (is_file($absoluta)) {
                unlink($absoluta);
            }
        }

        $reporte->delete();

        return $this->success(null, 'Reporte eliminado exitosamente');
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    private function puedeAccederACampana(Request $request, int $campanaId): bool
    {
        $usuario = $this->user($request);

        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);
    }

    private function puedeAcceder(Request $request, Model $reporte): bool
    {
        return $this->puedeAccederACampana($request, (int) $reporte->getAttribute('campana_id'));
    }
}
