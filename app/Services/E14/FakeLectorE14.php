<?php

declare(strict_types=1);

namespace App\Services\E14;

use Closure;
use Throwable;

/**
 * Lector de pruebas: devuelve respuestas programadas y cuenta las llamadas.
 *
 * Cada elemento de la cola puede ser una LecturaE14, un arreglo con el
 * resultado estructurado, un Throwable (se lanza) o un Closure que recibe
 * ($imagen, $mime, $contexto) y devuelve alguno de los anteriores. Si la cola
 * se agota se repite la ultima respuesta.
 */
final class FakeLectorE14 implements LectorE14
{
    public int $llamadas = 0;

    /** @var array{0: string, 1: string, 2: array<string, mixed>}|null */
    public ?array $ultimaLlamada = null;

    /** @var list<mixed> */
    private array $respuestas;

    public function __construct(mixed ...$respuestas)
    {
        $this->respuestas = array_values($respuestas);
    }

    public function programar(mixed ...$respuestas): self
    {
        $this->respuestas = array_values($respuestas);

        return $this;
    }

    public function modelo(): string
    {
        return 'fake-e14';
    }

    public function leer(string $imagenBinaria, string $mime, array $contexto): LecturaE14
    {
        ++$this->llamadas;
        $this->ultimaLlamada = [$imagenBinaria, $mime, $contexto];

        if ($this->respuestas === []) {
            throw new LectorE14Exception('FakeLectorE14 sin respuestas programadas', false);
        }

        $respuesta = count($this->respuestas) > 1 ? array_shift($this->respuestas) : $this->respuestas[0];

        if ($respuesta instanceof Closure) {
            $respuesta = $respuesta($imagenBinaria, $mime, $contexto);
        }

        if ($respuesta instanceof Throwable) {
            throw $respuesta;
        }

        if ($respuesta instanceof LecturaE14) {
            return $respuesta;
        }

        return LecturaE14::completada((array) $respuesta, 1000, 500, 0.014, 10);
    }
}
