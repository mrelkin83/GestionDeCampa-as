<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Restringe la ruta a uno o varios roles: 'role:admin_campana,super_admin'.
 */
final class CheckRole implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $request->user();

        if ($user === null) {
            return Response::error('No autenticado.', 401);
        }

        if ($parameters === []) {
            // Una ruta con 'role' sin argumentos es un error de
            // programacion; se deniega en lugar de dejar pasar a todos.
            return Response::error('Configuracion de roles invalida en la ruta.', 500);
        }

        foreach ($parameters as $role) {
            if (method_exists($user, 'hasRole') && $user->hasRole($role)) {
                return $next($request);
            }
        }

        return Response::error('No tienes el rol requerido para esta accion.', 403);
    }
}
