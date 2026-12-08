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
 * Claude en la nube de terceros (respaldo o principal), sin URL base: el host sale de la region.
 *   AWS_ACCESS_KEY_ID=... AWS_SECRET_ACCESS_KEY=... php scripts/configurar-ia.php --nombre="Claude en Bedrock"  *       --formato=bedrock --region=us-east-1 --modelo=anthropic.claude-sonnet-5-5 --respaldo
 *   GOOGLE_APPLICATION_CREDENTIALS=/ruta/cuenta-servicio.json php scripts/configurar-ia.php --nombre="Claude en Vertex"  *       --formato=vertex --proyecto=mi-proyecto --region=global --modelo=claude-sonnet-5-5 --respaldo
 *
 * Opciones:
 *   --nombre=N                 nombre del proveedor (clave de idempotencia)
 *   --base-url=URL             URL base https (obligatoria al crear)
 *   --formato=anthropic|openai|bedrock|vertex (por defecto anthropic al crear)
 *   --region=R                 bedrock: region de AWS (us-east-1); vertex: region de Google Cloud (global, us-east5)
 *   --proyecto=P               vertex: id del proyecto de Google Cloud (por defecto, el project_id del JSON)
 *   --endpoint=mantle|runtime  bedrock: endpoint (mantle por defecto: Messages API nativa; runtime: InvokeModel)
 *   --respaldo                 (bedrock/vertex) lo deja en la cadena de respaldo; con --prioridad=N en ese lugar,
 *                              si no, conserva su lugar o va al final de la cadena
 *   --modelo=M                 modelo (por defecto claude-sonnet-5-5 al crear)
 *   --activar                  lo deja como proveedor activo
 *   --respaldo-modelo=M        crea/actualiza "<nombre> (respaldo M)" con la misma URL y clave, y lo fija
 *                              como respaldo con prioridad 1 (formato anthropic)
 *   --precio-entrada=X --precio-salida=Y                      USD por millon de tokens (modelo principal)
 *   --precio-respaldo-entrada=X --precio-respaldo-salida=Y    ídem para el modelo de respaldo
 *   --listar                   muestra los proveedores (id, nombre, modelo, activo, prioridad, ultimos 4)
 *   --stdin                    lee la clave de la entrada estandar si no hay IA_API_KEY y no hay terminal
 *
 * Credenciales de la nube (NUNCA por argumento): bedrock lee AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY y, si son
 * temporales, AWS_SESSION_TOKEN; vertex lee GOOGLE_APPLICATION_CREDENTIALS (ruta del JSON de la cuenta de
 * servicio: el script lee el archivo y guarda su contenido CIFRADO, no la ruta). Sin credenciales y con el
 * proveedor ya creado se conservan las guardadas. Ver docs/PROVEEDORES-IA-DIA-D.md.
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
$numericas = ['precio-entrada', 'precio-salida', 'precio-respaldo-entrada', 'precio-respaldo-salida', 'prioridad'];
$textuales = ['nombre', 'base-url', 'formato', 'modelo', 'respaldo-modelo', 'region', 'proyecto', 'endpoint'];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--activar') {
        $o['activar'] = true;
    } elseif ($arg === '--respaldo') {
        $o['respaldo'] = true;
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

$formatoNube = (string) ($o['formato'] ?? $servicio->formatoDe((string) $o['nombre']) ?? '');
$esNube = in_array($formatoNube, ['bedrock', 'vertex'], true);

// Clave: IA_API_KEY > terminal (pregunta) > stdin con --stdin. Bedrock y Vertex no usan clave de API.
$clave = getenv('IA_API_KEY');
$clave = $clave === false || $esNube ? '' : trim($clave);

if ($clave === '' && !$esNube) {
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

// Credenciales de la nube: solo de variables de entorno (nunca por argumento) y solo las del formato elegido.
$secretos = [];

if ($formatoNube === 'bedrock') {
    foreach (['aws_access_key_id' => 'AWS_ACCESS_KEY_ID', 'aws_secret_access_key' => 'AWS_SECRET_ACCESS_KEY', 'aws_session_token' => 'AWS_SESSION_TOKEN'] as $campo => $variable) {
        $valor = getenv($variable);

        if (is_string($valor) && trim($valor) !== '') {
            $secretos[$campo] = trim($valor);
        }
    }
} elseif ($formatoNube === 'vertex') {
    $ruta = getenv('GOOGLE_APPLICATION_CREDENTIALS');

    if (is_string($ruta) && trim($ruta) !== '') {
        $ruta = trim($ruta);

        if (!is_file($ruta) || !is_readable($ruta) || filesize($ruta) > 20000) {
            // No se imprime el contenido: solo que la ruta no sirve.
            salir('ERROR: GOOGLE_APPLICATION_CREDENTIALS no apunta a un archivo JSON legible (maximo 20 KB).');
        }

        $secretos['cuenta_servicio_json'] = (string) file_get_contents($ruta);
    }
}

if (($clave !== '' || $secretos !== []) && !Cifrado::disponible()) {
    salir('ERROR: falta APP_KEY en el .env: es necesaria para guardar la clave de API cifrada. Ejecute scripts/setup.sh o genere una.');
}

try {
    foreach ($servicio->aplicar($o, $clave === '' ? null : $clave, $secretos) as $linea) {
        echo $linea . "\n";
    }
} catch (ProveedorIaException $e) {
    salir('ERROR: ' . $e->getMessage());
}
