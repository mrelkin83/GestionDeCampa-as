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

        // Clave temporal: la API solo deja ver el perfil, cambiar la clave y salir hasta que se cambie.
        if ((bool) $user->getAttribute('debe_cambiar_password') && !self::esRutaDeCambioDeClave($request->path())) {
            return Response::json([
                'success' => false,
                'message' => 'Debes cambiar tu contrasena temporal antes de continuar.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }

    private static function esRutaDeCambioDeClave(string $ruta): bool
    {
        $ruta = '/' . trim($ruta, '/');

        foreach (['/auth/password', '/auth/me', '/auth/logout'] as $permitida) {
            if (str_ends_with($ruta, $permitida)) {
                return true;
            }
        }

        return false;
    }
}
