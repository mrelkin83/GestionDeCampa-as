<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Models\TestigoPerfil;
use Closure;

/**
 * Limitador de fuerza bruta del login ('throttle.login').
 *
 * Aplica dos limites:
 *  - por IDENTIDAD + IP (correo o cedula que se intenta + IP): corta la
 *    adivinacion de claves de una cuenta (auth.login_throttle.attempts por
 *    auth.login_throttle.minutes);
 *  - por IP sola, con un techo alto (auth.login_throttle.max_por_ip): frena
 *    barridos de muchas cuentas sin castigar a quien comparte IP. Los
 *    operadores moviles usan CGNAT y cientos de testigos salen por la misma
 *    IP publica el dia D, por lo que un limite bajo por IP los bloquearia
 *    entre si.
 *
 * Un login exitoso llama a limpiarIdentidad() y reinicia el contador de esa
 * identidad.
 */
final class ThrottleLogin implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $maxIdentidad = max(1, (int) Config::get('auth.login_throttle.attempts', 5));
        $minutos = max(1, (int) Config::get('auth.login_throttle.minutes', 1));
        $maxIp = max(1, (int) Config::get('auth.login_throttle.max_por_ip', 300));
        $segundos = $minutos * 60;

        [$hitsIp, $resetIp] = ThrottleRequests::incrementHits(
            ThrottleRequests::cacheFile(hash('sha256', 'login-ip|' . $request->ip())),
            $segundos
        );

        if ($hitsIp > $maxIp) {
            return $this->bloqueado($resetIp, $maxIp);
        }

        [$hits, $reset] = ThrottleRequests::incrementHits(
            ThrottleRequests::cacheFile(self::claveIdentidad($request)),
            $segundos
        );
        $restantes = $maxIdentidad - $hits;

        if ($restantes < 0) {
            return $this->bloqueado($reset, $maxIdentidad);
        }

        return $next($request)->withHeaders([
            'X-RateLimit-Limit' => (string) $maxIdentidad,
            'X-RateLimit-Remaining' => (string) $restantes,
        ]);
    }

    /** Reinicia el contador de la identidad (se llama tras un login correcto). */
    public static function limpiarIdentidad(Request $request): void
    {
        @unlink(ThrottleRequests::cacheFile(self::claveIdentidad($request)));
    }

    private static function claveIdentidad(Request $request): string
    {
        $correo = strtolower(trim((string) $request->input('email', '')));
        $cedula = TestigoPerfil::normalizarCedula((string) $request->input('cedula', ''));

        $identidad = $correo !== '' ? 'email:' . $correo : ($cedula !== '' ? 'cedula:' . $cedula : 'anonimo');

        return hash('sha256', 'login|' . $request->path() . '|' . $identidad . '|' . $request->ip());
    }

    private function bloqueado(int $resetAt, int $limite): Response
    {
        $retryAfter = max(1, $resetAt - time());

        return Response::json([
            'success' => false,
            'message' => 'Demasiados intentos. Intente de nuevo en ' . $retryAfter . ' segundos.',
        ], 429)->withHeaders([
            'Retry-After' => (string) $retryAfter,
            'X-RateLimit-Limit' => (string) $limite,
            'X-RateLimit-Remaining' => '0',
        ]);
    }
}
