<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Exige un token portador valido. Equivale al middleware 'auth:sanctum'
 * que protegia la API antes de la migracion.
 */
final class Authenticate implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return Response::error('No autenticado.', 401);
        }

        $user = Auth::resolve($token);

        if ($user === null) {
            return Response::error('No autenticado.', 401);
        }

        $request->setUser($user);
        Auth::setUser($user);

        return $next($request);
    }
}
