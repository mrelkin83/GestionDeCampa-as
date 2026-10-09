<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * CORS.
 *
 * Al unificar todo en un solo proyecto PHP, el frontend se sirve desde el
 * mismo origen que la API y CORS deja de ser necesario para el uso normal.
 * La lista queda vacia por omision y solo se rellena si hay un cliente
 * externo legitimo (por ejemplo la PWA servida en otro dominio).
 *
 * Nunca usar '*' junto con credenciales: el navegador lo rechaza y, peor,
 * invita a abrir la API a cualquier origen.
 */
return [
    'allowed_origins' => array_values(array_filter(
        array_map('trim', explode(',', (string) Env::get('CORS_ALLOWED_ORIGINS', '')))
    )),

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'X-Requested-With'],

    'exposed_headers' => ['Content-Disposition'],

    'supports_credentials' => false,

    'max_age' => 3600,
];
