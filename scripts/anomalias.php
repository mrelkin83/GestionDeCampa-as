<?php

declare(strict_types=1);

/**
 * Deteccion de anomalias y conciliacion de resultados (Fase K).
 *
 *   php scripts/anomalias.php --recalcular-todo            # todos los cargos con actas
 *   php scripts/anomalias.php --recalcular-todo --cargo=ID # un solo cargo
 *
 * Es la pasada completa: carga las actas vigentes de cada cargo, aplica las reglas
 * deterministas (sin IA), concilia las fuentes de cada mesa y guarda el resultado en
 * `anomalias` y `conciliacion_mesas`. Idempotente (por huella): ejecutarlo dos veces no
 * duplica nada. Son indicios para revision humana; no cambia ningun resultado.
 *
 * Tambien es la pasada periodica de respaldo del trabajo en cola (por si se perdio un
 * encolado o se importo un E-14 oficial). Cron recomendado, cada 5 minutos:
 *   *\/5 * * * * www-data php /var/www/plataforma/scripts/anomalias.php --recalcular-todo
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

$opciones = getopt('', ['recalcular-todo', 'cargo::', 'ayuda']);

if (!array_key_exists('recalcular-todo', $opciones) || array_key_exists('ayuda', $opciones)) {
    fwrite(STDOUT, "Uso: php scripts/anomalias.php --recalcular-todo [--cargo=ID]\n");
    exit(array_key_exists('ayuda', $opciones) ? 0 : 64);
}

$cargo = isset($opciones['cargo']) && is_string($opciones['cargo']) && ctype_digit($opciones['cargo']) ? (int) $opciones['cargo'] : null;

if (isset($opciones['cargo']) && $cargo === null) {
    fwrite(STDERR, "--cargo debe ser un id numerico.\n");
    exit(64);
}

$inicio = microtime(true);

try {
    $resultado = (new App\Services\Anomalias\AnomaliasService())->recalcularTodo(
        $cargo,
        static function (string $linea): void {
            fwrite(STDOUT, '  ' . $linea . "\n");
        }
    );
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, sprintf(
    "Listo en %.2f s: %d cargo(s), %d mesas evaluadas, %d anomalías nuevas, %d actualizadas, %d eliminadas, %d alertas de acta.\n",
    microtime(true) - $inicio,
    $resultado['cargos'],
    $resultado['mesas'],
    $resultado['nuevas'],
    $resultado['actualizadas'],
    $resultado['eliminadas'],
    $resultado['alertas']
));
exit(0);
