<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Se lanza cuando findOrFail() no encuentra el registro. El manejador de
 * errores la traduce a una respuesta 404 con el mismo cuerpo JSON que
 * devolvia Laravel, para no romper al frontend.
 */
final class ModelNotFoundException extends RuntimeException
{
    public function __construct(
        private readonly string $modelClass,
        private readonly int|string $identifier
    ) {
        $short = substr($modelClass, (int) strrpos($modelClass, '\\') + 1);

        parent::__construct("No se encontro {$short} con identificador {$identifier}.", 404);
    }

    public function modelClass(): string
    {
        return $this->modelClass;
    }

    public function identifier(): int|string
    {
        return $this->identifier;
    }
}
