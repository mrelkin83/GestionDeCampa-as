<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Env;

/**
 * Apoyo del flujo SSE del preconteo: contiene el costo de un endpoint publico.
 *
 * - Cupos: como maximo N conexiones simultaneas por instancia, con un archivo
 *   de bloqueo por cupo (flock). El sistema operativo libera el bloqueo si el
 *   proceso muere, asi que no hay contadores que se queden pegados.
 * - Instantanea compartida: los resultados se calculan una vez cada pocos
 *   segundos y se comparten por archivo, de modo que N clientes no hacen N
 *   consultas a la base de datos cada 3 s. Escritura atomica (tmp + rename).
 */
final class PreconteoStreamSupport
{
    public static function maxClientes(): int
    {
        return max(1, (int) Env::get('PRECONTEO_STREAM_MAX_CLIENTES', '25'));
    }

    public static function duracionMaxima(): int
    {
        return max(10, (int) Env::get('PRECONTEO_STREAM_DURACION', '120'));
    }

    public static function ttlInstantanea(): int
    {
        return max(1, (int) Env::get('PRECONTEO_STREAM_TTL', '3'));
    }

    private static function directorio(): string
    {
        $dir = App::instance()->storagePath('cache/preconteo-stream');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * Toma un cupo de conexion. Devuelve el manejador (hay que conservarlo
     * mientras dure la conexion y pasarlo a liberarCupo) o null si no hay cupo.
     *
     * @return resource|null
     */
    public static function tomarCupo(?int $max = null)
    {
        $max ??= self::maxClientes();
        $dir = self::directorio();

        for ($i = 0; $i < $max; ++$i) {
            $h = @fopen($dir . '/cupo-' . $i . '.lock', 'c');

            if ($h === false) {
                continue;
            }

            if (flock($h, LOCK_EX | LOCK_NB)) {
                return $h;
            }

            fclose($h);
        }

        return null;
    }

    /** @param resource|null $cupo */
    public static function liberarCupo($cupo): void
    {
        if (is_resource($cupo)) {
            flock($cupo, LOCK_UN);
            fclose($cupo);
        }
    }

    /**
     * Devuelve la instantanea cacheada de la clave si tiene menos de $ttl
     * segundos; si no, la recalcula con $calcular y la guarda de forma atomica.
     *
     * @param callable(): array<string, mixed> $calcular
     * @return array<string, mixed>
     */
    public static function instantanea(string $clave, callable $calcular, ?int $ttl = null, ?int $ahora = null): array
    {
        $ttl ??= self::ttlInstantanea();
        $ahora ??= time();
        $archivo = self::directorio() . '/snap-' . hash('sha256', $clave) . '.json';

        if (is_file($archivo) && $ahora - (int) @filemtime($archivo) < $ttl) {
            $crudo = @file_get_contents($archivo);
            $datos = is_string($crudo) ? json_decode($crudo, true) : null;

            if (is_array($datos)) {
                return $datos;
            }
        }

        $datos = $calcular();
        $tmp = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, (string) json_encode($datos, JSON_UNESCAPED_UNICODE)) !== false) {
            if (!@rename($tmp, $archivo)) {
                // Windows no sobrescribe con rename si el destino esta abierto.
                @copy($tmp, $archivo);
                @unlink($tmp);
            }

            @touch($archivo, $ahora);
        }

        return $datos;
    }
}
