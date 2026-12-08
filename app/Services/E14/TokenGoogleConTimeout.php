<?php

declare(strict_types=1);

namespace App\Services\E14;

use Google\Auth\FetchAuthTokenInterface;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Decorador de credenciales de Google: el SDK de Vertex pide el token OAuth sin pasar un manejador
 * HTTP y el cliente por omision de google/auth no tiene limite de tiempo; si el servidor de tokens se
 * colgara, el lector se colgaria hasta que caduque la reserva del trabajo. Aqui la peticion del token
 * va con timeout, sin redirecciones y sin proxy.
 */
final class TokenGoogleConTimeout implements FetchAuthTokenInterface
{
    public function __construct(
        private readonly FetchAuthTokenInterface $interno,
        private readonly float $timeout = 20.0
    ) {
    }

    public function fetchAuthToken(?callable $httpHandler = null)
    {
        $manejador = $httpHandler ?? HttpHandlerFactory::build(new GuzzleClient([
            'timeout' => $this->timeout,
            'connect_timeout' => 10,
            'allow_redirects' => false,
        ]));

        return $this->interno->fetchAuthToken($manejador);
    }

    public function getCacheKey()
    {
        return $this->interno->getCacheKey();
    }

    public function getLastReceivedToken()
    {
        return $this->interno->getLastReceivedToken();
    }
}
