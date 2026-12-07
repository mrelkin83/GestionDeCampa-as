<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Error al configurar o consultar un proveedor de IA. El mensaje esta en
 * espanol y es seguro de mostrar (nunca incluye la clave). `estado` es el
 * codigo HTTP sugerido para la API.
 */
final class ProveedorIaException extends RuntimeException
{
    public function __construct(string $message, public readonly int $estado = 422, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
