<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Resultado de leer una foto de E-14.
 *
 * $resultado es la salida estructurada completa del modelo (encabezado,
 * corporacion, totales, resultados[], enmendaduras, firmas_jurados,
 * legibilidad, observaciones); es null cuando la lectura fue rechazada.
 *
 * Fase D4: $costoDesconocido marca que no habia precio configurado para el
 * modelo (costoUsd es entonces una estimacion conservadora) y $origen dice que
 * proveedor y modelo la produjeron: ['proveedor_id', 'proveedor', 'modelo',
 * 'conmutada', 'intentos'] (lo pone la cadena de respaldo).
 *
 * $tokensCacheCreacion / $tokensCacheLectura: tokens de cache de prompt (no estan en
 * $tokensEntrada); el costo los incluye (1,25 x y 0,10 x el precio de entrada).
 */
final class LecturaE14
{
    /**
     * @param array<string, mixed>|null $resultado
     * @param array<string, mixed>|null $origen
     */
    public function __construct(
        public readonly ?array $resultado,
        public readonly bool $rechazada = false,
        public readonly int $tokensEntrada = 0,
        public readonly int $tokensSalida = 0,
        public readonly float $costoUsd = 0.0,
        public readonly int $duracionMs = 0,
        public readonly ?string $modeloRespuesta = null,
        public readonly ?string $motivoRechazo = null,
        public readonly bool $costoDesconocido = false,
        public readonly ?array $origen = null,
        public readonly int $tokensCacheCreacion = 0,
        public readonly int $tokensCacheLectura = 0
    ) {
    }

    /** @param array<string, mixed> $origen */
    public function conOrigen(array $origen): self
    {
        return new self(
            $this->resultado, $this->rechazada, $this->tokensEntrada, $this->tokensSalida, $this->costoUsd,
            $this->duracionMs, $this->modeloRespuesta, $this->motivoRechazo, $this->costoDesconocido, $origen,
            $this->tokensCacheCreacion, $this->tokensCacheLectura
        );
    }

    /** @param array<string, mixed> $resultado */
    public static function completada(array $resultado, int $tokensEntrada = 0, int $tokensSalida = 0, float $costoUsd = 0.0, int $duracionMs = 0, ?string $modelo = null, bool $costoDesconocido = false, int $tokensCacheCreacion = 0, int $tokensCacheLectura = 0): self
    {
        return new self($resultado, false, $tokensEntrada, $tokensSalida, $costoUsd, $duracionMs, $modelo, null, $costoDesconocido, null, $tokensCacheCreacion, $tokensCacheLectura);
    }

    public static function rechazada(?string $motivo = null, int $tokensEntrada = 0, int $tokensSalida = 0, float $costoUsd = 0.0, int $duracionMs = 0, bool $costoDesconocido = false, int $tokensCacheCreacion = 0, int $tokensCacheLectura = 0): self
    {
        return new self(null, true, $tokensEntrada, $tokensSalida, $costoUsd, $duracionMs, null, $motivo, $costoDesconocido, null, $tokensCacheCreacion, $tokensCacheLectura);
    }
}
