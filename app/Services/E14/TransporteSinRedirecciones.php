<?php

declare(strict_types=1);

namespace App\Services\E14;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Decorador PSR-18 que convierte cualquier 3xx en un error. El SDK de
 * Anthropic sigue las redirecciones por su cuenta (y a un host distinto la
 * conexion ya no iria fijada a la IP validada), asi que se cortan aqui.
 */
final class TransporteSinRedirecciones implements ClientInterface
{
    public function __construct(private readonly ClientInterface $interno)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $respuesta = $this->interno->sendRequest($request);
        $estado = $respuesta->getStatusCode();

        if ($estado >= 300 && $estado < 400) {
            $respuesta->getBody()->close();

            throw new RedireccionBloqueadaException(
                'El proveedor respondio con una redireccion (' . $estado . '); no se sigue. Revisa la URL base.'
            );
        }

        return $respuesta;
    }
}
