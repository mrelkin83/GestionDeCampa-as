<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Autenticacion por token portador.
 */
return [
    'model' => App\Models\User::class,

    /**
     * Vida del token en horas. Pasado ese plazo el token deja de servir y
     * hay que volver a iniciar sesion. 0 significa sin caducidad (no
     * recomendado: un token filtrado valdria para siempre).
     */
    'token_lifetime_hours' => (int) Env::get('TOKEN_LIFETIME_HOURS', 24),

    /** Intentos de login por identidad+IP y ventana en minutos; techo por IP. */
    'login_throttle' => [
        'attempts' => (int) Env::get('LOGIN_MAX_ATTEMPTS', 5),
        'minutes' => (int) Env::get('LOGIN_DECAY_MINUTES', 1),
        // Techo por IP sola (CGNAT: muchos testigos comparten IP el dia D).
        'max_por_ip' => (int) Env::get('LOGIN_MAX_POR_IP', 300),
    ],

    'password' => [
        'min_length' => 8,
    ],
];
