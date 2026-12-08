<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\NovedadDocumentosService;
use App\Services\NovedadImagenService;
use App\Services\NovedadService;
use App\Support\Descarga;

/**
 * Incidencias del testigo y reclamaciones ante los jurados (Fase E).
 *
 * El testigo las crea (diad.actas.create) desde la PWA, incluso en diferido:
 * ambas son idempotentes por uuid_cliente. Coordinacion y abogados las
 * gestionan con diad.incidencias.* y diad.reclamaciones.* (los permisos se
 * aplican en la ruta). Las fotos solo se entregan por aqui, con guarda.
 */
final class NovedadController extends Controller
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private readonly NovedadService $novedades = new NovedadService(),
        private readonly NovedadImagenService $imagenes = new NovedadImagenService(),
        private readonly NovedadDocumentosService $documentos = new NovedadDocumentosService()
    ) {
    }

    // -----------------------------------------------------------------
    // Testigo
    // -----------------------------------------------------------------

    public function storeIncidencia(Request $request): Response
    {
        $datos = $this->validate($request, [
            'tipo' => 'required|in:' . implode(',', array_keys(NovedadService::TIPOS)),
            'mesa_id' => 'nullable|integer',
            'puesto_id' => 'nullable|integer',
            'descripcion' => 'required|string|min:10|max:2000',
            'ocurrida_at' => 'nullable|string|max:40',
            'latitud' => 'nullable|numeric',
            'longitud' => 'nullable|numeric',
            'uuid_cliente' => ['nullable', 'regex:' . self::UUID],
            'imagenes' => 'nullable|array',
            'calidad_fotos' => 'nullable|array',
        ]);

        $resultado = $this->novedades->crearIncidencia($this->user($request), $datos, (array) ($datos['imagenes'] ?? []), $datos['calidad_fotos'] ?? null);

        return $this->respuestaCreacion($resultado, 'Incidencia registrada');
    }

    public function storeReclamacion(Request $request): Response
    {
        $datos = $this->validate($request, [
            'mesa_id' => 'required|integer',
            'election_position_id' => 'nullable|integer',
            'precount_record_id' => 'nullable|integer',
            'causal' => 'required|in:' . implode(',', array_keys(NovedadService::CAUSALES)),
            'hechos' => 'required|string|min:10|max:4000',
            'peticion' => 'nullable|string|max:1000',
            'presentada_at' => 'nullable|string|max:40',
            'respuesta_jurado' => 'nullable|in:' . implode(',', NovedadService::RESPUESTAS),
            'detalle_respuesta' => 'nullable|string|max:1000',
            'recuento_realizado' => 'nullable|boolean',
            'uuid_cliente' => ['nullable', 'regex:' . self::UUID],
            'imagenes' => 'nullable|array',
            'calidad_fotos' => 'nullable|array',
        ]);

        $resultado = $this->novedades->crearReclamacion($this->user($request), $datos, (array) ($datos['imagenes'] ?? []), $datos['calidad_fotos'] ?? null);

        return $this->respuestaCreacion($resultado, 'Reclamación registrada');
    }

    /** Adjunta fotos a una incidencia del propio testigo. */
    public function adjuntarIncidencia(Request $request, string $id): Response
    {
        return $this->adjuntar($request, 'incidencia', (int) $id);
    }

    /** Adjunta fotos a una reclamacion del propio testigo. */
    public function adjuntarReclamacion(Request $request, string $id): Response
    {
        return $this->adjuntar($request, 'reclamacion', (int) $id);
    }

    /** @param 'incidencia'|'reclamacion' $entidad */
    private function adjuntar(Request $request, string $entidad, int $id): Response
    {
        $datos = $this->validate($request, ['imagenes' => 'required|array', 'calidad_fotos' => 'nullable|array']);
        $resultado = $this->novedades->adjuntarEvidencias($entidad, $id, $this->user($request), (array) $datos['imagenes'], $datos['calidad_fotos'] ?? null);

        return $resultado['adjuntadas'] > 0
            ? $this->created($resultado, 'Fotos adjuntadas')
            : $this->success($resultado, 'No había fotos nuevas que adjuntar');
    }

    /** Incidencias y reclamaciones del propio usuario, con su estado. */
    public function misNovedades(Request $request): Response
    {
        return $this->success($this->novedades->delUsuario($this->user($request)));
    }

    // -----------------------------------------------------------------
    // Incidencias (gestion)
    // -----------------------------------------------------------------

    public function indexIncidencias(Request $request): Response
    {
        [$porPagina, $pagina] = $this->paginationParams($request, 20);

        return $this->paginated($this->novedades->listarIncidencias($this->filtros($request), $pagina, $porPagina));
    }

    public function showIncidencia(Request $request, string $id): Response
    {
        $detalle = $this->novedades->detalleIncidencia((int) $id, self::urlFoto(...));

        return $detalle === null ? $this->notFound('Incidencia no encontrada') : $this->success($detalle);
    }

    public function updateIncidencia(Request $request, string $id): Response
    {
        $datos = $this->validate($request, [
            'estado' => 'nullable|in:' . implode(',', NovedadService::ESTADOS_INCIDENCIA),
            'gravedad' => 'nullable|in:' . implode(',', NovedadService::GRAVEDADES),
            'asignada_a' => 'nullable|integer',
            'nota' => 'nullable|string|max:2000',
        ]);

        // La clave presente (aunque sea null) significa "cambiar"; asi se puede quitar la asignacion.
        $datos = $this->conClavesPresentes($request, $datos, ['asignada_a', 'nota']);
        $incidencia = $this->novedades->actualizarIncidencia((int) $id, $datos, $this->user($request));

        return $incidencia === null ? $this->notFound('Incidencia no encontrada') : $this->success($incidencia, 'Incidencia actualizada');
    }

    public function exportIncidencias(Request $request): Response
    {
        return Descarga::respuesta($this->documentos->incidenciasExcel($this->filtros($request)), 'incidencias.xlsx', Descarga::MIME_XLSX);
    }

    // -----------------------------------------------------------------
    // Reclamaciones (gestion)
    // -----------------------------------------------------------------

    public function indexReclamaciones(Request $request): Response
    {
        [$porPagina, $pagina] = $this->paginationParams($request, 20);

        return $this->paginated($this->novedades->listarReclamaciones($this->filtros($request), $pagina, $porPagina));
    }

    public function showReclamacion(Request $request, string $id): Response
    {
        $detalle = $this->novedades->detalleReclamacion((int) $id, self::urlFoto(...));

        return $detalle === null ? $this->notFound('Reclamación no encontrada') : $this->success($detalle);
    }

    public function updateReclamacion(Request $request, string $id): Response
    {
        $datos = $this->validate($request, [
            'estado' => 'nullable|in:' . implode(',', NovedadService::ESTADOS_RECLAMACION),
            'abogado_id' => 'nullable|integer',
            'nota_juridica' => 'nullable|string|max:4000',
            'respuesta_jurado' => 'nullable|in:' . implode(',', NovedadService::RESPUESTAS),
            'detalle_respuesta' => 'nullable|string|max:1000',
            'recuento_realizado' => 'nullable|boolean',
        ]);

        $datos = $this->conClavesPresentes($request, $datos, ['abogado_id', 'nota_juridica', 'detalle_respuesta', 'recuento_realizado']);
        $reclamacion = $this->novedades->actualizarReclamacion((int) $id, $datos, $this->user($request));

        return $reclamacion === null ? $this->notFound('Reclamación no encontrada') : $this->success($reclamacion, 'Reclamación actualizada');
    }

    public function exportReclamaciones(Request $request): Response
    {
        return Descarga::respuesta($this->documentos->reclamacionesExcel($this->filtros($request)), 'reclamaciones.xlsx', Descarga::MIME_XLSX);
    }

    public function pdfReclamacion(Request $request, string $id): Response
    {
        $pdf = $this->documentos->reclamacionPdf((int) $id);

        return $pdf === null
            ? $this->notFound('Reclamación no encontrada')
            : Descarga::respuesta($pdf, 'reclamacion-' . (int) $id . '.pdf', Descarga::MIME_PDF);
    }

    // -----------------------------------------------------------------
    // Fotos
    // -----------------------------------------------------------------

    /** Foto de una novedad. La guarda (dueño o permiso .view) se resuelve en el servicio. */
    public function evidencia(Request $request, string $id): Response
    {
        return $this->imagenes->responder((int) $id, $request->user(), $this->novedades);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    public static function urlFoto(int $evidenciaId): string
    {
        return '/api/internal/novedades/evidencias/' . $evidenciaId;
    }

    /**
     * @param array{registro: array<string, mixed>, creada: bool, imagenes_rechazadas: int} $resultado
     */
    private function respuestaCreacion(array $resultado, string $mensaje): Response
    {
        $datos = [
            'id' => (int) $resultado['registro']['id'],
            'estado' => $resultado['registro']['estado'],
            'duplicada' => !$resultado['creada'],
            'imagenes_rechazadas' => $resultado['imagenes_rechazadas'],
            'registro' => $resultado['registro'],
        ];

        return $resultado['creada']
            ? $this->created($datos, $mensaje)
            : $this->success($datos, 'Ya estaba registrada');
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        return $request->only(['estado', 'gravedad', 'tipo', 'causal', 'respuesta_jurado', 'municipio_id', 'puesto_id', 'mesa_id', 'abogado_id']);
    }

    /**
     * El validador solo devuelve los campos con valor; para los que admiten
     * null (quitar asignacion, vaciar una nota) se conserva la clave si vino.
     *
     * @param array<string, mixed> $datos
     * @param list<string> $claves
     * @return array<string, mixed>
     */
    private function conClavesPresentes(Request $request, array $datos, array $claves): array
    {
        foreach ($claves as $clave) {
            if ($request->has($clave)) {
                $datos[$clave] = $request->input($clave);
            }
        }

        return $datos;
    }
}
