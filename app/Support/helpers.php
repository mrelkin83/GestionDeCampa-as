<?php

declare(strict_types=1);

/**
 * Funciones de ayuda globales.
 *
 * Son deliberadamente pocas y se limitan a dar acceso comodo a la
 * configuracion, las vistas y las rutas del proyecto. Toda la logica vive
 * en las clases de App\Core.
 */

use App\Core\App;
use App\Core\Config;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Response;
use App\Core\View;

if (!function_exists('config')) {
    /** Lee configuracion por notacion de puntos: config('app.debug'). */
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('base_path')) {
    function base_path(string $relative = ''): string
    {
        return App::instance()->basePath($relative);
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $relative = ''): string
    {
        return App::instance()->storagePath($relative);
    }
}

if (!function_exists('view')) {
    /** @param array<string, mixed> $data */
    function view(string $template, array $data = []): Response
    {
        return Response::html(View::render($template, $data));
    }
}

if (!function_exists('asset')) {
    /**
     * URL de un recurso estatico con sello de version, para que el
     * navegador no sirva CSS o JS viejos tras un despliegue.
     */
    function asset(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $file = App::instance()->basePath(ltrim($path, '/'));
        $version = is_file($file) ? (string) filemtime($file) : '1';

        return $path . '?v=' . $version;
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('now')) {
    function now(): DateTimeImmutable
    {
        return Dates::now();
    }
}

if (!function_exists('e')) {
    /** Escapa texto para HTML. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('money')) {
    /** Formatea un monto en pesos colombianos. */
    function money(mixed $value): string
    {
        return '$' . number_format((float) $value, 0, ',', '.');
    }
}
