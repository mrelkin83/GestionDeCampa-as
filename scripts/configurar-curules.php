<?php

declare(strict_types=1);

/**
 * Asigna las curules de los concejos y de la asamblea de una eleccion desde un CSV.
 *
 *   php scripts/configurar-curules.php --simular                 # muestra que cambiaria, sin escribir
 *   php scripts/configurar-curules.php                           # aplica a la eleccion activa
 *   php scripts/configurar-curules.php --eleccion=3 --archivo=otro.csv
 *
 * Opciones:
 *   --archivo=RUTA   CSV (por defecto database/seeds/data/curules_arauca.csv)
 *   --eleccion=ID    eleccion a configurar (por defecto, la activa)
 *   --simular        solo informa; no escribe nada
 *   --help           esta ayuda
 *
 * Por cada fila busca el cargo de tipo concejo del municipio (por codigo DANE) o el de asamblea del
 * departamento, y le pone `curules` y tipo_eleccion = 'corporacion'. Es idempotente: si el cargo ya
 * tiene esos valores no cambia nada. Informa los cargos que no encuentra y los cargos de concejo o
 * asamblea de la eleccion que quedan sin curules. Cada cambio queda en la auditoria
 * (cargo.curules_configuradas). Si municipios.poblacion tiene dato, avisa (sin bloquear) cuando el
 * numero de concejales no coincide con la tabla de la Ley 136 de 1994.
 * Codigo de salida: 0 bien, 1 error de archivo/eleccion o filas invalidas, 2 uso incorrecto.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$o = getopt('', ['archivo:', 'eleccion:', 'simular', 'help']);

if (isset($o['help'])) {
    preg_match('/\/\*\*(.*?)\*\//s', (string) file_get_contents(__FILE__), $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(0);
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();
App\Core\App::boot($base);

$opciones = ['simular' => isset($o['simular'])];

foreach (['archivo', 'eleccion'] as $clave) {
    if (isset($o[$clave])) {
        $opciones[$clave] = is_string($o[$clave]) ? $o[$clave] : '';
    }
}

exit((new App\Services\Electoral\ConfiguradorCurulesCli())->ejecutar(
    $opciones,
    $base . '/database/seeds/data/curules_arauca.csv',
    static function (string $linea): void {
        fwrite(STDOUT, $linea . "\n");
    },
    static function (string $linea): void {
        fwrite(STDERR, $linea . "\n");
    }
));
