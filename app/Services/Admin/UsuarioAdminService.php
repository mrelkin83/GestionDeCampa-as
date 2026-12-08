<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Models\Campana;
use App\Models\Role;
use App\Models\User;
use App\Services\Auditoria;
use RuntimeException;

/**
 * Administracion de usuarios (alta, edicion, baja logica, claves y sesiones).
 *
 * Es la unica fuente de las reglas: la API (POST /api/auth/register) y las pantallas web de
 * /ajustes/usuarios la comparten. Las reglas de seguridad que NO se pueden saltar desde ninguna superficie:
 *
 *  - Sin escalamiento: quien no es super_admin solo asigna roles cuyos permisos TODOS tiene el mismo
 *    (Role::cubre), nunca super_admin, y solo campanas a las que el mismo tiene acceso.
 *  - Quien no es super_admin solo toca usuarios cuyas campanas activas son todas suyas (y al menos una).
 *  - Nadie se desactiva a si mismo ni cambia su propio rol o campanas.
 *  - La instalacion siempre conserva al menos un super_admin activo.
 *  - Correo y documento unicos (tambien frente a usuarios dados de baja).
 *  - Las contrasenas jamas se registran en la auditoria ni en logs.
 */
final class UsuarioAdminService
{
    public const TIPOS_DOCUMENTO = 'CC,CE,TI,PAS';

    /** Rol que no se administra desde esta pantalla: los testigos tienen su propia gestion (credenciales). */
    public const ROL_TESTIGO = 'testigo';

    // -----------------------------------------------------------------
    // Validacion (reutilizada por la API y la web)
    // -----------------------------------------------------------------

    /**
     * Reglas de los datos personales. Con $ignorarId (edicion) el correo y el documento pueden repetirse
     * solo consigo mismo.
     *
     * @return array<string, string>
     */
    public static function reglasDatos(?int $ignorarId = null): array
    {
        $ignorar = $ignorarId === null ? '' : ',' . $ignorarId;

        return [
            'email' => 'required|email|max:255|unique:users,email' . $ignorar,
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => 'nullable|string|max:20',
            'document_type' => 'required|in:' . self::TIPOS_DOCUMENTO,
            'document_number' => 'required|string|max:20|unique:users,document_number' . $ignorar,
            'role_id' => 'required|integer|exists:roles,id',
        ];
    }

    /**
     * True si el correo o el documento ya los usa otro usuario, INCLUIDOS los dados de baja (la base los
     * tiene unicos tambien frente a ellos; el validador `unique` ignora los borrados logicamente).
     */
    public function datoRepetido(string $campo, string $valor, ?int $ignorarId = null): bool
    {
        if (!in_array($campo, ['email', 'document_number'], true)) {
            throw new \InvalidArgumentException('Campo no permitido: ' . $campo);
        }

        $query = User::query()->withTrashed()->where('users.' . $campo, '=', $valor);

        if ($ignorarId !== null) {
            $query->where('users.id', '!=', $ignorarId);
        }

        return $query->exists();
    }

    // -----------------------------------------------------------------
    // Quien puede hacer que
    // -----------------------------------------------------------------

    public static function esSuperAdmin(?Model $usuario): bool
    {
        return $usuario instanceof User && $usuario->hasRole('super_admin');
    }

    /**
     * Roles que $actor puede asignar. super_admin: todos menos testigo (que se gestiona en Testigos);
     * los demas: solo los de permisos cubiertos por los suyos, nunca super_admin ni testigo.
     *
     * @return list<Role>
     */
    public function rolesAsignables(User $actor): array
    {
        /** @var list<Role> $roles */
        $roles = Role::query()->where('is_active', '=', true)->orderBy('id')->get();
        $propios = $actor->role instanceof Role ? $actor->role->permissionList() : [];
        $resultado = [];

        foreach ($roles as $rol) {
            $nombre = (string) $rol->getAttribute('name');

            if ($nombre === self::ROL_TESTIGO) {
                continue;
            }

            if (self::esSuperAdmin($actor) || ($nombre !== 'super_admin' && Role::cubre($propios, $rol->permissionList()))) {
                $resultado[] = $rol;
            }
        }

        return $resultado;
    }

    /** @return list<int> ids de las campanas a las que $actor tiene acceso activo (todas si es super_admin). */
    public function campanasDelActor(User $actor): array
    {
        if (self::esSuperAdmin($actor)) {
            return array_map('intval', Campana::query()->pluck('campanas.id'));
        }

        return $actor->campanaIds();
    }

    /** @return list<int> campanas activas del usuario objetivo. */
    public function campanasActivasDe(User $objetivo): array
    {
        return $objetivo->campanaIds();
    }

    /**
     * True si $actor puede administrar a $objetivo. super_admin: a todos. Los demas: no a un super_admin, no
     * a un testigo y solo a quien tiene campanas activas y TODAS dentro de las del actor.
     */
    public function puedeAdministrar(User $actor, User $objetivo): bool
    {
        if (self::esSuperAdmin($actor)) {
            return !$objetivo->hasRole(self::ROL_TESTIGO);
        }

        if ($objetivo->hasRole('super_admin') || $objetivo->hasRole(self::ROL_TESTIGO)) {
            return false;
        }

        // Solo usuarios cuyo rol tiene permisos que el actor tambien tiene (no se toca a quien tiene mas que uno).
        $asignables = array_map(static fn (Role $r): int => (int) $r->getKey(), $this->rolesAsignables($actor));

        if (!in_array((int) $objetivo->getAttribute('role_id'), $asignables, true)) {
            return false;
        }

        $suyas = $this->campanasDelActor($actor);
        $ajenas = $this->campanasActivasDe($objetivo);

        return $ajenas !== [] && array_diff($ajenas, $suyas) === [];
    }

    /** Cuenta los super_admin activos (la instalacion nunca puede quedarse sin ninguno). */
    public function superAdminsActivos(?int $excluirId = null): int
    {
        $rol = Role::where('name', '=', 'super_admin')->first();

        if ($rol === null) {
            return 0;
        }

        $query = User::query()
            ->where('users.role_id', '=', $rol->getKey())
            ->where('users.is_active', '=', true);

        if ($excluirId !== null) {
            $query->where('users.id', '!=', $excluirId);
        }

        return $query->count();
    }

    // -----------------------------------------------------------------
    // Operaciones
    // -----------------------------------------------------------------

    /**
     * Crea un usuario. Si $claveTemporal es true la clave queda marcada para cambiarse en el siguiente
     * ingreso. No comprueba permisos del actor: eso lo hace quien llama (ver validarAsignacion()).
     *
     * @param array<string, mixed> $datos sale de reglasDatos()
     * @param list<int> $campanas campanas a las que se vincula (con el rol del usuario)
     */
    public function crear(array $datos, string $password, array $campanas = [], bool $claveTemporal = false): User
    {
        return Database::connection()->transaction(function () use ($datos, $password, $campanas, $claveTemporal): User {
            $usuario = User::create([
                'email' => (string) $datos['email'],
                'password' => Hash::make($password),
                'first_name' => (string) $datos['first_name'],
                'last_name' => (string) $datos['last_name'],
                'phone' => $datos['phone'] ?? null,
                'document_type' => (string) $datos['document_type'],
                'document_number' => (string) $datos['document_number'],
                'role_id' => (int) $datos['role_id'],
                'is_active' => true,
                'debe_cambiar_password' => $claveTemporal,
                'sesion_version' => 1,
                'password_changed_at' => $claveTemporal ? null : Dates::nowString(),
            ]);

            $this->sincronizarCampanas($usuario, $campanas, (int) $datos['role_id'], null);

            return $usuario;
        });
    }

    /**
     * Valida que $actor pueda dejar a $usuario con ese rol y esas campanas. Devuelve el mensaje de error o null.
     *
     * @param list<int> $campanas
     */
    public function validarAsignacion(User $actor, int $roleId, array $campanas, ?User $objetivo = null): ?string
    {
        $permitidos = array_map(static fn (Role $r): int => (int) $r->getKey(), $this->rolesAsignables($actor));

        // Un rol que el usuario ya tiene y el actor no puede asignar (por ejemplo, el propio) no se puede conservar
        // si el actor no tiene autoridad sobre el: se comprueba contra la lista de roles asignables.
        if (!in_array($roleId, $permitidos, true)) {
            return 'No puedes asignar ese rol: tiene permisos que tu rol no tiene.';
        }

        $rol = Role::find($roleId);
        $esSuperAdmin = $rol !== null && (string) $rol->getAttribute('name') === 'super_admin';

        // super_admin entra a todas las campanas: no necesita vinculos. Cualquier otro rol, al menos una.
        if ($campanas === [] && !$esSuperAdmin) {
            return 'Asigna al menos una campana.';
        }

        $suyas = $this->campanasDelActor($actor);

        foreach ($campanas as $campanaId) {
            if (!in_array($campanaId, $suyas, true)) {
                return 'No puedes asignar una campana a la que no tienes acceso.';
            }
        }

        return null;
    }

    /**
     * Actualiza datos personales, rol y campanas de un usuario. Aplica las protecciones de ultimo super_admin.
     *
     * @param array<string, mixed> $datos sale de reglasDatos()
     * @param list<int>|null $campanas null = no tocar las campanas
     * @return array<string, array{antes: mixed, despues: mixed}> campos que cambiaron (sin claves)
     */
    public function actualizar(User $objetivo, array $datos, ?array $campanas, ?User $actor = null): array
    {
        $cambios = [];

        foreach (['email', 'first_name', 'last_name', 'phone', 'document_type', 'document_number'] as $campo) {
            $nuevo = $datos[$campo] ?? null;
            $nuevo = is_string($nuevo) && $nuevo === '' ? null : $nuevo;
            $antes = $objetivo->getAttribute($campo);

            if ((string) ($antes ?? '') !== (string) ($nuevo ?? '')) {
                $cambios[$campo] = ['antes' => $antes, 'despues' => $nuevo];
            }
        }

        $rolNuevo = (int) ($datos['role_id'] ?? $objetivo->getAttribute('role_id'));
        $rolAntes = (int) $objetivo->getAttribute('role_id');

        if ($rolNuevo !== $rolAntes) {
            $this->exigirQueQuedeUnSuperAdmin($objetivo, $rolNuevo, true);
            $cambios['role_id'] = ['antes' => $rolAntes, 'despues' => $rolNuevo];
        }

        Database::connection()->transaction(function () use ($objetivo, $datos, $cambios, $campanas, $rolNuevo, $actor): void {
            $objetivo->update([
                'email' => (string) $datos['email'],
                'first_name' => (string) $datos['first_name'],
                'last_name' => (string) $datos['last_name'],
                'phone' => ($datos['phone'] ?? '') === '' ? null : $datos['phone'],
                'document_type' => (string) $datos['document_type'],
                'document_number' => (string) $datos['document_number'],
                'role_id' => $rolNuevo,
            ]);

            if ($campanas !== null) {
                $this->sincronizarCampanas($objetivo, $campanas, $rolNuevo, $actor);
            } elseif (isset($cambios['role_id'])) {
                // El rol dentro de cada campana sigue al rol global del usuario.
                Database::connection()->affectingStatement(
                    'UPDATE `campana_user` SET `role_id` = ?, `updated_at` = ? WHERE `user_id` = ?',
                    [$rolNuevo, Dates::nowString(), (int) $objetivo->getKey()]
                );
            }
        });

        if (isset($cambios['role_id'])) {
            // Un cambio de rol cambia lo que la persona puede hacer: sus sesiones deben releer sus permisos.
            $this->cerrarSesiones($objetivo, false);
        }

        return $cambios;
    }

    /**
     * Desactiva o reactiva (baja logica; nunca se borra la fila).
     *
     * @throws RuntimeException con el motivo si no se puede
     */
    public function cambiarEstado(User $objetivo, bool $activo, User $actor): void
    {
        if (!$activo) {
            if ((int) $objetivo->getKey() === (int) $actor->getKey()) {
                throw new RuntimeException('No puedes desactivarte a ti mismo.');
            }

            $this->exigirQueQuedeUnSuperAdmin($objetivo, null, false);
        }

        $objetivo->update(['is_active' => $activo]);

        if (!$activo) {
            // Desactivar surte efecto ya: se cierran sesiones web y tokens de API.
            $this->cerrarSesiones($objetivo, true);
        }
    }

    /**
     * Restablece la contrasena a una temporal fuerte (que se muestra UNA sola vez a quien la genera) y obliga
     * a cambiarla en el siguiente ingreso. Cierra las sesiones abiertas del usuario.
     *
     * @return string la contrasena temporal, en claro; no se guarda ni se audita
     */
    public function restablecerClave(User $objetivo): string
    {
        $temporal = self::generarClaveTemporal();

        $objetivo->update([
            'password' => Hash::make($temporal),
            'debe_cambiar_password' => true,
            'password_changed_at' => null,
        ]);
        $this->cerrarSesiones($objetivo, true);

        return $temporal;
    }

    /**
     * Cierra todas las sesiones del usuario: la sesion web deja de ser valida (version) y, si $tokens, se
     * revocan sus tokens de API.
     */
    public function cerrarSesiones(User $objetivo, bool $tokens = true): int
    {
        $version = max(1, (int) ($objetivo->getAttribute('sesion_version') ?? 1)) + 1;
        $objetivo->update(['sesion_version' => $version]);

        return $tokens ? Auth::revokeAllTokens($objetivo) : 0;
    }

    /** Tokens de API vigentes del usuario (la sesion web no se puede contar: es de archivos de PHP). */
    public function tokensActivos(User $usuario): int
    {
        return (new QueryBuilder('personal_access_tokens'))
            ->where('tokenable_type', '=', User::class)
            ->where('tokenable_id', '=', $usuario->getKey())
            ->count();
    }

    /**
     * Contrasena temporal de 16 caracteres con mayuscula, minuscula, digito y simbolo, sin caracteres
     * ambiguos (0/O, 1/l/I), generada con random_int().
     */
    public static function generarClaveTemporal(): string
    {
        $grupos = [
            'ABCDEFGHJKLMNPQRSTUVWXYZ',
            'abcdefghijkmnopqrstuvwxyz',
            '23456789',
            '!#$%&*+-=?@',
        ];
        $todos = implode('', $grupos);
        $caracteres = [];

        foreach ($grupos as $grupo) {
            $caracteres[] = $grupo[random_int(0, strlen($grupo) - 1)];
        }

        while (count($caracteres) < 16) {
            $caracteres[] = $todos[random_int(0, strlen($todos) - 1)];
        }

        for ($i = count($caracteres) - 1; $i > 0; --$i) {
            $j = random_int(0, $i);
            [$caracteres[$i], $caracteres[$j]] = [$caracteres[$j], $caracteres[$i]];
        }

        return implode('', $caracteres);
    }

    // -----------------------------------------------------------------
    // Auditoria
    // -----------------------------------------------------------------

    /**
     * Auditoria de una accion sobre un usuario. Nunca recibe contrasenas: Auditoria::limpiar descarta
     * ademas cualquier clave llamada password/token/etc.
     *
     * @param array<string, mixed> $datos
     */
    public static function auditar(string $accion, User $objetivo, array $datos = []): void
    {
        Auditoria::registrar($accion, 'user', (int) $objetivo->getKey(), $datos + [
            'objetivo_email' => (string) $objetivo->getAttribute('email'),
        ]);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /**
     * Impide dejar la instalacion sin super_admin activo. $nuevoRol: el rol al que pasaria el objetivo (null si
     * solo se desactiva).
     */
    private function exigirQueQuedeUnSuperAdmin(User $objetivo, ?int $nuevoRol, bool $esCambioDeRol): void
    {
        if (!$objetivo->hasRole('super_admin') || !(bool) $objetivo->getAttribute('is_active')) {
            return;
        }

        $sigueSiendo = false;

        if ($esCambioDeRol && $nuevoRol !== null) {
            $rol = Role::find($nuevoRol);
            $sigueSiendo = $rol !== null && (string) $rol->getAttribute('name') === 'super_admin';
        }

        if (!$sigueSiendo && $this->superAdminsActivos((int) $objetivo->getKey()) === 0) {
            throw new RuntimeException('La instalacion debe conservar al menos un super administrador activo.');
        }
    }

    /**
     * Deja las campanas del usuario exactamente como $deseadas, con su rol. Si $actor no es super_admin solo
     * toca las campanas del actor (nunca quita ni agrega las de otros). Los vinculos se desactivan, no se borran.
     *
     * @param list<int> $deseadas
     */
    private function sincronizarCampanas(User $usuario, array $deseadas, int $roleId, ?User $actor): void
    {
        $db = Database::connection();
        $ahora = Dates::nowString();
        $alcance = $actor === null || self::esSuperAdmin($actor) ? null : $this->campanasDelActor($actor);

        $filas = $db->select('SELECT `campana_id`, `is_active` FROM `campana_user` WHERE `user_id` = ?', [(int) $usuario->getKey()]);
        $existentes = [];

        foreach ($filas as $fila) {
            $existentes[(int) $fila['campana_id']] = (bool) $fila['is_active'];
        }

        foreach ($deseadas as $campanaId) {
            if (!array_key_exists($campanaId, $existentes)) {
                $db->insert(
                    'INSERT INTO `campana_user` (`campana_id`, `user_id`, `role_id`, `is_active`, `fecha_asignacion`, `created_at`, `updated_at`)'
                    . ' VALUES (?, ?, ?, 1, ?, ?, ?)',
                    [$campanaId, (int) $usuario->getKey(), $roleId, $ahora, $ahora, $ahora]
                );
            } else {
                $db->affectingStatement(
                    'UPDATE `campana_user` SET `is_active` = 1, `role_id` = ?, `updated_at` = ? WHERE `campana_id` = ? AND `user_id` = ?',
                    [$roleId, $ahora, $campanaId, (int) $usuario->getKey()]
                );
            }
        }

        foreach ($existentes as $campanaId => $activa) {
            if (in_array($campanaId, $deseadas, true) || !$activa) {
                continue;
            }

            if ($alcance !== null && !in_array($campanaId, $alcance, true)) {
                continue;
            }

            $db->affectingStatement(
                'UPDATE `campana_user` SET `is_active` = 0, `updated_at` = ? WHERE `campana_id` = ? AND `user_id` = ?',
                [$ahora, $campanaId, (int) $usuario->getKey()]
            );
        }
    }
}
