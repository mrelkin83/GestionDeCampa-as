<?php

declare(strict_types=1);

/**
 * Regenera las fotos del banco de pruebas de E-14 (tests/fixtures/e14/gob-40-*.png)
 * a partir de los PDF oficiales de Arauca 2023 en datos/e14_2023/ (fuera de git).
 *
 *   php scripts/generar-banco-e14.php [--datos=ruta/a/e14]
 *
 * Por cada gob-40-MUN-ZONA-PUESTO-MESA.esperado.json busca la copia de
 * divulgacion (DELEGADOS) del acta de Gobernacion y extrae su imagen.
 */

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->register();

use App\Services\Simulacro\ActaPdfImagen;

$opciones = getopt('', ['datos::']);
$datos = is_string($opciones['datos'] ?? null) ? $opciones['datos'] : $base . '/datos/e14_2023/e14';
$fixtures = $base . '/tests/fixtures/e14';

if (!is_dir($datos . '/divulgacion/GOB')) {
    fwrite(STDERR, "No encuentro {$datos}/divulgacion/GOB. Descomprime e14.zip en datos/e14_2023/.\n");
    exit(1);
}

$ok = 0;
$fallos = 0;

foreach (glob($fixtures . '/gob-40-*.esperado.json') ?: [] as $esperado) {
    $id = basename($esperado, '.esperado.json');

    if (preg_match('/^gob-40-(\d{3})-(\d{2})-(\d{2})-(\d{3})$/', $id, $m) !== 1) {
        fwrite(STDERR, "Id no reconocido: {$id}\n");
        $fallos++;
        continue;
    }

    [, $mun, $zona, $puesto, $mesa] = $m;
    $pdf = sprintf('%s/divulgacion/GOB/%s/%s/%s/E14_GOB_X_40_%s_0%s_%s_%s_X_XXX.pdf', $datos, $mun, $zona, $puesto, $mun, $zona, $puesto, $mesa);
    $imagen = ActaPdfImagen::extraer($pdf);

    if ($imagen === null) {
        fwrite(STDERR, "{$id}: " . (ActaPdfImagen::$ultimoMotivo ?? 'sin imagen') . "\n");
        $fallos++;
        continue;
    }

    $extension = $imagen['mime'] === 'image/jpeg' ? 'jpg' : 'png';
    file_put_contents("{$fixtures}/{$id}.{$extension}", $imagen['binario']);
    $ok++;
}

echo "Fotos generadas: {$ok}, fallos: {$fallos}\n";
exit($fallos > 0 ? 1 : 0);
