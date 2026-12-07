<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\TestigoAsignacion;
use App\Models\TestigoPerfil;
use App\Services\CoberturaService;
use App\Services\LlegadaService;
use App\Services\TestigoService;

/**
 * Testigos electorales: CRUD, asignacion a puesto o mesa, llegada del dia D
 * y panel de llegadas (Fase C1, C2 y C4).
 *
 * El {id} de las rutas es el del perfil del testigo (testigo_perfiles.id).
 * Ver y consultar exige testigos.view; crear, editar, dar de baja y asignar,
 * testigos.manage. Registrar la propia llegada solo exige estar autenticado
 * como quien reporta actas (diad.actas.create), que tiene el rol testigo.
 */
final class TestigoController extends Controller
{
    public function __construct(
        private readonly TestigoService $testigos = new TestigoService(),
        private readonly LlegadaService $llegadas = new LlegadaService(),
        private readonly CoberturaService $cobertura = new CoberturaService()
    ) {
    }

    // -----------------------------------------------------------------
    // CRUD
    // -----------------------------------------------------------------

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 25);

        $resultado = $this->testigos->listar($campanaId, [
            'search' => $request->string('search'),
            'estado' => $request->string('estado'),
            'municipio_id' => $request->integer('municipio_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'asignacion' => $request->string('asignacion'),
            'activo' => $request->has('activo') ? ($request->boolean('activo') ? '1' : '0') : '',
        ], $porPagina, $pagina);

        return $this->paginated($resultado);
    }

    /**
     * Crea el testigo (usuario + vinculo + perfil, en una transaccion). La
     * clave inicial es aleatoria y se devuelve esta unica vez.
     */
    public function store(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, [
            'cedula' => 'required|string|min:5|max:25',
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'municipio_residencia_id' => 'nullable|integer|exists:municipios,id',
            'estado' => 'nullable|in:' . implode(',', TestigoPerfil::ESTADOS),
            'observaciones' => 'nullable|string|max:2000',
        ]);

        $creado = $this->testigos->crear($campanaId, $datos);
        $ficha = $this->testigos->ficha($creado['perfil']);

        if ($creado['clave'] !== null) {
            $ficha['clave_inicial'] = $creado['clave'];
            $ficha['aviso_clave'] = 'Anote la clave: no se vuelve a mostrar. El testigo entra con su cedula y esta clave.';
        } else {
            $ficha['aviso_clave'] = 'El testigo ya tenia usuario por otra campana: conserva su clave (puede restablecerla).';
        }

        return $this->created($ficha, 'Testigo creado exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        return $this->success($this->testigos->ficha($this->cargar($request, $id)));
    }

    public function update(Request $request, string $id): Response
    {
        $perfil = $this->cargar($request, $id);
        $datos = $this->validate($request, [
            'nombres' => 'sometimes|required|string|max:100',
            'apellidos' => 'sometimes|required|string|max:100',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'municipio_residencia_id' => 'nullable|integer|exists:municipios,id',
            'estado' => 'sometimes|in:' . implode(',', TestigoPerfil::ESTADOS),
            'observaciones' => 'nullable|string|max:2000',
            'is_active' => 'sometimes|boolean',
        ]);

        if (array_key_exists('is_active', $datos)) {
            $datos['is_active'] = filter_var($datos['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        $perfil = $this->testigos->actualizar($perfil, $datos);

        return $this->success($this->testigos->ficha($perfil), 'Testigo actualizado');
    }

    /** Da de baja al testigo (vinculo y asignaciones inactivos). No borra su historia. */
    public function destroy(Request $request, string $id): Response
    {
        $perfil = $this->cargar($request, $id);
        $this->testigos->desactivar($perfil);

        return $this->success($this->testigos->ficha($perfil->refresh()), 'Testigo dado de baja');
    }

    /** Emite un codigo de acceso nuevo (se muestra una sola vez) y cierra las sesiones del testigo. */
    public function restablecerClave(Request $request, string $id): Response
    {
        $perfil = $this->cargar($request, $id);

        return $this->success([
            'testigo_id' => (int) $perfil->getKey(),
            'cedula' => $perfil->getAttribute('cedula'),
            'clave' => $this->testigos->restablecerClave($perfil),
            'aviso' => 'Anote el codigo: no se vuelve a mostrar. El anterior dejo de servir.',
        ], 'Codigo de acceso emitido');
    }

    // -----------------------------------------------------------------
    // Asignaciones
    // -----------------------------------------------------------------

    /** Asigna al testigo a un puesto (sin mesa: todas sus mesas) o a una mesa. */
    public function asignar(Request $request, string $id): Response
    {
        $perfil = $this->cargar($request, $id);
        $datos = $this->validate($request, [
            'puesto_votacion_id' => 'required|integer|exists:puestos_votacion,id',
            'mesa_id' => 'nullable|integer|exists:mesas,id',
            'tipo' => 'nullable|in:' . implode(',', TestigoAsignacion::TIPOS),
        ]);

        $asignacion = $this->testigos->asignar(
            $perfil,
            (int) $datos['puesto_votacion_id'],
            isset($datos['mesa_id']) ? (int) $datos['mesa_id'] : null,
            (string) ($datos['tipo'] ?? 'principal'),
            $this->user($request)
        );

        return $this->created([
            'asignacion_id' => (int) $asignacion->getKey(),
            'asignaciones' => $this->testigos->asignaciones($perfil),
        ], 'Asignacion creada');
    }

    public function desasignar(Request $request, string $id, string $asignacionId): Response
    {
        $perfil = $this->cargar($request, $id);

        if (!$this->testigos->desasignar($perfil, (int) $asignacionId)) {
            return $this->notFound('Asignacion no encontrada.');
        }

        return $this->success(['asignaciones' => $this->testigos->asignaciones($perfil)], 'Asignacion eliminada');
    }

    // -----------------------------------------------------------------
    // Llegada (dia D)
    // -----------------------------------------------------------------

    /**
     * El testigo marca que llego a su puesto. La ubicacion es opcional
     * (no todos los telefonos la dan); `registrada_at` es la hora real si la
     * peticion sale de la cola sin conexion de la PWA.
     */
    public function llegada(Request $request): Response
    {
        $datos = $this->validate($request, [
            'latitud' => 'nullable|numeric|min:-90|max:90',
            'longitud' => 'nullable|numeric|min:-180|max:180',
            'puesto_id' => 'nullable|integer',
            'registrada_at' => 'nullable|string|max:40',
        ]);

        $latitud = $this->numero($datos['latitud'] ?? null);
        $longitud = $this->numero($datos['longitud'] ?? null);

        if (($latitud === null) !== ($longitud === null)) {
            throw new ValidationException(['latitud' => ['Envie latitud y longitud juntas, o ninguna.']]);
        }

        $resultado = $this->llegadas->registrar(
            $this->user($request),
            $latitud,
            $longitud,
            isset($datos['puesto_id']) ? (int) $datos['puesto_id'] : null,
            $datos['registrada_at'] ?? null
        );

        return $this->success(
            $resultado,
            $resultado['fuera_de_rango'] ? 'Llegada registrada, fuera de rango.' : 'Llegada registrada.'
        );
    }

    /** Panel de llegadas por puesto (llegaron, faltan, fuera de rango). Con puesto_id agrega el detalle por testigo. */
    public function panelLlegadas(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $filtros = [
            'departamento_id' => $request->integer('departamento_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'tipo' => $request->string('tipo', 'principal'),
            'solo_pendientes' => $request->boolean('solo_pendientes'),
            'limite' => $request->integer('limite'),
        ];

        $datos = $this->cobertura->llegadas($campanaId, $filtros);

        if ($filtros['puesto_id'] > 0) {
            $datos['testigos'] = $this->cobertura->llegadasDelPuesto($campanaId, $filtros['puesto_id'], (string) $filtros['tipo']);
        }

        return $this->success($datos);
    }

    // -----------------------------------------------------------------

    private function cargar(Request $request, string $id): TestigoPerfil
    {
        $perfil = TestigoPerfil::find((int) $id);

        if ($perfil === null) {
            throw new HttpException('Testigo no encontrado.', 404);
        }

        $usuario = $this->user($request);

        if (!method_exists($usuario, 'hasAccessToCampana') || !$usuario->hasAccessToCampana((int) $perfil->getAttribute('campana_id'))) {
            throw new HttpException('No tienes acceso a esta campana.', 403);
        }

        return $perfil;
    }

    private function numero(mixed $valor): ?float
    {
        return $valor === null || $valor === '' ? null : (float) $valor;
    }
}
