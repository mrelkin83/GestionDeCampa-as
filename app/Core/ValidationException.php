<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Error de validacion. El manejador global la traduce a una respuesta 422
 * con el cuerpo {success:false, message, errors} que el frontend ya sabe
 * interpretar para pintar los errores por campo.
 */
final class ValidationException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'Datos de validacion incorrectos'
    ) {
        parent::__construct($message, 422);
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}
