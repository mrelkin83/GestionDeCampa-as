<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Candidato;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Services\CandidatosImportService;
use App\Services\EleccionService;

/**
 * Pantallas para configurar elecciones, cargos y candidatos.
 *
 * Recorrido: listado de elecciones -> sus cargos -> los candidatos de un
 * cargo. La web usa sesion (no llama a /api), asi que estas rutas comparten
 * con la API el mismo servicio (EleccionService) y por tanto las mismas
 * reglas: numero unico por cargo, una sola eleccion activa, no borrar lo que
 * tiene actas o votos. Todas exigen electoral.configurar.
 *
 * Cada formulario manda un campo oculto `_form`: si la validacion falla, el
 * formulario que se envio recupera lo escrito y sus errores, y los demas de
 * la pagina no.
 */
final class EleccionWebController extends WebController
{
    public function __construct(
        private readonly EleccionService $elecciones = new EleccionService(),
        private readonly CandidatosImportService $importador = new CandidatosImportService()
    ) {
    }

    // --- Elecciones ---

    public function index(Request $request): Response
    {
        return $this->vista($request, 'pages/electoral/elecciones/index', [
            'titulo' => 'Elecciones',
            'elecciones' => $this->elecciones->listarElecciones(),
            'tipos' => EleccionService::TIPOS_ELECCION,
        ]);
    }

    public function guardar(Request $request): Response
    {
        return $this->intentar($request, '/electoral/elecciones', 'Eleccion creada.', function () use ($request): void {
            $this->elecciones->crearEleccion($request->all());
        });
    }

    public function ver(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        return $this->vista($request, 'pages/electoral/elecciones/ver', [
            'titulo' => (string) $eleccion->getAttribute('nombre'),
            'eleccion' => $this->elecciones->datosEleccion($eleccion),
            'cargos' => $this->elecciones->listarCargos($eleccion),
            'tipos' => EleccionService::TIPOS_ELECCION,
            'niveles' => EleccionService::NIVELES,
            'maxMb' => CandidatosImportService::MAX_MB,
        ]);
    }

    public function actualizar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        return $this->intentar($request, '/electoral/elecciones/' . (int) $id, 'Eleccion actualizada.', function () use ($request, $eleccion): void {
            // El formulario de edicion no toca la bandera de activa: eso son los botones.
            $this->elecciones->actualizarEleccion($eleccion, $request->only(['nombre', 'tipo', 'fecha']));
        });
    }

    public function activar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        $this->elecciones->activarEleccion($eleccion);

        return $this->conExito($this->volver($request, '/electoral/elecciones/' . (int) $id), 'Eleccion activada: es la unica activa.');
    }

    public function desactivar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        $this->elecciones->desactivarEleccion($eleccion);

        return $this->conExito($this->volver($request, '/electoral/elecciones/' . (int) $id), 'Eleccion desactivada.');
    }

    public function borrar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        return $this->intentar($request, '/electoral/elecciones/' . (int) $id, 'Eleccion eliminada.', function () use ($eleccion): void {
            $this->elecciones->borrarEleccion($eleccion);
        }, '/electoral/elecciones');
    }

    // --- Cargos ---

    public function guardarCargo(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return $this->conError('/electoral/elecciones', 'Esa eleccion no existe.');
        }

        return $this->intentar($request, '/electoral/elecciones/' . (int) $id, 'Cargo creado.', function () use ($request, $eleccion): void {
            $this->elecciones->crearCargo($eleccion, $request->all());
        });
    }

    public function verCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->conError('/electoral/elecciones', 'Ese cargo no existe.');
        }

        $eleccion = Election::find((int) $cargo->getAttribute('election_id'));
        $candidatos = $this->elecciones->listarCandidatos($cargo);
        $editando = null;

        foreach ($candidatos as $candidato) {
            if ($candidato['id'] === $request->integer('editar')) {
                $editando = $candidato;
            }
        }

        return $this->vista($request, 'pages/electoral/elecciones/cargo', [
            'titulo' => (string) $cargo->getAttribute('nombre'),
            'eleccion' => $eleccion === null ? null : $this->elecciones->datosEleccion($eleccion),
            'cargo' => $this->elecciones->datosCargo($cargo),
            'candidatos' => $candidatos,
            'editando' => $editando,
            'niveles' => EleccionService::NIVELES,
            'listas' => $this->elecciones->listarListas($cargo),
            'zonas' => $this->zonasDelCargo($cargo),
        ]);
    }

    public function actualizarCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->conError('/electoral/elecciones', 'Ese cargo no existe.');
        }

        return $this->intentar($request, '/electoral/cargos/' . (int) $id, 'Cargo actualizado.', function () use ($request, $cargo): void {
            $this->elecciones->actualizarCargo($cargo, $request->only(['tipo', 'nombre', 'nivel', 'curules', 'tipo_eleccion', 'zona_electoral_id']));
        });
    }

    public function borrarCargo(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->conError('/electoral/elecciones', 'Ese cargo no existe.');
        }

        $volver = '/electoral/elecciones/' . (int) $cargo->getAttribute('election_id');

        return $this->intentar($request, '/electoral/cargos/' . (int) $id, 'Cargo eliminado.', function () use ($cargo): void {
            $this->elecciones->borrarCargo($cargo);
        }, $volver);
    }

    // --- Candidatos ---

    public function guardarCandidato(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->conError('/electoral/elecciones', 'Ese cargo no existe.');
        }

        return $this->intentar($request, '/electoral/cargos/' . (int) $id, 'Candidato creado.', function () use ($request, $cargo): void {
            $this->elecciones->crearCandidato($cargo, $request->only(['nombre', 'numero_tarjeton', 'partido_politico', 'foto_url', 'lista_id', 'orden_inscripcion']));
        });
    }

    public function actualizarCandidato(Request $request, string $id): Response
    {
        $candidato = Candidato::find((int) $id);

        if ($candidato === null) {
            return $this->conError('/electoral/elecciones', 'Ese candidato no existe.');
        }

        $cargoUrl = '/electoral/cargos/' . (int) $candidato->getAttribute('election_position_id');

        // Si falla se vuelve al formulario de edicion de ese candidato.
        return $this->intentar($request, $cargoUrl . '?editar=' . (int) $id, 'Candidato actualizado.', function () use ($request, $candidato): void {
            $this->elecciones->actualizarCandidato($candidato, $request->only(['nombre', 'numero_tarjeton', 'partido_politico', 'foto_url', 'lista_id', 'orden_inscripcion']));
        }, $cargoUrl);
    }

    /** Activa o desactiva un candidato (campo `activo` = 1 o 0). */
    public function cambiarEstadoCandidato(Request $request, string $id): Response
    {
        $candidato = Candidato::find((int) $id);

        if ($candidato === null) {
            return $this->conError('/electoral/elecciones', 'Ese candidato no existe.');
        }

        $activo = $request->boolean('activo');
        $this->elecciones->cambiarEstadoCandidato($candidato, $activo);

        return $this->conExito(
            '/electoral/cargos/' . (int) $candidato->getAttribute('election_position_id'),
            $activo ? 'Candidato activado.' : 'Candidato desactivado.'
        );
    }

    public function borrarCandidato(Request $request, string $id): Response
    {
        $candidato = Candidato::find((int) $id);

        if ($candidato === null) {
            return $this->conError('/electoral/elecciones', 'Ese candidato no existe.');
        }

        $cargoUrl = '/electoral/cargos/' . (int) $candidato->getAttribute('election_position_id');

        return $this->intentar($request, $cargoUrl, 'Candidato eliminado.', function () use ($candidato): void {
            $this->elecciones->borrarCandidato($candidato);
        });
    }

    // --- Importacion y plantilla ---

    /** Sube el archivo; responde JSON con el resumen (simulacion o real). */
    public function importar(Request $request, string $id): Response
    {
        $eleccion = Election::find((int) $id);

        if ($eleccion === null) {
            return Response::error('Eleccion no encontrada.', 404);
        }

        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['Elija el archivo a importar (CSV, XLSX o XLS).']]);
        }

        $resultado = $this->importador->importar(
            $eleccion,
            (array) $request->file('archivo'),
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return Response::success($resultado);
    }

    public function plantilla(Request $request): Response
    {
        $listas = $request->boolean('listas');

        return Response::make($listas ? CandidatosImportService::plantillaListasCsv() : CandidatosImportService::plantillaCsv())
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . ($listas ? 'plantilla-listas.csv' : 'plantilla-candidatos.csv') . '"');
    }

    // --- Listas (corporaciones) ---

    public function guardarLista(Request $request, string $id): Response
    {
        $cargo = ElectionPosition::find((int) $id);

        if ($cargo === null) {
            return $this->conError('/electoral/elecciones', 'Ese cargo no existe.');
        }

        return $this->intentar($request, '/electoral/cargos/' . (int) $id, 'Lista creada.', function () use ($request, $cargo): void {
            $this->elecciones->crearLista($cargo, $request->only(['numero', 'nombre', 'tipo', 'es_coalicion']));
        });
    }

    /**
     * Comunas y corregimientos del municipio del cargo (para elegir la circunscripcion de la JAL).
     *
     * @return list<array{valor: string, texto: string}>
     */
    private function zonasDelCargo(ElectionPosition $cargo): array
    {
        $municipio = $cargo->getAttribute('municipio_id');

        if ($municipio === null) {
            return [];
        }

        return array_map(static fn (array $z): array => [
            'valor' => (string) $z['id'],
            'texto' => ucfirst((string) $z['tipo']) . ' ' . $z['nombre'],
        ], \App\Core\Database::connection()->select(
            'SELECT `id`, `tipo`, `nombre` FROM `zonas_electorales` WHERE `municipio_id` = ? ORDER BY `tipo`, `numero`, `nombre`',
            [(int) $municipio]
        ));
    }

    // --- Utilidades ---

    /**
     * Ejecuta la accion y redirige. Una validacion fallida deja lo escrito y
     * los errores en la sesion y vuelve al formulario; un conflicto (409)
     * muestra su mensaje.
     *
     * @param callable(): void $accion
     * @param string|null $destinoExito a donde ir si sale bien (por omision, `$volver`)
     */
    private function intentar(Request $request, string $volver, string $exito, callable $accion, ?string $destinoExito = null): Response
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            Session::recordarFormulario($request->except(['_token', 'password']), $e->errors());
            $primero = array_values($e->errors())[0][0] ?? 'Revise los datos del formulario.';

            return $this->conError($volver, $primero);
        } catch (HttpException $e) {
            if ($e->statusCode() >= 500) {
                throw $e;
            }

            return $this->conError($volver, $e->getMessage());
        }

        return $this->conExito($destinoExito ?? $volver, $exito);
    }

    /** Destino al que volver tras una accion de un boton: el campo `volver` si es una ruta interna. */
    private function volver(Request $request, string $porOmision): string
    {
        $volver = $request->string('volver');

        return str_starts_with($volver, '/electoral/') && !str_contains($volver, '//') ? $volver : $porOmision;
    }
}
