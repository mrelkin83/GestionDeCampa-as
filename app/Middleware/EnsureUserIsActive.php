<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Bloquea a los usuarios desactivados.
 *
 * Se comprueba en cada peticion y no solo en el login: desactivar a un
 * usuario debe surtir efecto de inmediato, aunque conserve un token
 * valido emitido antes.
 */
final class EnsureUserIsActive implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $request->user();

        if ($user === null) {
            return Response::error('No autenticado.', 401);
        }

        if (!(bool) $user->getAttribute('is_active')) {
            return Response::error('Usuario inactivo. Contacte al administrador.', 403);
        }

        return $next($request);
    }
}
