<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Campana;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UsuarioAdminService;
use RuntimeException;

/**
 * Pantallas de /ajustes/usuarios y de solo lectura "Roles y permisos" (permiso usuarios.manage).
 *
 * Las reglas (sin escalamiento de privilegios, ultimo super_admin, correo unico, campanas ajenas) viven en
 * UsuarioAdminService, compartido con la API. Aqui solo se lee el formulario, se consulta al servicio y se
 * responde. La contrasena temporal se muestra UNA vez, en la misma respuesta del POST (no se guarda en la
 * sesion, ni en la auditoria, ni en los logs).
 */
final class UsuarioWebController extends WebController
{
    private UsuarioAdminService $servicio;

    public function __construct()
    {
        $this->servicio = new UsuarioAdminService();
    }

    // -----------------------------------------------------------------
    // Listado
    // -----------------------------------------------------------------

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $query = User::with('role')->orderBy('users.first_name')->orderBy('users.last_name');

        $this->limitarAlAlcance($query, $actor);

        $q = trim($request->string('q'));

        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $query->where(static function ($sub) use ($like): void {
                $sub->where('users.first_name', 'like', $like)
                    ->orWhere('users.last_name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('users.document_number', 'like', $like);
            });
        }

        if ($request->integer('rol_id') > 0) {
            $query->where('users.role_id', '=', $request->integer('rol_id'));
        }

        $estado = $request->string('estado');

        if (in_array($estado, ['activo', 'inactivo'], true)) {
            $query->where('users.is_active', '=', $estado === 'activo');
        }

        $resultado = $query->paginate(20, max(1, $request->integer('page', 1)));

        $campanasPorUsuario = $this->campanasDe(array_map(static fn (Model $u): int => (int) $u->getKey(), $resultado['data']));

        return $this->vista($request, 'pages/ajustes/usuarios/index', [
            'titulo' => 'Usuarios',
            'resultado' => $resultado,
            'campanasPorUsuario' => $campanasPorUsuario,
            'roles' => $this->todosLosRolesVisibles($actor),
            'filtros' => ['q' => $q, 'rol_id' => $request->integer('rol_id') ?: '', 'estado' => $estado],
            'yo' => (int) $actor->getKey(),
        ]);
    }

    // -----------------------------------------------------------------
    // Alta
    // -----------------------------------------------------------------

    public function crear(Request $request): Response
    {
        $actor = $this->actor($request);

        return $this->vista($request, 'pages/ajustes/usuarios/form', [
            'titulo' => 'Nuevo usuario',
            'objetivo' => null,
            'rolesAsignables' => $this->servicio->rolesAsignables($actor),
            'campanasAsignables' => $this->campanasAsignables($actor),
            'asignadas' => [],
            'esYo' => false,
        ]);
    }

    public function guardar(Request $request): Response
    {
        $actor = $this->actor($request);
        $datos = $this->validar($request, UsuarioAdminService::reglasDatos());

        if ($datos === null) {
            return $this->redirigir('/ajustes/usuarios/nuevo');
        }

        $campanas = $this->campanasDelFormulario($request);
        $error = $this->servicio->validarAsignacion($actor, (int) $datos['role_id'], $campanas)
            ?? $this->errorDeDuplicado($datos, null);

        if ($error !== null) {
            Session::recordarFormulario($request->except(['_token']), []);

            return $this->conError('/ajustes/usuarios/nuevo', $error);
        }

        $temporal = UsuarioAdminService::generarClaveTemporal();
        $usuario = $this->servicio->crear($datos, $temporal, $campanas, true);

        UsuarioAdminService::auditar('usuario.creado', $usuario, [
            'rol_id' => (int) $datos['role_id'],
            'campanas' => $campanas,
            'clave_temporal' => true,
        ]);

        return $this->mostrarClaveTemporal($request, $usuario, $temporal, 'Usuario creado');
    }

    // -----------------------------------------------------------------
    // Edicion
    // -----------------------------------------------------------------

    public function editar(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $objetivo = $this->objetivo($id);

        if ($objetivo === null || !$this->servicio->puedeAdministrar($actor, $objetivo)) {
            return $this->prohibido($request);
        }

        $esYo = (int) $objetivo->getKey() === (int) $actor->getKey();

        return $this->vista($request, 'pages/ajustes/usuarios/form', [
            'titulo' => 'Editar usuario',
            'objetivo' => $objetivo,
            'rolesAsignables' => $this->servicio->rolesAsignables($actor),
            'campanasAsignables' => $this->campanasAsignables($actor),
            'asignadas' => $objetivo->campanaIds(),
            'esYo' => $esYo,
            'tokens' => $this->servicio->tokensActivos($objetivo),
        ]);
    }

    public function actualizar(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $objetivo = $this->objetivo($id);

        if ($objetivo === null || !$this->servicio->puedeAdministrar($actor, $objetivo)) {
            return $this->prohibido($request);
        }

        $destino = '/ajustes/usuarios/' . (int) $objetivo->getKey() . '/editar';
        $esYo = (int) $objetivo->getKey() === (int) $actor->getKey();

        // Nadie cambia su propio rol ni sus propias campanas (seria autoescalamiento): el formulario no los envia
        // y, si llegan, se ignoran.
        $entrada = $request->all();

        if ($esYo) {
            $entrada['role_id'] = (int) $objetivo->getAttribute('role_id');
        }

        $datos = \App\Core\Validator::make($entrada, UsuarioAdminService::reglasDatos((int) $objetivo->getKey()));

        if ($datos->fails()) {
            Session::recordarFormulario($request->except(['_token']), $datos->errors());

            return $this->redirigir($destino);
        }

        $datos = $datos->validated();
        $rolNuevo = (int) $datos['role_id'];
        $cambiaRol = $rolNuevo !== (int) $objetivo->getAttribute('role_id');
        $campanas = $esYo ? null : $this->campanasDelFormulario($request);
        $error = null;

        if (!$esYo) {
            $error = $this->servicio->validarAsignacion($actor, $rolNuevo, $campanas ?? []);
        }

        $error ??= $this->errorDeDuplicado($datos, (int) $objetivo->getKey());

        if ($error !== null) {
            Session::recordarFormulario($request->except(['_token']), []);

            return $this->conError($destino, $error);
        }

        try {
            $cambios = $this->servicio->actualizar($objetivo, $datos, $campanas, $actor);
        } catch (RuntimeException $e) {
            return $this->conError($destino, $e->getMessage());
        }

        UsuarioAdminService::auditar('usuario.editado', $objetivo, [
            'cambios' => $cambios,
            'campanas' => $campanas,
            'cambia_rol' => $cambiaRol,
        ]);

        return $this->conExito('/ajustes/usuarios', 'Usuario actualizado.');
    }

    // -----------------------------------------------------------------
    // Estado, clave y sesiones
    // -----------------------------------------------------------------

    public function estado(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $objetivo = $this->objetivo($id);

        if ($objetivo === null || !$this->servicio->puedeAdministrar($actor, $objetivo)) {
            return $this->prohibido($request);
        }

        $activar = $request->string('accion') === 'activar';

        try {
            $this->servicio->cambiarEstado($objetivo, $activar, $actor);
        } catch (RuntimeException $e) {
            return $this->conError('/ajustes/usuarios', $e->getMessage());
        }

        UsuarioAdminService::auditar($activar ? 'usuario.activado' : 'usuario.desactivado', $objetivo);

        return $this->conExito('/ajustes/usuarios', $activar ? 'Usuario activado.' : 'Usuario desactivado; sus sesiones se cerraron.');
    }

    public function restablecerClave(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $objetivo = $this->objetivo($id);

        if ($objetivo === null || !$this->servicio->puedeAdministrar($actor, $objetivo)) {
            return $this->prohibido($request);
        }

        if ((int) $objetivo->getKey() === (int) $actor->getKey()) {
            return $this->conError('/ajustes/usuarios', 'Tu propia contrasena se cambia desde Mi perfil.');
        }

        $temporal = $this->servicio->restablecerClave($objetivo);
        // Sin contrasenas en la auditoria: solo el hecho de que se restablecio.
        UsuarioAdminService::auditar('usuario.clave_restablecida', $objetivo, ['sesiones_cerradas' => true]);

        return $this->mostrarClaveTemporal($request, $objetivo, $temporal, 'Contrasena restablecida');
    }

    public function cerrarSesiones(Request $request, string $id): Response
    {
        $actor = $this->actor($request);
        $objetivo = $this->objetivo($id);

        if ($objetivo === null || !$this->servicio->puedeAdministrar($actor, $objetivo)) {
            return $this->prohibido($request);
        }

        $tokens = $this->servicio->cerrarSesiones($objetivo, true);
        UsuarioAdminService::auditar('usuario.sesiones_cerradas', $objetivo, ['tokens_revocados' => $tokens]);

        return $this->conExito('/ajustes/usuarios/' . (int) $objetivo->getKey() . '/editar', 'Sesiones cerradas: la persona deberá volver a entrar.');
    }

    // -----------------------------------------------------------------
    // Roles y permisos (solo lectura)
    // -----------------------------------------------------------------

    public function roles(Request $request): Response
    {
        $this->actor($request);

        /** @var list<Role> $roles */
        $roles = Role::query()->where('is_active', '=', true)->orderBy('id')->get();

        // Columnas: permisos del catalogo + cualquier permiso que algun rol tenga y no este en el catalogo.
        $catalogo = array_map('strval', Permission::query()->orderBy('name')->pluck('name'));
        $porRol = [];
        $extras = [];

        foreach ($roles as $rol) {
            $lista = $rol->permissionList();
            $porRol[(int) $rol->getKey()] = $lista;

            foreach ($lista as $p) {
                if ($p !== '*' && !in_array($p, $catalogo, true)) {
                    $extras[$p] = true;
                }
            }
        }

        $permisos = array_values(array_unique(array_merge($catalogo, array_keys($extras))));
        sort($permisos);

        return $this->vista($request, 'pages/ajustes/roles', [
            'titulo' => 'Roles y permisos',
            'roles' => $roles,
            'porRol' => $porRol,
            'permisos' => $permisos,
        ]);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    private function actor(Request $request): User
    {
        $usuario = $request->user();

        if (!$usuario instanceof User) {
            throw new RuntimeException('Sin usuario autenticado.');
        }

        return $usuario;
    }

    private function objetivo(string $id): ?User
    {
        if (!ctype_digit($id)) {
            return null;
        }

        /** @var User|null $usuario */
        $usuario = User::with('role')->find((int) $id);

        return $usuario;
    }

    /** 403 con la pagina normal: el usuario no existe o no esta dentro de lo que el actor puede administrar. */
    private function prohibido(Request $request): Response
    {
        $respuesta = $this->vista($request, 'pages/ajustes/usuarios/prohibido', ['titulo' => 'Sin acceso']);

        return Response::html($respuesta->content(), 403);
    }

    /** Muestra la contrasena temporal UNA sola vez, sin cache. */
    private function mostrarClaveTemporal(Request $request, User $usuario, string $temporal, string $titulo): Response
    {
        $respuesta = $this->vista($request, 'pages/ajustes/usuarios/clave-temporal', [
            'titulo' => $titulo,
            'usuarioClave' => $usuario,
            'temporal' => $temporal,
        ]);

        return $respuesta
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Un no super_admin solo ve usuarios de SUS campanas (todas sus campanas activas dentro de las del actor),
     * nunca super_admin ni testigos. super_admin ve todos menos testigos (que tienen su propia gestion).
     */
    private function limitarAlAlcance(\App\Core\QueryBuilder $query, User $actor): void
    {
        $query->whereRaw("users.role_id NOT IN (SELECT id FROM roles WHERE name = 'testigo')");

        if (UsuarioAdminService::esSuperAdmin($actor)) {
            return;
        }

        $suyas = $this->servicio->campanasDelActor($actor);

        if ($suyas === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $marcas = implode(',', array_fill(0, count($suyas), '?'));
        $query->whereRaw("users.role_id NOT IN (SELECT id FROM roles WHERE name = 'super_admin')");
        $query->whereRaw("users.id IN (SELECT user_id FROM campana_user WHERE is_active = 1 AND campana_id IN ({$marcas}))", $suyas);
        $query->whereRaw("users.id NOT IN (SELECT user_id FROM campana_user WHERE is_active = 1 AND campana_id NOT IN ({$marcas}))", $suyas);

        // Solo los roles que el actor podria asignar (un usuario con mas permisos que el no se le muestra).
        $asignables = array_map(static fn (Role $r): int => (int) $r->getKey(), $this->servicio->rolesAsignables($actor));
        $query->whereIn('users.role_id', $asignables === [] ? [0] : $asignables);
    }

    /** @return list<Role> roles para el filtro del listado */
    private function todosLosRolesVisibles(User $actor): array
    {
        return $this->servicio->rolesAsignables($actor);
    }

    /**
     * @param list<int> $usuarioIds
     * @return array<int, list<string>> nombres de campana por usuario (solo vinculos activos)
     */
    private function campanasDe(array $usuarioIds): array
    {
        if ($usuarioIds === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($usuarioIds), '?'));
        $filas = Database::connection()->select(
            "SELECT cu.`user_id`, c.`nombre` FROM `campana_user` cu JOIN `campanas` c ON c.`id` = cu.`campana_id`"
            . " WHERE cu.`is_active` = 1 AND c.`deleted_at` IS NULL AND cu.`user_id` IN ({$marcas}) ORDER BY c.`nombre`",
            $usuarioIds
        );

        $resultado = [];

        foreach ($filas as $fila) {
            $resultado[(int) $fila['user_id']][] = (string) $fila['nombre'];
        }

        return $resultado;
    }

    /** @return list<Campana> campanas que el actor puede asignar */
    private function campanasAsignables(User $actor): array
    {
        /** @var list<Campana> $todas */
        $todas = Campana::query()->orderBy('campanas.nombre')->get();

        if (UsuarioAdminService::esSuperAdmin($actor)) {
            return $todas;
        }

        $suyas = $this->servicio->campanasDelActor($actor);

        return array_values(array_filter($todas, static fn (Campana $c): bool => in_array((int) $c->getKey(), $suyas, true)));
    }

    /** @return list<int> */
    private function campanasDelFormulario(Request $request): array
    {
        $crudas = $request->input('campanas');

        if (!is_array($crudas)) {
            return [];
        }

        $ids = [];

        foreach ($crudas as $valor) {
            if (is_scalar($valor) && ctype_digit((string) $valor) && (int) $valor > 0) {
                $ids[] = (int) $valor;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * La base tiene correo y documento unicos tambien frente a usuarios dados de baja: se avisa antes del error.
     *
     * @param array<string, mixed> $datos
     */
    private function errorDeDuplicado(array $datos, ?int $ignorarId): ?string
    {
        if ($this->servicio->datoRepetido('email', (string) $datos['email'], $ignorarId)) {
            return 'Ese correo ya esta registrado.';
        }

        if ($this->servicio->datoRepetido('document_number', (string) $datos['document_number'], $ignorarId)) {
            return 'Ese numero de documento ya esta registrado.';
        }

        return null;
    }
}
