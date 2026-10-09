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

        $request->setUser($usuario);

        return $next($request);
    }
}
