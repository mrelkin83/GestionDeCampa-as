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
