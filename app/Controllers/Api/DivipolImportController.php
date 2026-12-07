<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\DivipolImportacion;
use App\Services\DivipolImportService;

/**
 * Importacion de la division politica electoral (DIVIPOL) por API.
 *
 * Todas las rutas exigen el permiso electoral.importar. La logica vive en
 * DivipolImportService, que comparte con la interfaz web.
 */
final class DivipolImportController extends Controller
{
    public function __construct(private readonly DivipolImportService $importador = new DivipolImportService())
    {
    }

    /**
     * Sube un archivo (multipart: archivo, perfil opcional, modo) y lo
     * procesa en linea si es pequeno o lo encola si no.
     */
    public function importar(Request $request): Response
    {
        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['El archivo es obligatorio (campo multipart "archivo", maximo 50 MB).']]);
        }

        $importacion = $this->importador->registrar(
            $this->user($request),
            (array) $request->file('archivo'),
            $request->filled('perfil') ? $request->string('perfil') : null,
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return $this->respuestaDeEjecucion($importacion);
    }

    /** Confirma una simulacion completada: crea la importacion real con el mismo archivo. */
    public function confirmar(Request $request, string $id): Response
    {
        $simulacion = DivipolImportacion::find((int) $id);

        if ($simulacion === null) {
            return $this->notFound('Importacion no encontrada.');
        }

        return $this->respuestaDeEjecucion($this->importador->confirmar($simulacion, $this->user($request)));
    }

    public function index(Request $request): Response
    {
        [$perPage, $page] = $this->paginationParams($request, 15);
        $resultado = DivipolImportacion::query()->orderBy('id', 'desc')->paginate($perPage, $page);

        $resultado['data'] = array_map(
            static fn (DivipolImportacion $i): array => $i->paraRespuesta(false),
            $resultado['data']
        );

        return $this->paginated($resultado);
    }

    public function show(Request $request, string $id): Response
    {
        $importacion = DivipolImportacion::find((int) $id);

        if ($importacion === null) {
            return $this->notFound('Importacion no encontrada.');
        }

        return $this->success($importacion->paraRespuesta());
    }

    private function respuestaDeEjecucion(DivipolImportacion $importacion): Response
    {
        $procesamiento = $this->importador->ejecutar($importacion);
        $importacion->refresh();

        return Response::json([
            'success' => true,
            'message' => $procesamiento === 'cola'
                ? 'Importacion encolada: consulte su estado.'
                : 'Importacion procesada.',
            'procesamiento' => $procesamiento,
            'data' => $importacion->paraRespuesta(),
        ], 201);
    }
}
