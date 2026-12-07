<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\TestigoImportacion;
use App\Services\TestigoImportService;
use App\Support\Descarga;

/**
 * Importacion masiva de testigos (CSV o XLSX) por API. Todas las rutas
 * exigen testigos.manage; la logica vive en TestigoImportService, que
 * comparte con la interfaz web.
 */
final class TestigoImportController extends Controller
{
    public function __construct(private readonly TestigoImportService $importador = new TestigoImportService())
    {
    }

    /** Plantilla CSV con los encabezados y dos filas de ejemplo. */
    public function plantilla(Request $request): Response
    {
        return Descarga::respuesta($this->importador->plantillaCsv(), 'plantilla-testigos.csv', Descarga::MIME_CSV);
    }

    /**
     * Sube un archivo (multipart: archivo, modo) y lo procesa en linea si es
     * pequeno o lo encola. Modo simulacion por omision: no escribe nada.
     */
    public function importar(Request $request): Response
    {
        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['El archivo es obligatorio (campo multipart "archivo").']]);
        }

        $importacion = $this->importador->registrar(
            $this->user($request),
            $this->resolveCampanaId($request),
            (array) $request->file('archivo'),
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return $this->respuestaDeEjecucion($importacion);
    }

    /** Confirma una simulacion completada: crea la importacion real con el mismo archivo. */
    public function confirmar(Request $request, string $id): Response
    {
        $simulacion = $this->cargar($request, $id);

        return $this->respuestaDeEjecucion($this->importador->confirmar($simulacion, $this->user($request)));
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 15);
        $resultado = TestigoImportacion::query()
            ->where('campana_id', '=', $campanaId)
            ->orderBy('id', 'desc')
            ->paginate($porPagina, $pagina);

        $resultado['data'] = array_map(
            static fn (TestigoImportacion $i): array => $i->paraRespuesta(false),
            $resultado['data']
        );

        return $this->paginated($resultado);
    }

    public function show(Request $request, string $id): Response
    {
        return $this->success($this->cargar($request, $id)->paraRespuesta());
    }

    private function cargar(Request $request, string $id): TestigoImportacion
    {
        $importacion = TestigoImportacion::find((int) $id);

        if ($importacion === null) {
            throw new HttpException('Importacion no encontrada.', 404);
        }

        $usuario = $this->user($request);

        if (!method_exists($usuario, 'hasAccessToCampana') || !$usuario->hasAccessToCampana((int) $importacion->getAttribute('campana_id'))) {
            throw new HttpException('No tienes acceso a esta campana.', 403);
        }

        return $importacion;
    }

    private function respuestaDeEjecucion(TestigoImportacion $importacion): Response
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
