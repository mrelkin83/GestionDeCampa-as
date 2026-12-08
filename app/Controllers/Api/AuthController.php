<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\TestigoPerfil;
use App\Models\User;
use App\Services\Admin\UsuarioAdminService;

/**
 * Autenticacion de usuarios.
 *
 * Conserva el contrato exacto del backend anterior (rutas, codigos de
 * estado y forma del JSON), con una sola diferencia: ya no se emite
 * `ws_token`. Ese JWT existia unicamente para que el frontend se
 * autenticara contra backend-diad por WebSocket; al unificarse todo en un
 * solo proyecto PHP, el preconteo en vivo se sirve por SSE desde esta
 * misma aplicacion y reutiliza el token de sesion.
 */
final class AuthController extends Controller
{
    public function login(Request $request): Response
    {
        $data = $this->validate($request, [
            'email' => 'nullable|email',
            'cedula' => 'nullable|string|max:25',
            'password' => 'required|string',
        ]);

        // El testigo puede entrar con su cedula (PWA de testigos): muchos no
        // tienen correo. El login por cedula solo sirve para el rol testigo.
        $cedula = TestigoPerfil::normalizarCedula((string) ($data['cedula'] ?? ''));
        $correo = (string) ($data['email'] ?? '');

        if ($correo === '' && $cedula === '') {
            throw new ValidationException(['email' => ['Indique el correo o la cedula.']]);
        }

        /** @var User|null $user */
        $user = $correo !== ''
            ? User::where('email', $correo)->first()
            : User::where('document_number', $cedula)->first();

        if ($correo === '' && $user !== null && !$user->hasRole('testigo')) {
            $user = null;
        }

        // Mismo mensaje para usuario inexistente y contrasena incorrecta:
        // distinguirlos permitiria enumerar las cuentas del sistema.
        // Hash::check() gasta el tiempo de un bcrypt incluso sin hash, para
        // no delatar la diferencia por temporizacion.
        if ($user === null || !Hash::check((string) $data['password'], $user->getAttribute('password'))) {
            Logger::warning('Intento de login fallido', [
                'email' => $correo !== '' ? $correo : null,
                'cedula' => $cedula !== '' ? $cedula : null,
                'ip' => $request->ip(),
            ]);

            \App\Services\Auditoria::registrar('login.fallido', 'user', $user?->getKey(), [
                'email' => $correo !== '' ? $correo : null,
                'cedula' => $cedula !== '' ? $cedula : null,
            ]);

            return $this->error('Credenciales incorrectas', 401);
        }

        if (!(bool) $user->getAttribute('is_active')) {
            return $this->error('Usuario inactivo. Contacte al administrador.', 403);
        }

        \App\Middleware\ThrottleLogin::limpiarIdentidad($request);

        $user->update([
            'last_login_at' => Dates::nowString(),
            'last_login_ip' => $request->ip(),
        ]);

        \App\Services\Auditoria::registrar('login.ok', 'user', (int) $user->getKey(), [], $user);

        $token = Auth::createToken($user, 'auth-token');
        $user->load('role', 'campanas');

        /** @var \App\Models\Role|null $role */
        $role = $user->getRelation('role');

        return $this->success([
            'user' => [
                'id' => $user->getKey(),
                'email' => $user->getAttribute('email'),
                'full_name' => $user->full_name,
                'role' => $role?->getAttribute('name'),
                'role_display_name' => $role?->getAttribute('display_name'),
                'avatar_url' => $user->getAttribute('avatar_url'),
                'debe_cambiar_password' => (bool) $user->getAttribute('debe_cambiar_password'),
                'campanas' => array_map(
                    static fn ($campana): array => [
                        'id' => $campana->getKey(),
                        'nombre' => $campana->getAttribute('nombre'),
                        'slug' => $campana->getAttribute('slug'),
                    ],
                    (array) $user->getRelation('campanas')
                ),
            ],
            'token' => $token,
        ], 'Login exitoso');
    }

    public function me(Request $request): Response
    {
        /** @var User $user */
        $user = $this->user($request);
        $user->load('role', 'campanas');

        /** @var \App\Models\Role|null $role */
        $role = $user->getRelation('role');

        return $this->success([
            'id' => $user->getKey(),
            'email' => $user->getAttribute('email'),
            'first_name' => $user->getAttribute('first_name'),
            'last_name' => $user->getAttribute('last_name'),
            'full_name' => $user->full_name,
            'phone' => $user->getAttribute('phone'),
            'document_type' => $user->getAttribute('document_type'),
            'document_number' => $user->getAttribute('document_number'),
            'avatar_url' => $user->getAttribute('avatar_url'),
            'role' => $role === null ? null : [
                'id' => $role->getKey(),
                'name' => $role->getAttribute('name'),
                'display_name' => $role->getAttribute('display_name'),
                'permissions' => $role->permissionList(),
            ],
            'campanas' => array_map(
                static fn ($campana): array => $campana->toArray(),
                (array) $user->getRelation('campanas')
            ),
            'last_login_at' => Dates::iso($user->last_login_at),
        ]);
    }

    public function logout(Request $request): Response
    {
        $user = $this->user($request);

        Auth::revokeCurrentToken();

        // La PWA de testigos deja abierta la sesion web (cookie) con la que se entro; al salir se cierra
        // tambien, si es de la misma persona. Con el token ya vencido no se llega aqui (401): ver docs.
        Session::iniciar();

        if (Session::usuarioId() !== null && Session::usuarioId() === (int) $user->getKey()) {
            Session::logout();
        }

        return $this->success(null, 'Sesion cerrada exitosamente');
    }

    /**
     * Crea un usuario. Solo super_admin: la ruta exige ese rol, porque
     * aqui se asigna role_id y permitirlo a cualquiera seria una
     * escalada de privilegios directa.
     */
    public function register(Request $request): Response
    {
        $data = $this->validate($request, [
            'password' => 'required|string|min:8|confirmed',
        ] + UsuarioAdminService::reglasDatos());

        // La logica de alta y sus reglas viven en el servicio, compartido con /ajustes/usuarios.
        $user = (new UsuarioAdminService())->crear($data, (string) $data['password']);

        $user->load('role');

        return $this->created($user->toArray(), 'Usuario creado exitosamente');
    }

    /**
     * Actualiza el propio perfil. No permite cambiar correo, rol ni
     * contrasena: eso pasa por register()/changePassword(), bajo control
     * de permisos aparte.
     */
    public function updateProfile(Request $request): Response
    {
        $data = $this->validate($request, [
            'first_name' => 'sometimes|required|string|max:100',
            'last_name' => 'sometimes|required|string|max:100',
            'phone' => 'nullable|string|max:20',
        ]);

        $user = $this->user($request);
        $user->update($data);

        return $this->success([
            'id' => $user->getKey(),
            'email' => $user->getAttribute('email'),
            'first_name' => $user->getAttribute('first_name'),
            'last_name' => $user->getAttribute('last_name'),
            'full_name' => $user->full_name,
            'phone' => $user->getAttribute('phone'),
            'avatar_url' => $user->getAttribute('avatar_url'),
        ], 'Perfil actualizado exitosamente');
    }

    /**
     * Cambia la contrasena. Exige la actual y revoca el resto de tokens:
     * un cambio de contrasena debe cerrar las sesiones abiertas en otros
     * dispositivos.
     */
    public function changePassword(Request $request): Response
    {
        $data = $this->validate($request, [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $user = $this->user($request);

        if (!Hash::check((string) $data['current_password'], $user->getAttribute('password'))) {
            return $this->error('La contrasena actual es incorrecta', 422);
        }

        $user->update([
            'password' => Hash::make((string) $data['new_password']),
            'debe_cambiar_password' => false,
            'password_changed_at' => Dates::nowString(),
        ]);

        Auth::revokeOtherTokens($user, Auth::currentTokenId());

        return $this->success(null, 'Contrasena actualizada exitosamente');
    }
}
