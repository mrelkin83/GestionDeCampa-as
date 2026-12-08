<?php

declare(strict_types=1);

namespace App\Services\E14;

use Closure;

/**
 * Lector que NO llama a ninguna API: devuelve la lectura REAL guardada antes por
 * scripts/leer-e14-lote.php (<dir>/<ruta relativa del PDF>.lectura.json).
 *
 * $resolver recibe ($imagen, $contexto) y devuelve la ruta relativa del PDF de
 * divulgacion de esa mesa (o null si no la conoce). Si no hay lectura guardada,
 * o la guardada fue un error, lanza LectorE14Exception (no reintentable): la mesa
 * queda "sin lectura IA"; nunca se inventa una lectura.
 *
 * Los candidate_id guardados son los que el modelo devolvio sin conocer los de la
 * campana; se reasignan por POSICION (i-esima fila guardada -> i-esimo candidato del
 * contexto). Los votos, totales y demas campos son los leidos, sin cambios.
 */
final class ReplayLectorE14 implements LectorE14
{
    public int $llamadas = 0;

    /** @var list<string> rutas relativas con lectura real devuelta */
    public array $conLectura = [];

    /** @var list<string> rutas relativas (o '?') sin lectura guardada utilizable */
    public array $sinLectura = [];

    private readonly Closure $resolver;

    public function __construct(private readonly string $dir, callable $resolver)
    {
        $this->resolver = Closure::fromCallable($resolver);
    }

    public function modelo(): string
    {
        return 'replay-e14';
    }

    public function leer(string $imagenBinaria, string $mime, array $contexto): LecturaE14
    {
        ++$this->llamadas;
        $ruta = ($this->resolver)($imagenBinaria, $contexto);
        $datos = is_string($ruta) && $ruta !== '' ? self::cargar(rtrim($this->dir, '/\\') . '/' . $ruta . '.lectura.json') : null;

        if ($datos === null) {
            $this->sinLectura[] = is_string($ruta) && $ruta !== '' ? $ruta : '?';

            throw new LectorE14Exception('Sin lectura IA guardada para esta mesa.', false);
        }

        $this->conLectura[] = (string) $ruta;
        $t = (array) ($datos['tokens'] ?? []);
        $entrada = (int) ($t['entrada'] ?? 0);
        $salida = (int) ($t['salida'] ?? 0);
        $cacheC = (int) ($t['cache_creacion'] ?? 0);
        $cacheL = (int) ($t['cache_lectura'] ?? 0);
        $costo = (float) ($datos['costo_usd'] ?? 0);
        $ms = (int) ($datos['duracion_ms'] ?? 0);
        $desconocido = (bool) ($datos['costo_desconocido'] ?? false);

        if (($datos['estado'] ?? '') === 'rechazada') {
            return LecturaE14::rechazada((string) ($datos['motivo'] ?? 'rechazada'), $entrada, $salida, $costo, $ms, $desconocido, $cacheC, $cacheL);
        }

        return LecturaE14::completada(
            self::remapear((array) $datos['resultado'], $contexto), $entrada, $salida, $costo, $ms,
            isset($datos['modelo']) ? (string) $datos['modelo'] : null, $desconocido, $cacheC, $cacheL
        );
    }

    /** @return array<string, mixed>|null null si no existe, es invalido o fue un error */
    private static function cargar(string $archivo): ?array
    {
        $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;

        if (!is_array($d)) {
            return null;
        }

        $estado = (string) ($d['estado'] ?? '');

        if ($estado === 'rechazada') {
            return $d;
        }

        return $estado === 'ok' && is_array($d['resultado'] ?? null) ? $d : null;
    }

    /**
     * @param array<string, mixed> $resultado
     * @param array<string, mixed> $contexto
     * @return array<string, mixed>
     */
    private static function remapear(array $resultado, array $contexto): array
    {
        $ids = array_values(array_map(static fn (array $c): int => (int) $c['candidate_id'], (array) ($contexto['candidatos'] ?? [])));

        if ($ids === []) {
            return $resultado;
        }

        $filas = [];

        foreach (array_values((array) ($resultado['resultados'] ?? [])) as $i => $fila) {
            if (isset($ids[$i]) && is_array($fila)) {
                $filas[] = ['candidate_id' => $ids[$i]] + $fila;
            }
        }

        $resultado['resultados'] = $filas;

        return $resultado;
    }
}
