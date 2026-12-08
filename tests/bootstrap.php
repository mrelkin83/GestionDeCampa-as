<?php

declare(strict_types=1);

/**
 * Arranque comun de las suites. Se incluye ANTES de cargar el autoloader y
 * de App::boot().
 *
 * Activa el modo pruebas: App\Core\Env redirige la conexion por defecto a
 * DB_TEST_DATABASE (por defecto `gestion_campanas_test`, con DB_TEST_HOST,
 * _PORT, _USERNAME y _PASSWORD y respaldo en los DB_* normales) y se niega
 * a continuar si el nombre de esa base no termina en `_test`.
 *
 * Prepare la base con:  php scripts/preparar-bd-pruebas.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!defined('APP_TESTING')) {
    define('APP_TESTING', true);
}

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

/**
 * Un testigo con sesion web no entra al panel: se le redirige a /testigos
 * (302 con Location exacta). Las rutas de API siguen respondiendo 403.
 */
function redirigeATestigos(\App\Core\Response $respuesta): bool
{
    return $respuesta->status() === 302 && ($respuesta->headers()['Location'] ?? '') === '/testigos';
}
