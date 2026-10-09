<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Resultado de pedirle a un proveedor que envie un mensaje.
 *
 * Un fallo no es una excepcion: el mensaje queda marcado como fallido con
 * su motivo y el envio masivo sigue con los demas.
 */
final class ResultadoEnvio
{
    /** @param array<string, mixed> $metadata */
    private function __construct(
        public readonly bool $correcto,
        public readonly ?string $idExterno = null,
        public readonly float $costo = 0.0,
        public readonly ?string $error = null,
        public readonly array $metadata = []
    ) {
    }

    /** @param array<string, mixed> $metadata */
    public static function exito(string $idExterno, float $costo = 0.0, array $metadata = []): self
    {
        return new self(true, $idExterno, $costo, null, $metadata);
    }

    /** @param array<string, mixed> $metadata */
    public static function fallo(string $error, array $metadata = []): self
    {
        return new self(false, null, 0.0, $error, $metadata);
    }
}
