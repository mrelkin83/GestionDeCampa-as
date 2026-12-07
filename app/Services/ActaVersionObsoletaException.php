<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Se intento validar una version del acta que ya no es la vigente de su mesa y cargo. */
final class ActaVersionObsoletaException extends RuntimeException
{
}
