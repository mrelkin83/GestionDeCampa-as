<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Closure;

/**
 * Comprueba el token contra falsificacion de peticiones en los
 * formularios de la interfaz web.
 *
 * Solo aplica a los metodos que cambian estado. La API no pasa por aqui:
 * se autentica con token portador en una cabecera, que el navegador no
 * envia solo, y por tanto no es falsificable de la misma manera.
 */
final class VerifyCsrfToken implements Middleware
{
    private const SEGUROS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        Session::iniciar();

        if (in_array($request->method(), self::SEGUROS, true)) {
            return $next($request);
        }

        $token = $request->input('_token');
        $token = is_string($token) ? $token : $request->header('X-CSRF-Token');

        if (!Session::tokenValido(is_string($token) ? $token : null)) {
            Session::flash('error', 'El formulario caduco. Intentalo de nuevo.');

            return Response::redirect($request->header('Referer') ?? '/');
        }

        return $next($request);
    }
}
