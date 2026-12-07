<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Model;
use App\Core\ValidationException;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\TestigoPerfil;
use App\Models\User;
use InvalidArgumentException;
use PDOException;

/**
 * Registro, asignacion y baja de testigos electorales (Fase C1 y C2).
 *
 * Un testigo son tres filas que se crean juntas, en una transaccion:
 *   - users            (rol testigo, contrasena aleatoria),
 *   - campana_user     (vinculo activo con la campana),
 *   - testigo_perfiles (cedula, contacto y estado del proceso).
 *
 * LOGIN DE LA PWA. El testigo inicia sesion con su cedula y una clave
 * (POST /api/auth/login con "cedula" y "password"; el login con correo
 * sigue igual). users.email es obligatorio y unico, asi que si el testigo
 * no tiene correo se genera uno tecnico <cedula>@testigos.invalid, que
 * nunca recibe correo. La clave inicial es aleatoria y se devuelve una sola
 * vez; el "codigo de acceso" es esa misma clave: el coordinador puede emitir
 * uno nuevo en cualquier momento (restablecerClave), que invalida el anterior
 * y cierra las sesiones abiertas.
 */
final class TestigoService
{
    /** Alfabeto de la clave: sin 0/O ni 1/I/l, para que se pueda dictar por telefono. */
    private const ALFABETO_CLAVE = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // =================================================================
    // Utilidades
    // =================================================================

    public function generarClave(): string
    {
        $largo = max(6, (int) Config::get('testigos.clave_longitud', 8));
        $max = strlen(self::ALFABETO_CLAVE) - 1;
        $clave = '';

        for ($i = 0; $i < $largo; ++$i) {
            $clave .= self::ALFABETO_CLAVE[random_int(0, $max)];
        }

        return $clave;
    }

    public function correoTecnico(string $cedula): string
    {
        $dominio = (string) Config::get('testigos.correo_tecnico_dominio', 'testigos.invalid');

        return strtolower($cedula) . '@' . $dominio;
    }

    public function esCorreoTecnico(string $correo): bool
    {
        $dominio = (string) Config::get('testigos.correo_tecnico_dominio', 'testigos.invalid');

        return str_ends_with(strtolower($correo), '@' . strtolower($dominio));
    }

    public function rolTestigoId(): int
    {
        $rol = Role::where('name', 'testigo')->first();

        if ($rol === null) {
            throw new \RuntimeException('No existe el rol testigo: cargue database/seeds/01_roles_permissions.sql.');
        }

        return (int) $rol->getKey();
    }

    // =================================================================
    // C1: crear, actualizar, dar de baja
    // =================================================================

    /**
     * Crea un testigo en la campana (usuario + vinculo + perfil) en una
     * transaccion: si algo falla no queda nada a medias.
     *
     * Si la cedula ya pertenece a un usuario testigo (de otra campana), se
     * reutiliza ese usuario y no se cambia su clave ($clave = null).
     *
     * @param array<string, mixed> $datos cedula, nombres, apellidos, telefono, email,
     *                                    municipio_residencia_id, estado, observaciones
     * @param string|null $hashInutilizable hash ya calculado (importacion masiva: nadie conoce la clave, se emite un codigo despues)
     * @return array{perfil: TestigoPerfil, user: User, clave: string|null, usuario_nuevo: bool}
     * @throws ValidationException 422: cedula repetida en la campana, correo en uso o cedula de otro rol
     */
    public function crear(int $campanaId, array $datos, ?string $hashInutilizable = null): array
    {
        $cedula = TestigoPerfil::normalizarCedula((string) ($datos['cedula'] ?? ''));
        $db = Database::connection();

        return $db->transaction(function () use ($campanaId, $datos, $cedula, $hashInutilizable, $db): array {
            if ($db->selectOne(
                'SELECT 1 FROM `testigo_perfiles` WHERE `campana_id` = ? AND `cedula` = ? LIMIT 1',
                [$campanaId, $cedula]
            ) !== null) {
                throw new ValidationException(['cedula' => ['Ya existe un testigo con esta cedula en la campana.']]);
            }

            $rolId = $this->rolTestigoId();
            $existente = $db->selectOne(
                'SELECT `id`, `role_id`, `deleted_at` FROM `users` WHERE `document_number` = ? LIMIT 1',
                [$cedula]
            );

            $clave = null;
            $usuarioNuevo = false;

            if ($existente !== null) {
                if ($existente['deleted_at'] !== null || (int) $existente['role_id'] !== $rolId) {
                    throw new ValidationException(['cedula' => ['La cedula pertenece a un usuario del sistema que no es testigo.']]);
                }

                /** @var User $user */
                $user = User::findOrFail((int) $existente['id']);
            } else {
                $correo = trim((string) ($datos['email'] ?? ''));
                $correoUsuario = $correo !== '' ? strtolower($correo) : $this->correoTecnico($cedula);

                if ($db->selectOne('SELECT 1 FROM `users` WHERE `email` = ? LIMIT 1', [$correoUsuario]) !== null) {
                    throw new ValidationException(['email' => ['El correo ya esta registrado en otro usuario.']]);
                }

                if ($hashInutilizable === null) {
                    $clave = $this->generarClave();
                    $hash = Hash::make($clave);
                } else {
                    $hash = $hashInutilizable;
                }

                /** @var User $user */
                $user = User::create([
                    'email' => $correoUsuario,
                    'password' => $hash,
                    'first_name' => (string) ($datos['nombres'] ?? ''),
                    'last_name' => (string) ($datos['apellidos'] ?? ''),
                    'phone' => $this->telefono($datos['telefono'] ?? null),
                    'document_type' => 'CC',
                    'document_number' => $cedula,
                    'role_id' => $rolId,
                    'is_active' => true,
                ]);
                $usuarioNuevo = true;
            }

            $this->vincular($campanaId, (int) $user->getKey(), $rolId);

            $estado = (string) ($datos['estado'] ?? 'reclutado');

            /** @var TestigoPerfil $perfil */
            $perfil = TestigoPerfil::create([
                'campana_id' => $campanaId,
                'user_id' => (int) $user->getKey(),
                'cedula' => $cedula,
                'telefono' => $this->telefono($datos['telefono'] ?? null),
                'correo' => $this->correoContacto($datos['email'] ?? null),
                'municipio_residencia_id' => $this->entero($datos['municipio_residencia_id'] ?? null),
                'estado' => in_array($estado, TestigoPerfil::ESTADOS, true) ? $estado : 'reclutado',
                'capacitado_at' => in_array($estado, ['capacitado', 'acreditado', 'activo'], true) ? Dates::nowString() : null,
                'acreditado_at' => in_array($estado, ['acreditado', 'activo'], true) ? Dates::nowString() : null,
                'observaciones' => $this->texto($datos['observaciones'] ?? null),
            ]);

            return ['perfil' => $perfil, 'user' => $user, 'clave' => $clave, 'usuario_nuevo' => $usuarioNuevo];
        });
    }

    /**
     * Actualiza nombre, contacto, municipio, estado y observaciones. La
     * cedula no se cambia (es la llave de la importacion y el login).
     *
     * @param array<string, mixed> $datos
     * @throws ValidationException 422 si el correo ya lo usa otro usuario
     */
    public function actualizar(TestigoPerfil $perfil, array $datos): TestigoPerfil
    {
        $db = Database::connection();

        return $db->transaction(function () use ($perfil, $datos, $db): TestigoPerfil {
            /** @var User $user */
            $user = User::findOrFail((int) $perfil->getAttribute('user_id'));
            $cambiosUsuario = [];

            if (array_key_exists('nombres', $datos) && trim((string) $datos['nombres']) !== '') {
                $cambiosUsuario['first_name'] = trim((string) $datos['nombres']);
            }

            if (array_key_exists('apellidos', $datos) && trim((string) $datos['apellidos']) !== '') {
                $cambiosUsuario['last_name'] = trim((string) $datos['apellidos']);
            }

            if (array_key_exists('telefono', $datos)) {
                $cambiosUsuario['phone'] = $this->telefono($datos['telefono']);
            }

            $cambiosPerfil = [];

            if (array_key_exists('telefono', $datos)) {
                $cambiosPerfil['telefono'] = $this->telefono($datos['telefono']);
            }

            if (array_key_exists('email', $datos)) {
                $nuevo = $this->correoContacto($datos['email']);
                $cambiosPerfil['correo'] = $nuevo;
                $deAcceso = $nuevo ?? $this->correoTecnico((string) $perfil->getAttribute('cedula'));

                // Si el usuario es de varias campanas el correo de acceso se
                // comparte; solo se cambia si no choca con otro usuario.
                if (strtolower((string) $user->getAttribute('email')) !== $deAcceso) {
                    if ($db->selectOne(
                        'SELECT 1 FROM `users` WHERE `email` = ? AND `id` <> ? LIMIT 1',
                        [$deAcceso, $user->getKey()]
                    ) !== null) {
                        throw new ValidationException(['email' => ['El correo ya esta registrado en otro usuario.']]);
                    }

                    $cambiosUsuario['email'] = $deAcceso;
                }
            }

            if (array_key_exists('municipio_residencia_id', $datos)) {
                $cambiosPerfil['municipio_residencia_id'] = $this->entero($datos['municipio_residencia_id']);
            }

            if (array_key_exists('observaciones', $datos)) {
                $cambiosPerfil['observaciones'] = $this->texto($datos['observaciones']);
            }

            if (isset($datos['estado']) && in_array($datos['estado'], TestigoPerfil::ESTADOS, true)) {
                $cambiosPerfil['estado'] = $datos['estado'];

                if (in_array($datos['estado'], ['capacitado', 'acreditado', 'activo'], true)
                    && $perfil->getAttribute('capacitado_at') === null) {
                    $cambiosPerfil['capacitado_at'] = Dates::nowString();
                }

                if (in_array($datos['estado'], ['acreditado', 'activo'], true)
                    && $perfil->getAttribute('acreditado_at') === null) {
                    $cambiosPerfil['acreditado_at'] = Dates::nowString();
                }
            }

            if ($cambiosUsuario !== []) {
                $user->update($cambiosUsuario);
            }

            if ($cambiosPerfil !== []) {
                $perfil->update($cambiosPerfil);
            }

            if (array_key_exists('is_active', $datos)) {
                if ((bool) $datos['is_active']) {
                    $this->reactivar($perfil);
                } else {
                    $this->desactivar($perfil);
                }
            }

            return $perfil->refresh();
        });
    }

    /**
     * Da de baja al testigo en la campana: vinculo (campana_user) y
     * asignaciones quedan inactivos y el perfil pasa a "retirado". Si no
     * tiene otras campanas activas tambien se desactiva el usuario y se
     * cierran sus sesiones.
     */
    public function desactivar(TestigoPerfil $perfil): void
    {
        $db = Database::connection();
        $campana = (int) $perfil->getAttribute('campana_id');
        $userId = (int) $perfil->getAttribute('user_id');

        $db->transaction(function () use ($db, $perfil, $campana, $userId): void {
            $db->affectingStatement(
                'UPDATE `campana_user` SET `is_active` = 0, `updated_at` = ? WHERE `campana_id` = ? AND `user_id` = ?',
                [Dates::nowString(), $campana, $userId]
            );
            $db->affectingStatement(
                'UPDATE `testigo_asignaciones` SET `is_active` = 0, `updated_at` = ? WHERE `campana_id` = ? AND `user_id` = ?',
                [Dates::nowString(), $campana, $userId]
            );
            $perfil->update(['estado' => 'retirado']);

            $otras = $db->selectOne(
                'SELECT 1 FROM `campana_user` WHERE `user_id` = ? AND `is_active` = 1 LIMIT 1',
                [$userId]
            );

            if ($otras === null) {
                $db->affectingStatement(
                    'UPDATE `users` SET `is_active` = 0, `updated_at` = ? WHERE `id` = ?',
                    [Dates::nowString(), $userId]
                );
                $usuario = User::find($userId);

                if ($usuario !== null) {
                    Auth::revokeAllTokens($usuario);
                }
            }
        });
    }

    /**
     * Reactiva al testigo: vinculo, usuario y asignaciones. Una asignacion
     * de puesto completo principal se omite si otro testigo ya ocupa ese
     * puesto. El estado vuelve a "reclutado" para que se revise.
     */
    public function reactivar(TestigoPerfil $perfil): void
    {
        $db = Database::connection();
        $campana = (int) $perfil->getAttribute('campana_id');
        $userId = (int) $perfil->getAttribute('user_id');

        $db->transaction(function () use ($db, $perfil, $campana, $userId): void {
            $db->affectingStatement(
                'UPDATE `users` SET `is_active` = 1, `updated_at` = ? WHERE `id` = ?',
                [Dates::nowString(), $userId]
            );
            $this->vincular($campana, $userId, $this->rolTestigoId());

            $inactivas = $db->select(
                'SELECT `id`, `puesto_votacion_id`, `mesa_id`, `tipo` FROM `testigo_asignaciones`'
                . ' WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 0',
                [$campana, $userId]
            );

            foreach ($inactivas as $fila) {
                if ($fila['mesa_id'] === null && $fila['tipo'] === 'principal' && $db->selectOne(
                    'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `puesto_votacion_id` = ?'
                    . " AND `mesa_id` IS NULL AND `tipo` = 'principal' AND `is_active` = 1 LIMIT 1",
                    [$campana, $fila['puesto_votacion_id']]
                ) !== null) {
                    continue;
                }

                $db->affectingStatement(
                    'UPDATE `testigo_asignaciones` SET `is_active` = 1, `updated_at` = ? WHERE `id` = ?',
                    [Dates::nowString(), $fila['id']]
                );
            }

            if ($perfil->getAttribute('estado') === 'retirado') {
                $perfil->update(['estado' => 'reclutado']);
            }
        });
    }

    /**
     * Emite un codigo de acceso nuevo (la clave del testigo), invalida el
     * anterior y cierra las sesiones abiertas. Se devuelve una sola vez.
     */
    public function restablecerClave(TestigoPerfil $perfil): string
    {
        /** @var User $user */
        $user = User::findOrFail((int) $perfil->getAttribute('user_id'));
        $clave = $this->generarClave();

        $user->update(['password' => Hash::make($clave)]);
        Auth::revokeAllTokens($user);

        return $clave;
    }

    private function vincular(int $campanaId, int $userId, int $rolId): void
    {
        $db = Database::connection();
        $ahora = Dates::nowString();

        // Atomico: si el vinculo existe (el testigo ya estuvo en la campana) solo se reactiva.
        $db->affectingStatement(
            'INSERT INTO `campana_user` (`campana_id`, `user_id`, `role_id`, `is_active`, `fecha_asignacion`, `created_at`, `updated_at`)'
            . ' VALUES (?, ?, ?, 1, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE `is_active` = 1, `updated_at` = VALUES(`updated_at`)',
            [$campanaId, $userId, $rolId, $ahora, $ahora, $ahora]
        );
    }

    // =================================================================
    // C2: asignar y desasignar
    // =================================================================

    /**
     * Asigna al testigo a un puesto (mesa NULL: todas las del puesto) o a
     * una mesa concreta, como principal, suplente o remanente.
     *
     * @throws ValidationException 422: testigo inactivo, puesto o mesa invalidos, o asignacion duplicada
     *                             (mesa con testigo del mismo tipo, testigo ya asignado, puesto completo repetido)
     */
    public function asignar(TestigoPerfil $perfil, int $puestoId, ?int $mesaId, string $tipo, ?Model $por = null): TestigoAsignacion
    {
        $db = Database::connection();
        $campana = (int) $perfil->getAttribute('campana_id');
        $userId = (int) $perfil->getAttribute('user_id');

        if (!in_array($tipo, TestigoAsignacion::TIPOS, true)) {
            throw new ValidationException(['tipo' => ['El tipo debe ser principal, suplente o remanente.']]);
        }

        if ($db->selectOne('SELECT 1 FROM `puestos_votacion` WHERE `id` = ? LIMIT 1', [$puestoId]) === null) {
            throw new ValidationException(['puesto_votacion_id' => ['El puesto de votacion no existe.']]);
        }

        if ($db->selectOne(
            'SELECT 1 FROM `campana_user` WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 1 LIMIT 1',
            [$campana, $userId]
        ) === null) {
            throw new ValidationException(['testigo' => ['El testigo esta inactivo: reactivelo antes de asignarlo.']]);
        }

        try {
            return $db->transaction(function () use ($db, $campana, $userId, $puestoId, $mesaId, $tipo, $por): TestigoAsignacion {
                if ($mesaId !== null) {
                    $existente = $db->selectOne(
                        'SELECT `id`, `user_id`, `is_active` FROM `testigo_asignaciones`'
                        . ' WHERE `campana_id` = ? AND `mesa_id` = ? AND `tipo` = ? LIMIT 1',
                        [$campana, $mesaId, $tipo]
                    );

                    if ($existente !== null && (int) $existente['is_active'] === 1) {
                        throw new ValidationException(['mesa_id' => [
                            (int) $existente['user_id'] === $userId
                                ? 'El testigo ya esta asignado a esta mesa con ese tipo.'
                                : "La mesa ya tiene un testigo {$tipo} asignado.",
                        ]]);
                    }

                    // Una fila inactiva (testigo dado de baja) ocuparia la
                    // llave unica de la mesa: se libera para el reemplazo.
                    if ($existente !== null) {
                        $db->affectingStatement('DELETE FROM `testigo_asignaciones` WHERE `id` = ?', [$existente['id']]);
                    }

                    if ($db->selectOne(
                        'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `user_id` = ?'
                        . ' AND `mesa_id` = ? AND `is_active` = 1 LIMIT 1',
                        [$campana, $userId, $mesaId]
                    ) !== null) {
                        throw new ValidationException(['mesa_id' => ['El testigo ya esta asignado a esta mesa.']]);
                    }
                }

                return TestigoAsignacion::asignar([
                    'campana_id' => $campana,
                    'user_id' => $userId,
                    'puesto_votacion_id' => $puestoId,
                    'mesa_id' => $mesaId,
                    'tipo' => $tipo,
                    'is_active' => true,
                    'asignado_por' => $por?->getKey(),
                ]);
            });
        } catch (InvalidArgumentException $e) {
            throw new ValidationException(['asignacion' => [$e->getMessage()]]);
        } catch (PDOException $e) {
            // Carrera entre dos peticiones: la llave unica de la mesa lo detuvo.
            if ($e->getCode() === '23000') {
                throw new ValidationException(['mesa_id' => ["La mesa ya tiene un testigo {$tipo} asignado."]]);
            }

            throw $e;
        }
    }

    /**
     * Quita una asignacion del testigo. Se borra la fila (no se desactiva)
     * para liberar la mesa; la baja del testigo, en cambio, conserva su historia.
     */
    public function desasignar(TestigoPerfil $perfil, int $asignacionId): bool
    {
        return Database::connection()->affectingStatement(
            'DELETE FROM `testigo_asignaciones` WHERE `id` = ? AND `campana_id` = ? AND `user_id` = ?',
            [$asignacionId, $perfil->getAttribute('campana_id'), $perfil->getAttribute('user_id')]
        ) > 0;
    }

    // =================================================================
    // Consulta
    // =================================================================

    /**
     * Asignaciones del testigo con el nombre del puesto, municipio y mesa.
     *
     * @return list<array<string, mixed>>
     */
    public function asignaciones(TestigoPerfil $perfil): array
    {
        $filas = Database::connection()->select(
            'SELECT a.`id`, a.`puesto_votacion_id`, a.`mesa_id`, a.`tipo`, a.`is_active`,'
            . ' a.`llegada_at`, a.`llegada_distancia_m`, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto,'
            . ' p.`direccion`, mu.`nombre` AS municipio, d.`nombre` AS departamento, m.`numero` AS mesa'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = a.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id`'
            . ' LEFT JOIN `mesas` m ON m.`id` = a.`mesa_id`'
            . ' WHERE a.`campana_id` = ? AND a.`user_id` = ?'
            . ' ORDER BY a.`is_active` DESC, mu.`nombre`, p.`nombre`, m.`numero`',
            [$perfil->getAttribute('campana_id'), $perfil->getAttribute('user_id')]
        );

        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'puesto_votacion_id' => (int) $f['puesto_votacion_id'],
            'mesa_id' => $f['mesa_id'] === null ? null : (int) $f['mesa_id'],
            'mesa' => $f['mesa'],
            'tipo' => $f['tipo'],
            'is_active' => (bool) $f['is_active'],
            'puesto_codigo' => $f['puesto_codigo'],
            'puesto' => $f['puesto'],
            'direccion' => $f['direccion'],
            'municipio' => $f['municipio'],
            'departamento' => $f['departamento'],
            'llegada_at' => $f['llegada_at'],
            'llegada_distancia_m' => $f['llegada_distancia_m'] === null ? null : (int) $f['llegada_distancia_m'],
        ], $filas);
    }

    /**
     * Datos publicos de un testigo (sin contrasena ni token).
     *
     * @return array<string, mixed>
     */
    public function ficha(TestigoPerfil $perfil, bool $conAsignaciones = true): array
    {
        $db = Database::connection();
        $fila = $db->selectOne(
            'SELECT u.`first_name`, u.`last_name`, u.`email`, u.`is_active` AS usuario_activo, u.`last_login_at`,'
            . ' cu.`is_active` AS vinculo_activo, mu.`nombre` AS municipio_residencia'
            . ' FROM `users` u'
            . ' LEFT JOIN `campana_user` cu ON cu.`user_id` = u.`id` AND cu.`campana_id` = ?'
            . ' LEFT JOIN `municipios` mu ON mu.`id` = ?'
            . ' WHERE u.`id` = ?',
            [$perfil->getAttribute('campana_id'), $perfil->getAttribute('municipio_residencia_id'), $perfil->getAttribute('user_id')]
        ) ?? [];

        $datos = [
            'id' => (int) $perfil->getKey(),
            'user_id' => (int) $perfil->getAttribute('user_id'),
            'campana_id' => (int) $perfil->getAttribute('campana_id'),
            'cedula' => $perfil->getAttribute('cedula'),
            'nombres' => $fila['first_name'] ?? null,
            'apellidos' => $fila['last_name'] ?? null,
            'nombre_completo' => trim((string) ($fila['first_name'] ?? '') . ' ' . (string) ($fila['last_name'] ?? '')),
            'telefono' => $perfil->getAttribute('telefono'),
            'correo' => $perfil->getAttribute('correo'),
            'email_acceso' => $fila['email'] ?? null,
            'sin_correo' => $perfil->getAttribute('correo') === null,
            'municipio_residencia_id' => $perfil->getAttribute('municipio_residencia_id') === null
                ? null
                : (int) $perfil->getAttribute('municipio_residencia_id'),
            'municipio_residencia' => $perfil->getAttribute('municipio_residencia_id') === null
                ? null
                : ($fila['municipio_residencia'] ?? null),
            'estado' => $perfil->getAttribute('estado'),
            'is_active' => (bool) ($fila['vinculo_activo'] ?? false),
            'capacitado_at' => $perfil->getAttribute('capacitado_at')?->format('c'),
            'acreditado_at' => $perfil->getAttribute('acreditado_at')?->format('c'),
            'observaciones' => $perfil->getAttribute('observaciones'),
            'ultimo_acceso' => $fila['last_login_at'] ?? null,
        ];

        if ($conAsignaciones) {
            $datos['asignaciones'] = $this->asignaciones($perfil);
        }

        return $datos;
    }

    /**
     * Listado paginado con filtros.
     *
     * @param array<string, mixed> $filtros search, estado, municipio_id (donde esta asignado),
     *                                      puesto_id, asignacion (con|sin), activo (1|0)
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $porPagina, int $pagina): array
    {
        $db = Database::connection();
        $donde = ['p.`campana_id` = ?', 'u.`deleted_at` IS NULL'];
        $bind = [$campanaId];

        $busqueda = trim((string) ($filtros['search'] ?? ''));

        if ($busqueda !== '') {
            $patron = '%' . addcslashes($busqueda, '%_\\') . '%';
            $donde[] = '(p.`cedula` LIKE ? OR u.`first_name` LIKE ? OR u.`last_name` LIKE ?'
                . " OR CONCAT(u.`first_name`, ' ', u.`last_name`) LIKE ? OR p.`telefono` LIKE ?)";
            array_push($bind, $patron, $patron, $patron, $patron, $patron);
        }

        if (!empty($filtros['estado']) && in_array($filtros['estado'], TestigoPerfil::ESTADOS, true)) {
            $donde[] = 'p.`estado` = ?';
            $bind[] = $filtros['estado'];
        }

        if (isset($filtros['activo']) && $filtros['activo'] !== '') {
            $donde[] = 'COALESCE(cu.`is_active`, 0) = ?';
            $bind[] = (int) (bool) $filtros['activo'];
        }

        $existe = 'EXISTS (SELECT 1 FROM `testigo_asignaciones` a'
            . ' INNER JOIN `puestos_votacion` pv ON pv.`id` = a.`puesto_votacion_id`'
            . ' WHERE a.`campana_id` = p.`campana_id` AND a.`user_id` = p.`user_id` AND a.`is_active` = 1';

        if (!empty($filtros['puesto_id'])) {
            $donde[] = $existe . ' AND a.`puesto_votacion_id` = ?)';
            $bind[] = (int) $filtros['puesto_id'];
        }

        if (!empty($filtros['municipio_id'])) {
            $donde[] = $existe . ' AND pv.`municipio_id` = ?)';
            $bind[] = (int) $filtros['municipio_id'];
        }

        if (($filtros['asignacion'] ?? '') === 'con') {
            $donde[] = $existe . ')';
        } elseif (($filtros['asignacion'] ?? '') === 'sin') {
            $donde[] = 'NOT ' . $existe . ')';
        }

        $desde = ' FROM `testigo_perfiles` p'
            . ' INNER JOIN `users` u ON u.`id` = p.`user_id`'
            . ' LEFT JOIN `campana_user` cu ON cu.`campana_id` = p.`campana_id` AND cu.`user_id` = p.`user_id`'
            . ' LEFT JOIN `municipios` mr ON mr.`id` = p.`municipio_residencia_id`'
            . ' WHERE ' . implode(' AND ', $donde);

        $total = (int) ($db->selectOne('SELECT COUNT(*) AS n' . $desde, $bind)['n'] ?? 0);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $ultima);
        $offset = ($pagina - 1) * $porPagina;

        $filas = $db->select(
            'SELECT p.`id`, p.`user_id`, p.`cedula`, p.`telefono`, p.`correo`, p.`estado`,'
            . ' u.`first_name`, u.`last_name`, COALESCE(cu.`is_active`, 0) AS vinculo_activo,'
            . ' mr.`nombre` AS municipio_residencia,'
            . ' (SELECT COUNT(*) FROM `testigo_asignaciones` a WHERE a.`campana_id` = p.`campana_id`'
            . '   AND a.`user_id` = p.`user_id` AND a.`is_active` = 1) AS asignaciones'
            . $desde
            . ' ORDER BY u.`first_name`, u.`last_name`, p.`id` LIMIT ' . $porPagina . ' OFFSET ' . $offset,
            $bind
        );

        $datos = array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'user_id' => (int) $f['user_id'],
            'cedula' => $f['cedula'],
            'nombres' => $f['first_name'],
            'apellidos' => $f['last_name'],
            'nombre_completo' => trim($f['first_name'] . ' ' . $f['last_name']),
            'telefono' => $f['telefono'],
            'correo' => $f['correo'],
            'estado' => $f['estado'],
            'is_active' => (bool) $f['vinculo_activo'],
            'municipio_residencia' => $f['municipio_residencia'],
            'asignaciones' => (int) $f['asignaciones'],
        ], $filas);

        return [
            'data' => $datos,
            'meta' => [
                'current_page' => $pagina,
                'per_page' => $porPagina,
                'total' => $total,
                'last_page' => $ultima,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => $offset + count($datos),
            ],
        ];
    }

    // =================================================================
    // Normalizacion de entradas
    // =================================================================

    private function telefono(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : mb_substr($texto, 0, 20);
    }

    private function correoContacto(mixed $valor): ?string
    {
        $texto = strtolower(trim((string) ($valor ?? '')));

        return $texto === '' ? null : mb_substr($texto, 0, 255);
    }

    private function entero(mixed $valor): ?int
    {
        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
