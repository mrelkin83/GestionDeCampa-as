<?php

declare(strict_types=1);

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Verifica que el .env sea apto para PRODUCCION, sin imprimir valores (solo nombre de variable,
 * OK/AVISO/ERROR y el motivo).
 *
 *   php scripts/verificar-env-produccion.php              # el .env del proyecto
 *   php scripts/verificar-env-produccion.php --env=RUTA   # otro archivo
 *
 * Codigo de salida: 0 sin errores (los avisos no lo cambian), 1 si hay algun ERROR o no se
 * puede leer el archivo. La logica vive en App\Support\VerificadorEnvProduccion.
 */

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\Env;
use App\Support\VerificadorEnvProduccion;

$ruta = $base . '/.env';

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--env=')) {
        $ruta = substr($arg, 6);
    } elseif ($arg === '--ayuda' || $arg === '-h' || $arg === '--help') {
        echo "Uso: php scripts/verificar-env-produccion.php [--env=RUTA]\n";
        exit(0);
    } else {
        fwrite(STDERR, "Opcion desconocida: {$arg}\n");
        exit(1);
    }
}

if (!is_file($ruta) || !is_readable($ruta)) {
    fwrite(STDERR, "ERROR: no se puede leer el archivo de entorno indicado.\n");
    exit(1);
}

$resultados = (new VerificadorEnvProduccion($base))->verificar(Env::leerArchivo($ruta));

echo "Verificacion del .env de produccion\n";
echo VerificadorEnvProduccion::formatear($resultados);

$errores = count(array_filter($resultados, static fn (array $x): bool => $x['nivel'] === VerificadorEnvProduccion::ERROR));
$avisos = count(array_filter($resultados, static fn (array $x): bool => $x['nivel'] === VerificadorEnvProduccion::AVISO));

echo "Resultado: {$errores} error(es), {$avisos} aviso(s)\n";
exit($errores > 0 ? 1 : 0);
