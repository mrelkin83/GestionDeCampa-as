<?php

declare(strict_types=1);

/**
 * Valida el motor electoral contra los casos de referencia de tests/fixtures/electoral/*.json.
 *
 *   php scripts/validar-motor-electoral.php           informe legible
 *   php scripts/validar-motor-electoral.php --json    informe en JSON
 *   php scripts/validar-motor-electoral.php --dir=RUTA  otro directorio de casos
 *
 * Codigo de salida 1 si algun caso falla. No necesita BD.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->register();

use App\Services\Electoral\HuellaElectoral;
use App\Services\Electoral\ReglasElectorales;
use App\Services\Electoral\ValidadorMotorElectoral;

$json = in_array('--json', $argv, true);
$dir = $base . '/tests/fixtures/electoral';
foreach ($argv as $a) {
    if (str_starts_with($a, '--dir=')) {
        $dir = substr($a, 6);
    }
}

$validador = new ValidadorMotorElectoral();
$casos = $validador->cargarDirectorio($dir);
$informes = [];
foreach ($casos as $caso) {
    try {
        $informes[] = $validador->ejecutar($caso);
    } catch (Throwable $e) {
        $informes[] = ['id' => (string) ($caso['id'] ?? '?'), 'tipo' => (string) ($caso['tipo'] ?? ''), 'fuente' => '', 'ok' => false, 'diferencias' => ['Excepcion: ' . $e->getMessage()], 'hash_resultado' => '', 'version_reglas' => ''];
    }
}
$fallidos = count(array_filter($informes, static fn (array $i) => !$i['ok']));
$vigente = ReglasElectorales::vigente();

if ($json) {
    echo json_encode([
        'version_motor' => HuellaElectoral::VERSION_MOTOR, 'version_reglas' => $vigente->version(),
        'total' => count($informes), 'fallidos' => $fallidos, 'casos' => $informes,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
} else {
    echo 'Motor ' . HuellaElectoral::VERSION_MOTOR . ' | reglas ' . $vigente->version() . " | casos: " . count($informes) . "\n";
    foreach ($informes as $i) {
        printf("%-6s %-26s %-10s %s\n", $i['ok'] ? 'OK' : 'FALLA', $i['id'], $i['tipo'], substr($i['hash_resultado'], 0, 12));
        foreach ($i['diferencias'] as $d) {
            echo "         - {$d}\n";
        }
    }
    echo str_repeat('-', 60) . "\nRESULTADO: " . (count($informes) - $fallidos) . " correctos, {$fallidos} fallidos\n";
}
exit($fallidos === 0 ? 0 : 1);
