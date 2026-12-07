<?php

declare(strict_types=1);

/**
 * Plataforma de Gestion de Campanas Electorales
 * Punto de entrada unico de la aplicacion (front controller).
 *
 * Todas las peticiones que no correspondan a un archivo existente llegan
 * aqui por la reescritura de .htaccess. Este archivo no contiene logica:
 * carga el autoloader, arranca el nucleo y le entrega la peticion.
 */

// Modo mantenimiento: si existe storage/mantenimiento.flag se responde 503
// sin arrancar la aplicacion (ni tocar la base de datos). Cada linea del
// archivo es una IP que si puede entrar (p. ej. la de quien despliega).
// Se gestiona con: php scripts/mantenimiento.php on|off [ip...]
$banderaMantenimiento = __DIR__ . '/storage/mantenimiento.flag';

if (PHP_SAPI !== 'cli' && is_file($banderaMantenimiento)) {
    $permitidas = array_filter(array_map('trim', file($banderaMantenimiento, FILE_IGNORE_NEW_LINES) ?: []));
    $ipCliente = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if (!in_array($ipCliente, $permitidas, true)) {
        $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        http_response_code(503);
        header('Retry-After: 120');
        header('Cache-Control: no-store');

        if (str_starts_with($ruta, '/api/') || $ruta === '/api') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Sistema en mantenimiento. Intente de nuevo en unos minutos.',
            ], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>Mantenimiento</title></head>'
                . '<body style="font-family:system-ui,sans-serif;display:flex;min-height:100vh;margin:0;align-items:center;justify-content:center;background:#f3f4f6;color:#1f2937">'
                . '<main style="text-align:center;padding:1.5rem"><h1 style="font-size:1.5rem">Sistema en mantenimiento</h1>'
                . '<p>Estamos actualizando la plataforma. Vuelva a intentarlo en unos minutos.</p></main></body></html>';
        }

        exit;
    }
}

// Composer es opcional: solo aporta librerias puntuales (dompdf,
// PhpSpreadsheet) para la generacion de reportes. El codigo propio se
// carga con el autoloader del proyecto, de modo que la aplicacion
// funciona aunque vendor/ no exista.
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
}

require __DIR__ . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', __DIR__ . '/app')
    ->addFile(__DIR__ . '/app/Support/helpers.php')
    ->register();

App\Core\App::boot(__DIR__)->run();
