<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Una ruta registrada: metodos HTTP, patron de URI, accion y middleware.
 *
 * El patron admite parametros entre llaves ({id}, {qrToken}) y los expone
 * como parametros de ruta en la peticion.
 */
final class Route
{
    private string $regex;

    /** @var list<string> */
    private array $paramNames = [];

    /** @var list<string> */
    private array $middleware = [];

    /**
     * @param list<string> $methods
     * @param callable|array{0: class-string, 1: string} $action
     */
    public function __construct(
        private readonly array $methods,
        private readonly string $uri,
        private readonly mixed $action
    ) {
        $this->regex = $this->compile($uri);
    }

    private function compile(string $uri): string
    {
        $pattern = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)(\?)?\}/',
            function (array $matches): string {
                $this->paramNames[] = $matches[1];

                // Un parametro no puede contener '/': asi '/puestos/cercanos'
                // nunca se confunde con '/puestos/{id}' por accidente.
                return isset($matches[2]) ? '(?:/([^/]+))?' : '([^/]+)';
            },
            $uri
        );

        $pattern = str_replace('/(?:/', '(?:/', (string) $pattern);

        return '#^' . $pattern . '$#u';
    }

    /** @return array<string, string>|null null si la URI no coincide */
    public function match(string $method, string $path): ?array
    {
        if (!in_array($method, $this->methods, true)) {
            return null;
        }

        if (preg_match($this->regex, $path, $matches) !== 1) {
            return null;
        }

        array_shift($matches);
        $params = [];

        foreach ($this->paramNames as $index => $name) {
            if (isset($matches[$index]) && $matches[$index] !== '') {
                $params[$name] = $matches[$index];
            }
        }

        return $params;
    }

    /** Coincide la URI aunque no el metodo: permite responder 405 en lugar de 404. */
    public function matchesPath(string $path): bool
    {
        return preg_match($this->regex, $path) === 1;
    }

    public function middleware(string ...$names): self
    {
        foreach ($names as $name) {
            $this->middleware[] = $name;
        }

        return $this;
    }

    /** @param list<string> $names */
    public function prependMiddleware(array $names): self
    {
        $this->middleware = array_merge($names, $this->middleware);

        return $this;
    }

    /** @return list<string> */
    public function middlewareList(): array
    {
        return array_values(array_unique($this->middleware));
    }

    /** @return list<string> */
    public function methods(): array
    {
        return $this->methods;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function action(): mixed
    {
        return $this->action;
    }
}
