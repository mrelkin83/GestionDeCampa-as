<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

/**
 * Contrato de un middleware: recibe la peticion y decide si la deja pasar
 * al siguiente eslabon ($next) o corta devolviendo su propia respuesta.
 */
interface Middleware
{
    /**
     * @param Closure(Request): Response $next
     * @param string ...$parameters parametros declarados tras ':' en la ruta
     */
    public function handle(Request $request, Closure $next, string ...$parameters): Response;
}
