<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Hash;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;

/**
 * Entrada y salida de la interfaz web.
 *
 * Conserva las mismas defensas que el login de la API: comparacion de
 * contrasena en tiempo constante aunque el correo no exista, rechazo de
 * los usuarios desactivados, y limite de intentos por minuto. Lo que
 * cambia es el resultado: aqui se abre una sesion con cookie en lugar de
 * emitir un token portador.
 */
final class AuthWebController extends WebController
{
    public function formulario(Request $request): Response
    {
        Session::iniciar();

        if (Session::usuarioId() !== null) {
            return $this->redirigir('/dashboard');
        }

        return $this->vistaSuelta('pages/auth/login');
    }

    public function entrar(Request $request): Response
    {
        Session::iniciar();

        $datos = $this->validar($request, [
            'email' => 'required|email|max:150',
            'password' => 'required|string|min:8',
        ]);

        if ($datos === null) {
            return $this->conError('/login', 'Revisa el correo y la contrasena.');
        }

        /** @var User|null $usuario */
        $usuario = User::with('role')->where('users.email', '=', $datos['email'])->first();

        // Se gasta el tiempo de un bcrypt incluso si el correo no existe,
        // para no revelar por temporizacion que usuarios hay registrados.
        $clave = $usuario === null ? null : (string) $usuario->getAttribute('password');

        if (!Hash::check((string) $datos['password'], $clave) || $usuario === null) {
            Logger::warning('Intento de entrada fallido', ['email' => $datos['email'], 'ip' => $request->ip()]);

            return $this->conError('/login', 'Las credenciales no son correctas.');
        }

        if (!(bool) $usuario->getAttribute('is_active')) {
            return $this->conError('/login', 'Tu cuenta esta desactivada. Habla con la direccion de campana.');
        }

        \App\Middleware\ThrottleLogin::limpiarIdentidad($request);
        Session::login((int) $usuario->getKey(), max(1, (int) ($usuario->getAttribute('sesion_version') ?? 1)));
        \App\Services\Auditoria::registrar('login.ok', 'user', (int) $usuario->getKey(), ['canal' => 'web'], $usuario);

        $usuario->update(['last_login_at' => \App\Core\Dates::nowString()]);

        // Un testigo no usa el panel: su pantalla es la PWA.
        $destino = $usuario->esSoloTestigo() ? '/testigos' : ($usuario->esSoloBrigadista() ? '/brigadas/mi-brigada' : '/dashboard');

        // Clave temporal (alta o restablecimiento por la direccion): primero se cambia.
        if ((bool) $usuario->getAttribute('debe_cambiar_password') && !$usuario->esSoloTestigo()) {
            return $this->conExito('/perfil', 'Entraste con una contrasena temporal: cambiala ahora para continuar.');
        }

        return $this->conExito($destino, 'Bienvenido, ' . $usuario->getAttribute('first_name') . '.');
    }

    public function salir(Request $request): Response
    {
        Session::logout();
        Session::iniciar();
        Session::flash('exito', 'Sesion cerrada.');

        return $this->redirigir('/login');
    }
}
