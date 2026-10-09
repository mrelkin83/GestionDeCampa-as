<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Verifica que el usuario tenga acceso a la campana indicada en la
 * peticion. Es la barrera multi-campana: sin ella, un usuario de una
 * campana podria leer o escribir datos de otra.
 */
final class CheckCampanaAccess implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $request->user();

        if ($user === null) {
            return Response::error('No autenticado.', 401);
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return $next($request);
        }

        $campanaId = $request->route('campana_id') ?? $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return Response::error('Debe especificar campana_id.', 400);
        }

        if (!method_exists($user, 'hasAccessToCampana') || !$user->hasAccessToCampana((int) $campanaId)) {
            return Response::error('No tienes acceso a esta campana.', 403);
        }

        return $next($request);
    }
}
