<?php

declare(strict_types=1);

namespace App\Services\Divipol;

use RuntimeException;

/**
 * Una fila se omite a proposito (por ejemplo, un consulado): no es un error,
 * se cuenta como advertencia del tipo indicado.
 */
final class FilaOmitidaException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly string $tipo)
    {
        parent::__construct($mensaje);
    }
}
