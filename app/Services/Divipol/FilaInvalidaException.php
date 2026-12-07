<?php

declare(strict_types=1);

namespace App\Services\Divipol;

use RuntimeException;

/**
 * Una fila del archivo no se puede importar. No aborta la importacion: se
 * cuenta como error de la entidad que la causa y se sigue con la siguiente.
 */
final class FilaInvalidaException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly string $entidad = 'puestos')
    {
        parent::__construct($mensaje);
    }
}
