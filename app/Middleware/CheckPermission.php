<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Exige un permiso concreto: 'permission:donaciones.confirmar'. Con varios
 * ('permission:a,b') basta con tener uno cualquiera de ellos.
 *
 * super_admin pasa siempre, igual que en el sistema original.
 */
final class CheckPermission implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $request->user();

        if ($user === null) {
            return Response::error('No autenticado.', 401);
        }

        $permisos = array_values(array_filter($parameters, static fn (string $p): bool => $p !== ''));
        $permission = $permisos[0] ?? '';

        if ($permission === '') {
            return Response::error('Configuracion de permisos invalida en la ruta.', 500);
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return $next($request);
        }

        foreach ($permisos as $candidato) {
            if (method_exists($user, 'hasPermission') && $user->hasPermission($candidato)) {
                return $next($request);
            }
        }

        return Response::json([
            'success' => false,
            'message' => 'No tienes permiso para realizar esta accion.',
            'required_permission' => count($permisos) > 1 ? $permisos : $permission,
        ], 403);
    }
}
