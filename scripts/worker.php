<?php

declare(strict_types=1);

/**
 * Proceso trabajador de la cola.
 *
 *   php scripts/worker.php                      # cola 'mensajes', en bucle
 *   php scripts/worker.php --cola=default       # otra cola
 *   php scripts/worker.php --una-pasada         # un lote y termina (cron)
 *   php scripts/worker.php --lote=50            # trabajos por pasada
 *   php scripts/worker.php --cola=ia            # lectura de E-14 con IA (varios procesos)
 *
 * Sustituye al demonio de colas de Laravel y al de bull. En un hosting
 * sin procesos persistentes, '--una-pasada' desde cron cada minuto da el
 * mismo resultado con un minuto de latencia.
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

$opciones = getopt('', ['cola::', 'lote::', 'una-pasada', 'espera::']);

$cola = is_string($opciones['cola'] ?? null) ? $opciones['cola'] : App\Services\ComunicacionService::COLA_MENSAJES;
$lote = max(1, (int) ($opciones['lote'] ?? 100));
$espera = max(1, (int) ($opciones['espera'] ?? 3));
$unaPasada = array_key_exists('una-pasada', $opciones);

$worker = new App\Core\Worker();

// Señales de parada: se termina el trabajo en curso antes de salir, para
// no dejar un mensaje a medio enviar.
$seguir = true;

if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);

    foreach ([SIGTERM, SIGINT] as $senal) {
        pcntl_signal($senal, static function () use (&$seguir): void {
            $seguir = false;
            fwrite(STDOUT, "\nParada solicitada: se termina el trabajo en curso.\n");
        });
    }
}

fwrite(STDOUT, "Trabajador en la cola '{$cola}'" . ($unaPasada ? ' (una pasada)' : '') . ".\n");

do {
    $hechos = $worker->trabajar($cola, $lote);

    if ($hechos > 0) {
        fwrite(STDOUT, App\Core\Dates::nowString() . "  {$hechos} trabajos procesados\n");
    }

    if ($unaPasada || !$seguir) {
        break;
    }

    // Sin trabajo pendiente se espera; con trabajo se sigue de inmediato.
    if ($hechos === 0) {
        sleep($espera);
    }
} while ($seguir);

fwrite(STDOUT, "Trabajador detenido.\n");
exit(0);
