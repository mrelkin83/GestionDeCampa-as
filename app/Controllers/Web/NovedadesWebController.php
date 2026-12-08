<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\NovedadDocumentosService;
use App\Services\NovedadImagenService;
use App\Services\NovedadService;
use App\Support\Descarga;

/**
 * Incidencias y reclamaciones ante jurados en la interfaz web (Fase E).
 *
 * La web se autentica con la sesion y no llama a /api desde el navegador:
 * estas rutas usan los mismos servicios que la API (NovedadService,
 * NovedadDocumentosService), de modo que reglas, permisos y auditoria son
 * unos solos. Ver exige diad.incidencias.view / diad.reclamaciones.view y
 * cambiar exige los .manage; ambos se comprueban en la ruta, y aqui solo se
 * decide que botones se muestran.
 */
final class NovedadesWebController extends WebController
{
    public function __construct(
        private readonly NovedadService $novedades = new NovedadService(),
        private readonly NovedadDocumentosService $documentos = new NovedadDocumentosService(),
        private readonly NovedadImagenService $imagenes = new NovedadImagenService()
    ) {
    }

    // -----------------------------------------------------------------
    // Incidencias
    // -----------------------------------------------------------------

    public function incidencias(Request $request): Response
    {
        $filtros = $request->only(['estado', 'gravedad', 'tipo', 'municipio_id', 'foto_revisar']);
        $resultado = $this->novedades->listarIncidencias($filtros, $request->integer('page', 1), 20);

        return $this->vista($request, 'pages/novedades/incidencias', [
            'titulo' => 'Incidencias del dia D',
            'resultado' => $resultado,
            'filtros' => $filtros,
            'municipios' => $this->municipiosConNovedades('incidencias_mesa'),
            'puedeGestionar' => $this->puede($request, 'diad.incidencias.manage'),
        ]);
    }

    public function incidencia(Request $request, string $id): Response
    {
        $detalle = $this->novedades->detalleIncidencia((int) $id, self::urlFoto(...));

        if ($detalle === null) {
            return $this->conError('/dia-d/incidencias', 'Esa incidencia no existe.');
        }

        return $this->vista($request, 'pages/novedades/incidencia', [
            'titulo' => 'Incidencia #' . (int) $id,
            'i' => $detalle,
            'puedeGestionar' => $this->puede($request, 'diad.incidencias.manage'),
            'asignables' => $this->novedades->usuariosCon('diad.incidencias.manage'),
        ]);
    }

    public function actualizarIncidencia(Request $request, string $id): Response
    {
        $datos = $request->only(['estado', 'gravedad', 'asignada_a', 'nota']);

        try {
            $incidencia = $this->novedades->actualizarIncidencia((int) $id, $datos, $request->user());
        } catch (ValidationException $e) {
            return $this->conError('/dia-d/incidencias/' . (int) $id, $this->primerError($e));
        }

        return $incidencia === null
            ? $this->conError('/dia-d/incidencias', 'Esa incidencia no existe.')
            : $this->conExito('/dia-d/incidencias/' . (int) $id, 'Incidencia actualizada.');
    }

    public function exportarIncidencias(Request $request): Response
    {
        $filtros = $request->only(['estado', 'gravedad', 'tipo', 'municipio_id', 'foto_revisar']);

        return Descarga::respuesta($this->documentos->incidenciasExcel($filtros), 'incidencias.xlsx', Descarga::MIME_XLSX);
    }

    // -----------------------------------------------------------------
    // Reclamaciones
    // -----------------------------------------------------------------

    public function reclamaciones(Request $request): Response
    {
        $filtros = $request->only(['estado', 'respuesta_jurado', 'causal', 'municipio_id', 'foto_revisar']);
        $resultado = $this->novedades->listarReclamaciones($filtros, $request->integer('page', 1), 20);

        return $this->vista($request, 'pages/novedades/reclamaciones', [
            'titulo' => 'Reclamaciones ante jurados',
            'resultado' => $resultado,
            'filtros' => $filtros,
            'municipios' => $this->municipiosConNovedades('reclamaciones_mesa'),
            'puedeGestionar' => $this->puede($request, 'diad.reclamaciones.manage'),
        ]);
    }

    public function reclamacion(Request $request, string $id): Response
    {
        $detalle = $this->novedades->detalleReclamacion((int) $id, self::urlFoto(...));

        if ($detalle === null) {
            return $this->conError('/dia-d/reclamaciones', 'Esa reclamacion no existe.');
        }

        return $this->vista($request, 'pages/novedades/reclamacion', [
            'titulo' => 'Reclamacion #' . (int) $id,
            'r' => $detalle,
            'puedeGestionar' => $this->puede($request, 'diad.reclamaciones.manage'),
            'abogados' => $this->novedades->usuariosCon('diad.reclamaciones.manage'),
        ]);
    }

    public function actualizarReclamacion(Request $request, string $id): Response
    {
        $datos = $request->only(['estado', 'abogado_id', 'nota_juridica', 'respuesta_jurado', 'detalle_respuesta', 'recuento_realizado']);

        try {
            $reclamacion = $this->novedades->actualizarReclamacion((int) $id, $datos, $request->user());
        } catch (ValidationException $e) {
            return $this->conError('/dia-d/reclamaciones/' . (int) $id, $this->primerError($e));
        }

        return $reclamacion === null
            ? $this->conError('/dia-d/reclamaciones', 'Esa reclamacion no existe.')
            : $this->conExito('/dia-d/reclamaciones/' . (int) $id, 'Reclamacion actualizada.');
    }

    public function exportarReclamaciones(Request $request): Response
    {
        $filtros = $request->only(['estado', 'respuesta_jurado', 'causal', 'municipio_id', 'foto_revisar']);

        return Descarga::respuesta($this->documentos->reclamacionesExcel($filtros), 'reclamaciones.xlsx', Descarga::MIME_XLSX);
    }

    public function pdfReclamacion(Request $request, string $id): Response
    {
        $pdf = $this->documentos->reclamacionPdf((int) $id);

        return $pdf === null
            ? $this->conError('/dia-d/reclamaciones', 'Esa reclamacion no existe.')
            : Descarga::respuesta($pdf, 'reclamacion-' . (int) $id . '.pdf', Descarga::MIME_PDF);
    }

    // -----------------------------------------------------------------
    // Fotos
    // -----------------------------------------------------------------

    /** Foto de una novedad, con la misma guarda que la API. */
    public function evidencia(Request $request, string $id): Response
    {
        return $this->imagenes->responder((int) $id, $request->user(), $this->novedades);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    public static function urlFoto(int $evidenciaId): string
    {
        return '/dia-d/novedades/evidencia/' . $evidenciaId;
    }

    private function puede(Request $request, string $permiso): bool
    {
        $usuario = $request->user();

        return $usuario !== null && method_exists($usuario, 'hasPermission') && $usuario->hasPermission($permiso);
    }

    private function primerError(ValidationException $e): string
    {
        foreach ($e->errors() as $mensajes) {
            if ($mensajes !== []) {
                return (string) $mensajes[0];
            }
        }

        return 'Datos de validacion incorrectos.';
    }

    /**
     * Municipios con al menos una novedad, para el filtro.
     *
     * @return list<array{id: int, nombre: string}>
     */
    private function municipiosConNovedades(string $tabla): array
    {
        $sql = $tabla === 'incidencias_mesa'
            ? 'SELECT DISTINCT mu.`id`, mu.`nombre` FROM `incidencias_mesa` n INNER JOIN `puestos_votacion` p ON p.`id` = n.`puesto_id`'
            : 'SELECT DISTINCT mu.`id`, mu.`nombre` FROM `reclamaciones_mesa` n INNER JOIN `mesas` m ON m.`id` = n.`mesa_id`'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`';

        return array_map(static fn (array $f): array => ['id' => (int) $f['id'], 'nombre' => (string) $f['nombre']], Database::connection()->select(
            $sql . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` ORDER BY mu.`nombre`'
        ));
    }
}
