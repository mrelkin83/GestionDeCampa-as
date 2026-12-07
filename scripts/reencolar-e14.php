<?php

declare(strict_types=1);

/**
 * Reencola las lecturas de E-14 cuyo trabajo se perdio.
 *
 *   php scripts/reencolar-e14.php                  # fotos con mas de 10 minutos sin lectura
 *   php scripts/reencolar-e14.php --minutos=15     # otra antiguedad
 *   php scripts/reencolar-e14.php --limite=500     # tope por pasada (por omision 200)
 *
 * El encolado de storeActa se hace DESPUES del commit; si falla ahi (cola
 * caida, corte), la foto queda guardada pero nunca se lee. Este script las
 * encuentra: evidencias con mas de N minutos sin lectura completada,
 * rechazada ni fallida y que no tienen ya un trabajo en la cola 'ia'.
 * Respeta el interruptor ANTHROPIC_E14_HABILITADA y el presupuesto diario,
 * y es idempotente: correrlo dos veces seguidas no duplica trabajos.
 *
 * Para el dia D, desde cron cada 5 minutos (en la tabla de cron: minuto
 * "asterisco barra 5", resto asteriscos), por ejemplo:
 *
 *   cd /ruta/del/proyecto && php scripts/reencolar-e14.php >> storage/logs/reencolar-e14.log 2>&1
 *
 */

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

App\Core\App::boot($base);

$opciones = getopt('', ['minutos::', 'limite::']);
$minutos = max(0, (int) ($opciones['minutos'] ?? 10));
$limite = max(1, (int) ($opciones['limite'] ?? 200));

$servicio = new App\Services\E14\LecturaActaService();

if (!$servicio->habilitada()) {
    fwrite(STDOUT, App\Core\Dates::nowString() . "  Lectura de E-14 deshabilitada: no se reencola nada.\n");
    exit(0);
}

if ($servicio->presupuestoSuperado()) {
    fwrite(STDOUT, App\Core\Dates::nowString() . "  Presupuesto diario superado: no se reencola nada.\n");
    exit(0);
}

$encoladas = $servicio->reencolarPerdidas($minutos, $limite);

fwrite(STDOUT, App\Core\Dates::nowString() . "  {$encoladas} lecturas reencoladas.\n");
exit(0);
