<?php

declare(strict_types=1);

namespace App\Services\E14;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/** El proveedor respondio con una redireccion (3xx): no se sigue (SSRF y fuga de la clave). */
final class RedireccionBloqueadaException extends RuntimeException implements ClientExceptionInterface
{
}
