<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Models\User;
use Closure;

/**
 * Cierra el panel administrativo web a quien es solo testigo.
 *
 * El testigo trabaja en la PWA (/testigos), no en el panel. Una sesion web
 * de un usuario cuyo unico alcance son los permisos del dia D se redirige a
 * /testigos (GET) o recibe 403 (cualquier otro metodo). Quedan exentas la
 * salida de sesion y las rutas que sirven fotos al testigo que las subio
 * (el permiso o la autoria se comprueban dentro del controlador).
 *
 * Va despues de 'web.auth', que es quien resuelve al usuario.
 */
final class WebPanelAccess implements Middleware
{
    /** Rutas (por prefijo) que un testigo si puede usar con sesion web. */
    private const EXENTAS = [
        '/logout',
        '/dia-d/evidencia/',
        '/dia-d/novedades/evidencia/',
    ];

    /** Rutas (por prefijo) que un brigadista si puede usar. */
    private const RUTAS_BRIGADISTA = [
        '/brigadas/mi-brigada',
        '/logout',
        '/perfil',
        '/configuracion',
    ];

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $usuario = $request->user();

        // El brigadista solo usa Mi brigada (y su perfil): el resto del panel no es suyo.
        if ($usuario instanceof User && $usuario->esSoloBrigadista()) {
            $ruta = '/' . ltrim($request->path(), '/');

            foreach (self::RUTAS_BRIGADISTA as $prefijo) {
                if ($ruta === $prefijo || str_starts_with($ruta, $prefijo . '/')) {
                    return $next($request);
                }
            }

            if ($request->method() === 'GET') {
                return Response::redirect('/brigadas/mi-brigada');
            }

            return Response::error('Tu usuario es de brigadista y solo puede usar la pantalla Mi brigada.', 403);
        }

        if (!$usuario instanceof User || !$usuario->esSoloTestigo()) {
            return $next($request);
        }

        $ruta = '/' . ltrim($request->path(), '/');

        foreach (self::EXENTAS as $prefijo) {
            if ($ruta === $prefijo || str_starts_with($ruta, $prefijo)) {
                return $next($request);
            }
        }

        if ($request->method() === 'GET') {
            return Response::redirect('/testigos');
        }

        return Response::error('Tu usuario es de testigo y no puede usar el panel administrativo.', 403);
    }
}
