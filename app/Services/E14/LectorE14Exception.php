<?php

declare(strict_types=1);

namespace App\Services\E14;

use RuntimeException;
use Throwable;

/**
 * Fallo al leer un E-14. $reintentable distingue los errores transitorios
 * (429, 5xx, red), que el Worker debe reintentar, de los definitivos
 * (clave invalida, imagen rechazada por la API), que no tiene sentido repetir.
 */
final class LectorE14Exception extends RuntimeException
{
    public function __construct(string $mensaje, public readonly bool $reintentable = true, ?Throwable $previo = null)
    {
        parent::__construct($mensaje, 0, $previo);
    }
}
