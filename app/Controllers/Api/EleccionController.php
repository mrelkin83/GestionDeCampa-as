<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\Candidato;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Services\CandidatosImportService;
use App\Services\EleccionService;

/**
 * Configuracion de elecciones, cargos y candidatos por API.
 *
 * Todas las rutas exigen el permiso electoral.configurar. Las reglas viven
 * en EleccionService y CandidatosImportService, que comparte con la web.
 * Los catalogos de solo lectura del preconteo (/preconteo/*) no cambian.
 */
final class EleccionController extends Controller
{
    public function __construct(
        private readonly EleccionService $elecciones = new EleccionService(),
        private readonly CandidatosImportService $importador = new CandidatosImportService()
    ) {
    }

    // --- Elecciones ---

    public function index(): Response
    {
        return $this->success($this->elecciones->listarElecciones());
    }

    public function store(Request $request): Response
    {
        $eleccion = $this->elecciones->crearEleccion($request->all());

        return $this->created($this->elecciones->datosEleccion($eleccion), 'Eleccion creada.');
    }

    public function show(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        return $this->success($this->elecciones->datosEleccion($eleccion) + ['cargos_detalle' => $this->elecciones->listarCargos($eleccion)]);
    }

    public function update(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        $this->elecciones->actualizarEleccion($eleccion, $request->all());

        return $this->success($this->elecciones->datosEleccion($eleccion), 'Eleccion actualizada.');
    }

    public function destroy(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        $this->elecciones->borrarEleccion($eleccion);

        return $this->success(null, 'Eleccion eliminada.');
    }

    /** Marca la eleccion como la activa; desactiva las demas. */
    public function activar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        $this->elecciones->activarEleccion($eleccion);

        return $this->success($this->elecciones->datosEleccion($eleccion), 'Eleccion activada: es la unica activa.');
    }

    public function desactivar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        $this->elecciones->desactivarEleccion($eleccion);

        return $this->success($this->elecciones->datosEleccion($eleccion), 'Eleccion desactivada.');
    }

    // --- Cargos ---

    public function cargos(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        return $this->success($this->elecciones->listarCargos($eleccion));
    }

    public function storeCargo(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        $cargo = $this->elecciones->crearCargo($eleccion, $request->all());

        return $this->created($this->elecciones->datosCargo($cargo), 'Cargo creado.');
    }

    public function showCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        return $this->success($this->elecciones->datosCargo($cargo));
    }

    public function updateCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        $this->elecciones->actualizarCargo($cargo, $request->all());

        return $this->success($this->elecciones->datosCargo($cargo), 'Cargo actualizado.');
    }

    public function destroyCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        $this->elecciones->borrarCargo($cargo);

        return $this->success(null, 'Cargo eliminado.');
    }

    // --- Candidatos ---

    public function candidatos(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        return $this->success($this->elecciones->listarCandidatos($cargo, $request->boolean('solo_activos')));
    }

    public function storeCandidato(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        $candidato = $this->elecciones->crearCandidato($cargo, $request->all());

        return $this->created($this->elecciones->datosCandidato($candidato), 'Candidato creado.');
    }

    public function updateCandidato(Request $request, string $id): Response
    {
        $candidato = Candidato::find((int) $id);

        if ($candidato === null) {
            return $this->notFound('Candidato no encontrado.');
        }

        $this->elecciones->actualizarCandidato($candidato, $request->all());

        return $this->success($this->elecciones->datosCandidato($candidato), 'Candidato actualizado.');
    }

    public function destroyCandidato(Request $request, string $id): Response
    {
        $candidato = Candidato::find((int) $id);

        if ($candidato === null) {
            return $this->notFound('Candidato no encontrado.');
        }

        $this->elecciones->borrarCandidato($candidato);

        return $this->success(null, 'Candidato eliminado.');
    }

    // --- Importacion masiva ---

    /** Multipart: archivo y modo (simulacion por omision). */
    public function importar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->notFound('Eleccion no encontrada.');
        }

        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['El archivo es obligatorio (campo multipart "archivo", CSV, XLSX o XLS).']]);
        }

        $resultado = $this->importador->importar(
            $eleccion,
            (array) $request->file('archivo'),
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return $this->success($resultado, $resultado['escribio'] ? 'Importacion aplicada.' : 'Simulacion: no se escribio nada.');
    }

    public function plantilla(Request $request): Response
    {
        $listas = $request->boolean('listas');

        return Response::make($listas ? CandidatosImportService::plantillaListasCsv() : CandidatosImportService::plantillaCsv())
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . ($listas ? 'plantilla-listas.csv' : 'plantilla-candidatos.csv') . '"');
    }

    // --- Listas (corporaciones) ---

    public function listas(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        return $this->success($this->elecciones->listarListas($cargo));
    }

    public function storeLista(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->notFound('Cargo no encontrado.');
        }

        $lista = $this->elecciones->crearLista($cargo, $request->all());

        return $this->created(['id' => (int) $lista->getKey(), 'numero' => $lista->getAttribute('numero'), 'nombre' => $lista->getAttribute('nombre'), 'tipo' => $lista->getAttribute('tipo')], 'Lista creada.');
    }
}
