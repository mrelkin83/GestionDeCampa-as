<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Error con codigo HTTP explicito. Permite a cualquier capa (controlador,
 * servicio, modelo) cortar la peticion con el estado correcto sin tener
 * que construir ni devolver una Response a mano.
 */
final class HttpException extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        string $message,
        private readonly int $statusCode = 500,
        private readonly array $headers = []
    ) {
        parent::__construct($message, $statusCode);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
