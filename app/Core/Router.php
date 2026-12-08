<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use RuntimeException;

/**
 * Enrutador con grupos anidados y canalizacion de middleware.
 *
 * Reproduce la forma de declarar rutas que tenia el proyecto en Laravel
 * (prefijos, middleware por grupo y por ruta), de modo que routes/api.php
 * se lee practicamente igual que antes y el contrato de URLs del frontend
 * no cambia.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var list<array{prefix: string, middleware: list<string>}> */
    private array $groupStack = [];

    /** @var array<string, class-string> nombre corto => clase de middleware */
    private array $middlewareAliases = [];

    /**
     * Filtro central de rutas (modulos activables por instalacion): recibe la URI DECLARADA de la ruta y devuelve false
     * si esa ruta no debe existir. Una ruta filtrada se trata exactamente como si no estuviera registrada (404).
     */
    private ?Closure $filtroRutas = null;

    /** @param (Closure(string): bool)|null $filtro */
    public function filtrarRutas(?Closure $filtro): void
    {
        $this->filtroRutas = $filtro;
    }

    /** @param array<string, class-string> $aliases */
    public function registerMiddleware(array $aliases): void
    {
        foreach ($aliases as $name => $class) {
            $this->middlewareAliases[$name] = $class;
        }
    }

    // -----------------------------------------------------------------
    // Registro
    // -----------------------------------------------------------------

    public function get(string $uri, mixed $action): Route
    {
        return $this->addRoute(['GET', 'HEAD'], $uri, $action);
    }

    public function post(string $uri, mixed $action): Route
    {
        return $this->addRoute(['POST'], $uri, $action);
    }

    public function put(string $uri, mixed $action): Route
    {
        return $this->addRoute(['PUT'], $uri, $action);
    }

    public function patch(string $uri, mixed $action): Route
    {
        return $this->addRoute(['PATCH'], $uri, $action);
    }

    public function delete(string $uri, mixed $action): Route
    {
        return $this->addRoute(['DELETE'], $uri, $action);
    }

    /** @param list<string> $methods */
    public function match(array $methods, string $uri, mixed $action): Route
    {
        return $this->addRoute(array_map('strtoupper', $methods), $uri, $action);
    }

    public function any(string $uri, mixed $action): Route
    {
        return $this->addRoute(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], $uri, $action);
    }

    /** @param list<string> $methods */
    private function addRoute(array $methods, string $uri, mixed $action): Route
    {
        $prefix = '';
        $middleware = [];

        foreach ($this->groupStack as $group) {
            $prefix .= $group['prefix'];
            $middleware = array_merge($middleware, $group['middleware']);
        }

        $uri = rtrim($prefix, '/') . '/' . trim($uri, '/');
        $uri = '/' . trim($uri, '/');

        $route = new Route($methods, $uri, $action);
        $route->prependMiddleware($middleware);
        $this->routes[] = $route;

        return $route;
    }

    /**
     * Abre un grupo con prefijo y/o middleware heredados.
     *
     * @param array{prefix?: string, middleware?: list<string>|string} $attributes
     */
    public function group(array $attributes, Closure $callback): void
    {
        $prefix = isset($attributes['prefix']) ? '/' . trim((string) $attributes['prefix'], '/') : '';
        $middleware = $attributes['middleware'] ?? [];
        $middleware = is_array($middleware) ? $middleware : [$middleware];

        $this->groupStack[] = ['prefix' => $prefix, 'middleware' => array_values($middleware)];

        $callback($this);

        array_pop($this->groupStack);
    }

    public function prefix(string $prefix): PendingGroup
    {
        return new PendingGroup($this, ['prefix' => $prefix]);
    }

    /** @param list<string>|string $middleware */
    public function middleware(array|string $middleware): PendingGroup
    {
        return new PendingGroup($this, ['middleware' => $middleware]);
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    // -----------------------------------------------------------------
    // Despacho
    // -----------------------------------------------------------------

    public function dispatch(Request $request): Response
    {
        $path = $request->path();
        $method = $request->method();
        $pathMatched = false;
        $moduloApagado = false;

        foreach ($this->routes as $route) {
            if ($this->filtroRutas !== null && !($this->filtroRutas)($route->uri())) {
                // La ruta existe pero su modulo esta apagado: para este cliente no existe (404, nunca 405).
                if ($route->matchesPath($path)) {
                    $moduloApagado = true;
                }

                continue;
            }

            $params = $route->match($method, $path);

            if ($params === null) {
                if ($route->matchesPath($path)) {
                    $pathMatched = true;
                }

                continue;
            }

            $request->setRouteParams($params);

            return $this->runThroughMiddleware($route, $request);
        }

        // La URI existe pero no para este metodo: 405 es mas util que 404
        // para depurar un cliente mal escrito.
        if ($pathMatched && !$moduloApagado) {
            return Response::error('Metodo HTTP no permitido para esta ruta.', 405);
        }

        return Response::error('Ruta no encontrada.', 404);
    }

    private function runThroughMiddleware(Route $route, Request $request): Response
    {
        $pipeline = array_reverse($route->middlewareList());

        $next = function (Request $request) use ($route): Response {
            return $this->callAction($route, $request);
        };

        foreach ($pipeline as $definition) {
            $current = $next;

            $next = function (Request $request) use ($definition, $current): Response {
                [$name, $parameters] = $this->parseMiddleware($definition);

                if (!isset($this->middlewareAliases[$name])) {
                    throw new RuntimeException("Middleware no registrado: {$name}");
                }

                $class = $this->middlewareAliases[$name];
                /** @var Middleware $instance */
                $instance = new $class();

                return $instance->handle($request, $current, ...$parameters);
            };
        }

        return $next($request);
    }

    /** @return array{0: string, 1: list<string>} */
    private function parseMiddleware(string $definition): array
    {
        if (!str_contains($definition, ':')) {
            return [$definition, []];
        }

        [$name, $rest] = explode(':', $definition, 2);

        return [$name, array_map('trim', explode(',', $rest))];
    }

    private function callAction(Route $route, Request $request): Response
    {
        $action = $route->action();

        if ($action instanceof Closure) {
            $result = $action($request, ...array_values($request->routeParams()));

            return $this->toResponse($result);
        }

        if (is_array($action) && count($action) === 2) {
            [$class, $method] = $action;

            if (!class_exists($class)) {
                throw new RuntimeException("Controlador inexistente: {$class}");
            }

            $controller = new $class();

            if (!method_exists($controller, $method)) {
                throw new RuntimeException("Accion inexistente: {$class}::{$method}()");
            }

            $result = $controller->{$method}($request, ...array_values($request->routeParams()));

            return $this->toResponse($result);
        }

        throw new RuntimeException('Accion de ruta no valida para ' . $route->uri());
    }

    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if (is_array($result) || $result instanceof \JsonSerializable) {
            return Response::json($result);
        }

        if (is_string($result)) {
            return Response::html($result);
        }

        if ($result === null) {
            return Response::noContent();
        }

        return Response::json(['success' => true, 'data' => $result]);
    }
}
