<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Resultado de leer una foto de E-14.
 *
 * $resultado es la salida estructurada completa del modelo (encabezado,
 * corporacion, totales, resultados[], enmendaduras, firmas_jurados,
 * legibilidad, observaciones); es null cuando la lectura fue rechazada.
 */
final class LecturaE14
{
    /**
     * @param array<string, mixed>|null $resultado
     */
    public function __construct(
        public readonly ?array $resultado,
        public readonly bool $rechazada = false,
        public readonly int $tokensEntrada = 0,
        public readonly int $tokensSalida = 0,
        public readonly float $costoUsd = 0.0,
        public readonly int $duracionMs = 0,
        public readonly ?string $modeloRespuesta = null,
        public readonly ?string $motivoRechazo = null
    ) {
    }

    /** @param array<string, mixed> $resultado */
    public static function completada(array $resultado, int $tokensEntrada = 0, int $tokensSalida = 0, float $costoUsd = 0.0, int $duracionMs = 0, ?string $modelo = null): self
    {
        return new self($resultado, false, $tokensEntrada, $tokensSalida, $costoUsd, $duracionMs, $modelo);
    }

    public static function rechazada(?string $motivo = null, int $tokensEntrada = 0, int $tokensSalida = 0, float $costoUsd = 0.0, int $duracionMs = 0): self
    {
        return new self(null, true, $tokensEntrada, $tokensSalida, $costoUsd, $duracionMs, null, $motivo);
    }
}
