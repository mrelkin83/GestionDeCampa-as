<?php

declare(strict_types=1);

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Configura el proveedor de IA (y su respaldo) desde la consola, sin pasar por Ajustes > IA.
 * Idempotente por nombre de proveedor: repetirlo no duplica nada.
 *
 *   IA_API_KEY=... php scripts/configurar-ia.php --nombre=Proveedor --base-url=https://api.ejemplo.com \
 *       --modelo=claude-sonnet-5-5 --respaldo-modelo=claude-opus-5-5 --activar
 *   php scripts/configurar-ia.php --listar
 *
 * Opciones:
 *   --nombre=N                 nombre del proveedor (clave de idempotencia)
 *   --base-url=URL             URL base https (obligatoria al crear)
 *   --formato=anthropic|openai (por defecto anthropic al crear)
 *   --modelo=M                 modelo (por defecto claude-sonnet-5-5 al crear)
 *   --activar                  lo deja como proveedor activo
 *   --respaldo-modelo=M        crea/actualiza "<nombre> (respaldo M)" con la misma URL y clave, y lo fija
 *                              como respaldo con prioridad 1 (formato anthropic)
 *   --precio-entrada=X --precio-salida=Y                      USD por millon de tokens (modelo principal)
 *   --precio-respaldo-entrada=X --precio-respaldo-salida=Y    ídem para el modelo de respaldo
 *   --listar                   muestra los proveedores (id, nombre, modelo, activo, prioridad, ultimos 4)
 *   --stdin                    lee la clave de la entrada estandar si no hay IA_API_KEY y no hay terminal
 *
 * La clave NUNCA se pasa por argumento: se lee de la variable de entorno IA_API_KEY; si no esta y hay
 * terminal, se pide (sin eco en Linux); si no hay terminal, solo se lee de stdin con --stdin. Si el
 * proveedor ya existe y no se da clave, se conserva la guardada. Requiere APP_KEY en el .env. No hace
 * llamadas a la API de IA.
 */

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

App\Core\App::boot($base);

use App\Core\Cifrado;
use App\Services\ConfiguradorIaCli;
use App\Services\PreciosIaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;

function salir(string $mensaje, int $codigo = 1): never
{
    fwrite(STDERR, $mensaje . "\n");
    exit($codigo);
}

$o = ['activar' => false];
$listar = false;
$usarStdin = false;
$numericas = ['precio-entrada', 'precio-salida', 'precio-respaldo-entrada', 'precio-respaldo-salida'];
$textuales = ['nombre', 'base-url', 'formato', 'modelo', 'respaldo-modelo'];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--activar') {
        $o['activar'] = true;
    } elseif ($arg === '--listar') {
        $listar = true;
    } elseif ($arg === '--stdin') {
        $usarStdin = true;
    } elseif ($arg === '--ayuda' || $arg === '-h' || $arg === '--help') {
        $fuente = (string) file_get_contents(__FILE__);
        preg_match('#/\*\*\n(.*?)\n \*/#s', $fuente, $m);
        echo preg_replace('#^ \* ?#m', '', (string) ($m[1] ?? '')) . "\n";
        exit(0);
    } elseif (preg_match('/^--([a-z-]+)=(.*)$/s', $arg, $m) === 1 && in_array($m[1], [...$textuales, ...$numericas], true)) {
        if (in_array($m[1], $numericas, true)) {
            if (!is_numeric($m[2])) {
                salir("--{$m[1]} debe ser un numero.");
            }

            $o[str_replace('-', '_', $m[1])] = (float) $m[2];
        } else {
            $o[str_replace('-', '_', $m[1])] = $m[2];
        }
    } else {
        // No se imprime el argumento: podria ser una clave puesta por error.
        salir('Opcion no reconocida (use --ayuda). La clave de API no se pasa por argumento: use IA_API_KEY.');
    }
}

$servicio = new ConfiguradorIaCli(new ProveedorIaService(), new PreciosIaService());

if ($listar) {
    echo implode("\n", $servicio->listar()) . "\n";
    exit(0);
}

if (trim((string) ($o['nombre'] ?? '')) === '') {
    salir('Falta --nombre (use --ayuda).');
}

// Clave: IA_API_KEY > terminal (pregunta) > stdin con --stdin.
$clave = getenv('IA_API_KEY');
$clave = $clave === false ? '' : trim($clave);

if ($clave === '') {
    $esTerminal = function_exists('stream_isatty') && stream_isatty(STDIN);

    if ($esTerminal) {
        $sinEco = DIRECTORY_SEPARATOR === '/' && shell_exec('stty -echo 2>/dev/null; echo ok') !== null;
        fwrite(STDERR, 'Clave de API (Enter = conservar la guardada): ');
        $linea = fgets(STDIN);

        if ($sinEco) {
            shell_exec('stty echo 2>/dev/null');
            fwrite(STDERR, "\n");
        }

        $clave = $linea === false ? '' : trim($linea);
    } elseif ($usarStdin) {
        $linea = fgets(STDIN);
        $clave = $linea === false ? '' : trim($linea);
    }
}

if ($clave !== '' && !Cifrado::disponible()) {
    salir('ERROR: falta APP_KEY en el .env: es necesaria para guardar la clave de API cifrada. Ejecute scripts/setup.sh o genere una.');
}

try {
    foreach ($servicio->aplicar($o, $clave === '' ? null : $clave) as $linea) {
        echo $linea . "\n";
    }
} catch (ProveedorIaException $e) {
    salir('ERROR: ' . $e->getMessage());
}
