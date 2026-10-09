<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Conexiones a base de datos. Solo MySQL, que es el motor del proyecto.
 */
return [
    'default' => Env::get('DB_CONNECTION', 'mysql'),

    'connections' => [
        'mysql' => [
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) Env::get('DB_PORT', 3306),
            'database' => Env::get('DB_DATABASE', 'gestion_campanas'),
            'username' => Env::get('DB_USERNAME', 'root'),
            'password' => Env::get('DB_PASSWORD', ''),
            // utf8mb4 es obligatorio: los nombres colombianos llevan tildes
            // y la n con virgulilla, y utf8 "a secas" de MySQL los rompe.
            'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
            'collation' => Env::get('DB_COLLATION', 'utf8mb4_unicode_ci'),
        ],

        'testing' => [
            'host' => Env::get('DB_TEST_HOST', '127.0.0.1'),
            'port' => (int) Env::get('DB_TEST_PORT', 3306),
            'database' => Env::get('DB_TEST_DATABASE', 'gestion_campanas_test'),
            'username' => Env::get('DB_TEST_USERNAME', 'root'),
            'password' => Env::get('DB_TEST_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
    ],
];
