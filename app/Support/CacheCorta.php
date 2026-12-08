<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\App;
use App\Core\Config;

/**
 * Cache de vida corta en archivos (storage/cache/corta) para consultas caras que
 * muchos clientes piden a la vez con el mismo resultado: p. ej. el flujo SSE del
 * preconteo, donde 200 tableros abiertos sobre el mismo ambito repetian la misma
 * consulta cada 3 s.
 *
 * - Un solo proceso recalcula cuando vence la entrada (candado no bloqueante); los
 *   demas sirven el valor anterior mientras tanto (no se forma una estampida).
 * - La escritura es atomica (archivo temporal + rename).
 * - Solo guarda valores serializables en JSON (arrays, numeros, cadenas, null).
 * - Con APP_ENV=testing no cachea: las pruebas ven siempre datos frescos.
 */
final class CacheCorta
{
    /**
     * @param callable():mixed $calcular
     */
    public static function recordar(string $clave, int $ttlSegundos, callable $calcular): mixed
    {
        if ($ttlSegundos <= 0 || Config::get('app.env') === 'testing') {
            return $calcular();
        }

        $dir = App::instance()->basePath('storage/cache/corta');

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return $calcular();
        }

        $archivo = $dir . '/' . sha1($clave) . '.json';
        $actual = self::leer($archivo);

        if ($actual !== null && (time() - $actual['t']) < $ttlSegundos) {
            return $actual['v'];
        }

        $candado = @fopen($archivo . '.lock', 'c');

        // Otro proceso ya recalcula: se sirve lo anterior (aunque este vencido) si existe.
        if ($candado !== false && !flock($candado, LOCK_EX | LOCK_NB)) {
            fclose($candado);

            if ($actual !== null) {
                return $actual['v'];
            }

            return $calcular();
        }

        try {
            // Otro pudo terminar entre la lectura y el candado.
            $reciente = self::leer($archivo);

            if ($reciente !== null && (time() - $reciente['t']) < $ttlSegundos) {
                return $reciente['v'];
            }

            $valor = $calcular();
            $tmp = $archivo . '.' . getmypid() . '.tmp';

            if (@file_put_contents($tmp, json_encode(['t' => time(), 'v' => $valor], JSON_UNESCAPED_UNICODE)) !== false) {
                @rename($tmp, $archivo);
            }

            return $valor;
        } finally {
            if (is_resource($candado)) {
                flock($candado, LOCK_UN);
                fclose($candado);
            }
        }
    }

    /** @return array{t: int, v: mixed}|null */
    private static function leer(string $archivo): ?array
    {
        $texto = @file_get_contents($archivo);

        if ($texto === false) {
            return null;
        }

        $datos = json_decode($texto, true);

        return is_array($datos) && isset($datos['t']) && array_key_exists('v', $datos) ? ['t' => (int) $datos['t'], 'v' => $datos['v']] : null;
    }
}
