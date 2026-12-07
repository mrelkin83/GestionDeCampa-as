<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\DivipolImportacion;
use App\Services\DivipolImportService;

/**
 * Pantalla para importar la division politica electoral (DIVIPOL).
 *
 * La interfaz web se autentica con la sesion y la API con token portador,
 * asi que la pagina no puede llamar a /api desde el navegador: usa rutas
 * propias que responden JSON a su JavaScript y que comparten con la API el
 * mismo servicio (DivipolImportService), de modo que las reglas y los
 * permisos son unos solos. Todas las rutas exigen electoral.importar.
 */
final class ImportacionDivipolWebController extends WebController
{
    public function __construct(private readonly DivipolImportService $importador = new DivipolImportService())
    {
    }

    public function pantalla(Request $request): Response
    {
        /** @var list<DivipolImportacion> $recientes */
        $recientes = DivipolImportacion::query()->orderBy('id', 'desc')->limit(15)->get();

        return $this->vista($request, 'pages/electoral/importar', [
            'titulo' => 'Importar DIVIPOL',
            'perfiles' => $this->importador->perfiles(),
            'recientes' => $recientes,
        ]);
    }

    /** Sube el archivo; responde JSON con la importacion y si se proceso en linea o quedo en cola. */
    public function subir(Request $request): Response
    {
        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['Elija el archivo a importar (CSV, XLSX o XLS, maximo 50 MB).']]);
        }

        $importacion = $this->importador->registrar(
            $request->user(),
            (array) $request->file('archivo'),
            $request->filled('perfil') ? $request->string('perfil') : null,
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return $this->ejecutar($importacion);
    }

    public function confirmar(Request $request, string $id): Response
    {
        $simulacion = DivipolImportacion::find((int) $id);

        if ($simulacion === null) {
            return Response::error('Importacion no encontrada.', 404);
        }

        return $this->ejecutar($this->importador->confirmar($simulacion, $request->user()));
    }

    /** Estado y resumen de una importacion: es lo que consulta el JavaScript cada pocos segundos. */
    public function estado(Request $request, string $id): Response
    {
        $importacion = DivipolImportacion::find((int) $id);

        if ($importacion === null) {
            return Response::error('Importacion no encontrada.', 404);
        }

        return Response::success($importacion->paraRespuesta());
    }

    private function ejecutar(DivipolImportacion $importacion): Response
    {
        $procesamiento = $this->importador->ejecutar($importacion);
        $importacion->refresh();

        return Response::json([
            'success' => true,
            'procesamiento' => $procesamiento,
            'data' => $importacion->paraRespuesta(),
        ], 201);
    }
}
