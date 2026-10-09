<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

/**
 * Grupo de rutas en construccion. Permite la sintaxis encadenada
 * $router->prefix('auth')->middleware('auth')->group(fn ($r) => ...),
 * igual que se declaraban las rutas con Laravel.
 */
final class PendingGroup
{
    /** @param array{prefix?: string, middleware?: list<string>|string} $attributes */
    public function __construct(
        private readonly Router $router,
        private array $attributes = []
    ) {
    }

    public function prefix(string $prefix): self
    {
        $this->attributes['prefix'] = $prefix;

        return $this;
    }

    /** @param list<string>|string $middleware */
    public function middleware(array|string $middleware): self
    {
        $existing = $this->attributes['middleware'] ?? [];
        $existing = is_array($existing) ? $existing : [$existing];
        $incoming = is_array($middleware) ? $middleware : [$middleware];

        $this->attributes['middleware'] = array_merge($existing, $incoming);

        return $this;
    }

    public function group(Closure $callback): void
    {
        $this->router->group($this->attributes, $callback);
    }
}
