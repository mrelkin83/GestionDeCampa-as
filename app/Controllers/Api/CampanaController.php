<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\Campana;
use App\Models\Role;
use App\Services\Admin\CampanaAdminService;

/**
 * Campanas electorales.
 *
 * El listado depende de quien pregunta: un super_admin ve todas las
 * campanas, cualquier otro usuario solo las que tiene asignadas. Crear
 * una campana queda restringido a super_admin desde las rutas, porque
 * quien la crea queda automaticamente como su administrador.
 */
final class CampanaController extends Controller
{
    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'nombre',
        'fecha_eleccion',
        'estado',
        'tipo_eleccion',
        'candidato_nombre',
        'created_at',
    ];

    /** Campos de configuracion que solo ve quien puede editar la campana. */
    private const RESERVADOS = ['users', 'tope_gastos', 'tope_donaciones_individuales', 'candidato_documento'];

    /** Relaciones que acompanan a una campana en todas las respuestas. */
    private const RELACIONES = ['cargoElectoral', 'departamento', 'municipio'];

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'campana.view');
        $usuario = $this->user($request);

        if ($this->esSuperAdmin($usuario)) {
            $query = Campana::with(...self::RELACIONES);
        } else {
            // Solo sus campanas. Igual que antes de la migracion, el
            // listado no filtra por is_active de la pivote: una asignacion
            // desactivada sigue apareciendo aqui aunque show() la rechace.
            $query = $usuario->campanas()->with(...self::RELACIONES);
        }

        if ($request->filled('estado')) {
            $query->where('campanas.estado', '=', $request->string('estado'));
        }

        if ($request->filled('tipo_eleccion')) {
            $query->where('campanas.tipo_eleccion', '=', $request->string('tipo_eleccion'));
        }

        $sortBy = $request->string('sort_by', 'fecha_eleccion');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'fecha_eleccion';
        $sortOrder = strtolower($request->string('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        /** @var list<Campana> $campanas */
        $campanas = $query->orderBy('campanas.' . $sortBy, $sortOrder)->get();

        return Response::json([
            'success' => true,
            'data' => array_map(fn (Campana $c): array => $this->presentar($c, $usuario), $campanas),
            'total' => count($campanas),
        ]);
    }

    /**
     * Serializa la campana para el usuario. Quien no puede editarla (campana.edit)
     * no recibe la configuracion sensible: topes de gasto y donacion, documento
     * del candidato ni la lista de usuarios asignados.
     *
     * @return array<string, mixed>
     */
    private function presentar(Campana $campana, Model $usuario): array
    {
        $datos = $campana->toArray();

        if ($this->esSuperAdmin($usuario) || (method_exists($usuario, 'hasPermission') && $usuario->hasPermission('campana.edit'))) {
            return $datos;
        }

        foreach (self::RESERVADOS as $campo) {
            unset($datos[$campo]);
        }

        return $datos;
    }

    public function store(Request $request): Response
    {
        $datos = $this->validate($request, [
            'nombre' => 'required|string|max:200',
            'cargo_electoral_id' => 'required|integer|exists:cargos_electorales,id',
            'fecha_eleccion' => 'required|date',
            'tipo_eleccion' => 'required|in:primera_vuelta,segunda_vuelta,consulta',
            'departamento_id' => 'nullable|integer|exists:departamentos,id',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'candidato_nombre' => 'required|string|max:200',
            'candidato_documento' => 'nullable|string|max:20',
            'partido_politico' => 'nullable|string|max:150',
            'slogan' => 'nullable|string',
            'tope_gastos' => 'nullable|numeric|min:0',
        ]);

        if ($datos['tipo_eleccion'] === 'segunda_vuelta' && !CampanaAdminService::admiteSegundaVuelta(
            (int) $datos['cargo_electoral_id'],
            isset($datos['municipio_id']) ? (int) $datos['municipio_id'] : null
        )) {
            throw new ValidationException(['tipo_eleccion' => [CampanaAdminService::MENSAJE_SEGUNDA_VUELTA]]);
        }

        // Sin el rol de administrador de campana no hay a quien asignarle
        // la campana recien creada. Se comprueba antes de escribir nada:
        // una campana sin usuarios asignados seria invisible para siempre.
        $rolAdmin = Role::where('name', '=', 'admin_campana')->first();

        if ($rolAdmin === null) {
            return $this->error(
                'No se encontro el rol "admin_campana". Contacte al administrador del sistema.',
                500
            );
        }

        $usuario = $this->user($request);

        // La creacion y la asignacion van juntas o no van: si fallara la
        // segunda, la campana quedaria creada y sin dueno.
        $campana = Database::connection()->transaction(
            static function () use ($datos, $usuario, $rolAdmin): Campana {
                $campana = Campana::create([
                    'nombre' => $datos['nombre'],
                    'slug' => Campana::slugUnico($datos['nombre']),
                    'cargo_electoral_id' => $datos['cargo_electoral_id'],
                    'fecha_eleccion' => $datos['fecha_eleccion'],
                    'tipo_eleccion' => $datos['tipo_eleccion'],
                    'departamento_id' => $datos['departamento_id'] ?? null,
                    'municipio_id' => $datos['municipio_id'] ?? null,
                    'candidato_nombre' => $datos['candidato_nombre'],
                    'candidato_documento' => $datos['candidato_documento'] ?? null,
                    'partido_politico' => $datos['partido_politico'] ?? null,
                    'slogan' => $datos['slogan'] ?? null,
                    'tope_gastos' => $datos['tope_gastos'] ?? null,
                    'estado' => 'planificacion',
                ]);

                $campana->users()->attach($usuario->getKey(), [
                    'role_id' => $rolAdmin->getKey(),
                    'is_active' => true,
                    'fecha_asignacion' => Dates::nowString(),
                ]);

                return $campana;
            }
        );

        $campana->load(...self::RELACIONES);

        return $this->created($campana->toArray(), 'Campana creada exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        $this->autorizar($request, 'campana.view');

        $campana = Campana::with('cargoElectoral', 'departamento', 'municipio', 'users')->find((int) $id);

        if ($campana === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAcceder($request, (int) $campana->getKey())) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        return $this->success($this->presentar($campana, $this->user($request)));
    }

    public function update(Request $request, string $id): Response
    {
        $this->autorizar($request, 'campana.edit');

        $campana = Campana::find((int) $id);

        if ($campana === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAcceder($request, (int) $campana->getKey())) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        // El original validaba cuatro campos pero escribia ocho. Aqui se
        // validan los ocho y se escriben solo los validados: asi se
        // conservan los cuatro que el formulario podia editar sin dejar
        // ninguno sin comprobar.
        $datos = $this->validate($request, [
            'nombre' => 'sometimes|string|max:200',
            'estado' => 'sometimes|in:planificacion,activa,finalizada,suspendida',
            'slogan' => 'nullable|string',
            'tope_gastos' => 'nullable|numeric|min:0',
            'logo_url' => 'nullable|string|max:255',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
            'configuracion' => 'nullable|array',
        ]);

        $campana->update($datos);
        $campana->load(...self::RELACIONES);

        return $this->success($campana->toArray(), 'Campana actualizada exitosamente');
    }

    public function estadisticas(Request $request, string $id): Response
    {
        $this->autorizar($request, 'campana.view');

        $campana = Campana::find((int) $id);

        if ($campana === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAcceder($request, (int) $campana->getKey())) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $topeGastos = (float) $campana->getAttribute('tope_gastos');
        $totalGastos = (float) $campana->getAttribute('total_gastos');

        return $this->success([
            'nombre' => $campana->getAttribute('nombre'),
            'estado' => $campana->getAttribute('estado'),
            'fecha_eleccion' => Dates::iso($campana->getAttribute('fecha_eleccion')),
            'candidato' => $campana->getAttribute('candidato_nombre'),
            'alcance_territorial' => [
                'departamento' => $campana->departamento?->getAttribute('nombre'),
                'municipio' => $campana->municipio?->getAttribute('nombre'),
            ],
            'equipo' => [
                'total_usuarios' => $campana->users()->count(),
            ],
            'financiero' => [
                'tope_gastos' => $campana->getAttribute('tope_gastos'),
                'total_donaciones' => $campana->getAttribute('total_donaciones'),
                'total_gastos' => $campana->getAttribute('total_gastos'),
                'porcentaje_tope_usado' => $topeGastos > 0
                    ? round(($totalGastos / $topeGastos) * 100, 2)
                    : 0,
            ],
        ]);
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    private function esSuperAdmin(Model $usuario): bool
    {
        return method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin');
    }

    private function puedeAcceder(Request $request, int $campanaId): bool
    {
        $usuario = $this->user($request);

        if ($this->esSuperAdmin($usuario)) {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);
    }
}
