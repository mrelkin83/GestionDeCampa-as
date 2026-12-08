<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;
use Closure;

/**
 * Autenticacion de la interfaz web, por sesion.
 *
 * A diferencia del middleware de la API, que responde 401 en JSON, aqui
 * un visitante sin sesion se redirige a la pantalla de entrada: es una
 * persona con un navegador, no un cliente de API.
 */
final class WebAuthenticate implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        Session::iniciar();
        $usuarioId = Session::usuarioId();

        if ($usuarioId === null) {
            return Response::redirect('/login');
        }

        /** @var User|null $usuario */
        $usuario = User::with('role')->find($usuarioId);

        // Sesion de un usuario borrado o desactivado: se cierra en lugar
        // de dejarla dando vueltas.
        if ($usuario === null || !(bool) $usuario->getAttribute('is_active')) {
            Session::logout();
            Session::iniciar();
            Session::flash('error', 'Tu sesion ya no es valida. Vuelve a entrar.');

            return Response::redirect('/login');
        }

        // Cierre de sesiones desde Usuarios o cambio de clave: la version de la sesion ya no coincide.
        $versionActual = (int) ($usuario->getAttribute('sesion_version') ?? 1);

        if (Session::sesionVersion() !== max(1, $versionActual)) {
            Session::logout();
            Session::iniciar();
            Session::flash('error', 'Tu sesion se cerro. Vuelve a entrar.');

            return Response::redirect('/login');
        }

        $request->setUser($usuario);

        // Clave temporal: hasta cambiarla solo se puede usar el perfil y salir.
        if ((bool) $usuario->getAttribute('debe_cambiar_password') && !self::esRutaDeCambioDeClave($request->path())) {
            if ($request->method() === 'GET') {
                Session::flash('aviso', 'Debes cambiar tu contrasena temporal antes de continuar.');
            }

            return Response::redirect('/perfil');
        }

        return $next($request);
    }

    /** Rutas que una persona con clave temporal si puede usar: el perfil (donde la cambia) y salir. */
    private static function esRutaDeCambioDeClave(string $ruta): bool
    {
        $ruta = '/' . trim($ruta, '/');

        return in_array($ruta, ['/perfil', '/perfil/clave', '/logout'], true);
    }
}
