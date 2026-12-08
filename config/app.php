<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Configuracion general de la aplicacion.
 *
 * Todo lo sensible (credenciales, claves) viene del archivo .env, que no
 * se versiona. Aqui solo hay valores por omision seguros.
 */
return [
    'name' => Env::get('APP_NAME', 'Plataforma Electoral'),

    'env' => Env::get('APP_ENV', 'production'),

    // Por omision false: si el .env falta o esta mal escrito, la
    // aplicacion arranca en modo seguro y no filtra trazas de error.
    'debug' => (bool) Env::get('APP_DEBUG', false),

    'url' => Env::get('APP_URL', 'http://localhost:8000'),

    'timezone' => Env::get('APP_TIMEZONE', 'America/Bogota'),

    'locale' => Env::get('APP_LOCALE', 'es'),

    'key' => Env::get('APP_KEY', ''),

    /**
     * Directorio donde se guardan las fotos de las actas. Por omision es
     * storage/uploads/actas (una ruta relativa se toma desde la raiz del
     * proyecto). En produccion conviene apuntarlo FUERA del docroot con
     * ACTAS_PATH. Las fotos nunca se sirven como archivos estaticos: salen
     * por el endpoint autenticado de evidencias.
     */
    'actas_path' => Env::get('ACTAS_PATH', 'storage/uploads/actas'),

    /**
     * Proxies de confianza. Solo si la IP del cliente coincide con uno de
     * estos se acepta la cabecera X-Forwarded-For; de lo contrario
     * cualquiera podria falsificar su IP en el registro de auditoria.
     */
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) Env::get('TRUSTED_PROXIES', '')))
    )),

    /** Nombres cortos de middleware que se pueden usar en las rutas. */
    'middleware' => [
        'auth' => App\Middleware\Authenticate::class,
        'active' => App\Middleware\EnsureUserIsActive::class,
        'role' => App\Middleware\CheckRole::class,
        'permission' => App\Middleware\CheckPermission::class,
        'campana' => App\Middleware\CheckCampanaAccess::class,
        'throttle' => App\Middleware\ThrottleRequests::class,
        'throttle.login' => App\Middleware\ThrottleLogin::class,
        'cors' => App\Middleware\Cors::class,
        // Interfaz web: sesion con cookie y token de formulario.
        'web.auth' => App\Middleware\WebAuthenticate::class,
        'csrf' => App\Middleware\VerifyCsrfToken::class,
        // Cierra el panel web a quien es solo testigo (se le lleva a /testigos).
        'web.panel' => App\Middleware\WebPanelAccess::class,
    ],
];
