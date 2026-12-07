<?php

declare(strict_types=1);

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Activa o desactiva el modo mantenimiento.
 *
 *   php scripts/mantenimiento.php on [ip ...]   # activa; las IP listadas siguen entrando
 *   php scripts/mantenimiento.php off           # desactiva
 *   php scripts/mantenimiento.php estado        # informa
 *
 * Crea o borra storage/mantenimiento.flag. Mientras exista, index.php
 * responde 503 (con Retry-After) a todo el que no este en la lista de IP.
 * No necesita base de datos ni .env.
 */

$bandera = dirname(__DIR__) . '/storage/mantenimiento.flag';
$accion = $argv[1] ?? 'estado';

switch ($accion) {
    case 'on':
        $ips = [];

        foreach (array_slice($argv, 2) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                fwrite(STDERR, "IP no valida: {$ip}\n");
                exit(1);
            }

            $ips[] = $ip;
        }

        if (!is_dir(dirname($bandera))) {
            fwrite(STDERR, "No existe el directorio storage/.\n");
            exit(1);
        }

        if (file_put_contents($bandera, $ips === [] ? '' : implode("\n", $ips) . "\n") === false) {
            fwrite(STDERR, "No se pudo escribir {$bandera}.\n");
            exit(1);
        }

        // La bandera la lee PHP-FPM (www-data); que sea legible por todos.
        @chmod($bandera, 0644);

        fwrite(STDOUT, 'Mantenimiento ACTIVADO' . ($ips === [] ? '' : ' (acceso permitido a: ' . implode(', ', $ips) . ')') . ".\n");
        exit(0);

    case 'off':
        if (is_file($bandera) && !unlink($bandera)) {
            fwrite(STDERR, "No se pudo borrar {$bandera}.\n");
            exit(1);
        }

        fwrite(STDOUT, "Mantenimiento DESACTIVADO.\n");
        exit(0);

    case 'estado':
        if (is_file($bandera)) {
            $ips = array_filter(array_map('trim', file($bandera, FILE_IGNORE_NEW_LINES) ?: []));
            fwrite(STDOUT, 'Mantenimiento ACTIVADO' . ($ips === [] ? '' : ' (IP permitidas: ' . implode(', ', $ips) . ')') . ".\n");
        } else {
            fwrite(STDOUT, "Mantenimiento desactivado.\n");
        }

        exit(0);

    default:
        fwrite(STDERR, "Uso: php scripts/mantenimiento.php on [ip ...] | off | estado\n");
        exit(1);
}
