<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\App;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Limita la frecuencia de peticiones: 'throttle:5,1' son 5 intentos por
 * minuto. Protege el login contra fuerza bruta, que es para lo que ya se
 * usaba antes de la migracion.
 *
 * El contador vive en archivos bajo storage/cache en lugar de Redis, para
 * no exigir un servicio extra. El acceso va con bloqueo exclusivo, de
 * modo que varias peticiones simultaneas no pierdan incrementos.
 */
final class ThrottleRequests implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $maxAttempts = (int) ($parameters[0] ?? 60);
        $decayMinutes = (int) ($parameters[1] ?? 1);
        $decaySeconds = max(1, $decayMinutes * 60);

        $key = $this->resolveKey($request);
        $file = $this->cacheFile($key);

        [$hits, $resetAt] = $this->incrementHits($file, $decaySeconds);
        $remaining = $maxAttempts - $hits;

        if ($remaining < 0) {
            $retryAfter = max(1, $resetAt - time());

            return Response::json([
                'success' => false,
                'message' => 'Demasiados intentos. Intente de nuevo en ' . $retryAfter . ' segundos.',
            ], 429)->withHeaders([
                'Retry-After' => (string) $retryAfter,
                'X-RateLimit-Limit' => (string) $maxAttempts,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        $response = $next($request);

        return $response->withHeaders([
            'X-RateLimit-Limit' => (string) $maxAttempts,
            'X-RateLimit-Remaining' => (string) $remaining,
        ]);
    }

    /**
     * La clave combina ruta e identidad del cliente. Se usa el usuario
     * autenticado si existe y, si no, la IP: asi un limite por IP no
     * castiga a toda una oficina que comparte salida a internet mas de lo
     * necesario, y el login (sin usuario aun) sigue limitado por IP.
     */
    private function resolveKey(Request $request): string
    {
        $identity = $request->user()?->getKey() ?? $request->ip();

        return hash('sha256', $request->method() . '|' . $request->path() . '|' . $identity);
    }

    public static function cacheFile(string $key): string
    {
        $dir = App::instance()->storagePath('cache/throttle');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . '/' . $key . '.json';
    }

    /**
     * Incrementa el contador de la ventana vigente y devuelve
     * [intentos, momento de expiracion].
     *
     * @return array{0: int, 1: int}
     */
    public static function incrementHits(string $file, int $decaySeconds): array
    {
        $handle = @fopen($file, 'c+');

        if ($handle === false) {
            // Sin cache no se puede contar. Se deja pasar la peticion en
            // lugar de bloquear el sistema por un problema de disco; el
            // limitador es una defensa, no la unica.
            return [1, time() + $decaySeconds];
        }

        try {
            flock($handle, LOCK_EX);

            $contents = (string) stream_get_contents($handle);
            $data = json_decode($contents, true);
            $now = time();

            if (!is_array($data) || !isset($data['reset_at']) || (int) $data['reset_at'] <= $now) {
                $data = ['hits' => 0, 'reset_at' => $now + $decaySeconds];
            }

            $data['hits'] = (int) $data['hits'] + 1;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data));
            fflush($handle);

            return [(int) $data['hits'], (int) $data['reset_at']];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
