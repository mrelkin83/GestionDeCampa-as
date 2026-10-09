<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Cabeceras CORS para clientes de otro origen (la PWA de testigos si se
 * sirve en un dominio aparte).
 *
 * Solo se responde con Access-Control-Allow-Origin cuando el origen esta
 * en la lista blanca: nunca se refleja un origen arbitrario ni se usa '*'
 * con credenciales.
 */
final class Cors implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $origin = $request->header('origin');
        /** @var list<string> $allowed */
        $allowed = (array) Config::get('cors.allowed_origins', []);

        $headers = [];

        if ($origin !== null && in_array($origin, $allowed, true)) {
            $headers['Access-Control-Allow-Origin'] = $origin;
            // Vary: el mismo recurso responde distinto segun el origen, y
            // sin esto una cache intermedia serviria la cabecera del
            // origen equivocado.
            $headers['Vary'] = 'Origin';

            if ((bool) Config::get('cors.supports_credentials', false)) {
                $headers['Access-Control-Allow-Credentials'] = 'true';
            }
        }

        // Preflight: se responde sin ejecutar la ruta.
        if ($request->isMethod('OPTIONS')) {
            $headers['Access-Control-Allow-Methods'] = implode(', ', (array) Config::get('cors.allowed_methods', []));
            $headers['Access-Control-Allow-Headers'] = implode(', ', (array) Config::get('cors.allowed_headers', []));
            $headers['Access-Control-Max-Age'] = (string) Config::get('cors.max_age', 3600);

            return Response::make('', 204)->withHeaders($headers);
        }

        $exposed = (array) Config::get('cors.exposed_headers', []);

        if ($exposed !== [] && isset($headers['Access-Control-Allow-Origin'])) {
            $headers['Access-Control-Expose-Headers'] = implode(', ', $exposed);
        }

        return $next($request)->withHeaders($headers);
    }
}
