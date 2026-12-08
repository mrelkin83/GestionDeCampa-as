<?php

declare(strict_types=1);

/**
 * Distribucion de calidad (ok / aviso / mala) de un banco de fotos de E-14, con el MISMO analizador que usa el
 * servidor (App\Services\E14\CalidadFotoActa). No llama a la IA ni cuesta nada.
 *
 *   php scripts/calidad-banco-fotos.php [--directorio=tests/fixtures/e14-ciego] [--json] [--detalle]
 *
 * Sirve para calibrar los umbrales (config/calidad_foto.php): un banco de escaneos limpios no debe dar 'mala', y las
 * fotos de celular buenas tampoco. Si el nombre sigue <original>__<celular>__<condicion>.jpg (o el de
 * scripts/degradar-banco-e14.php, <original>__sintetico__<condicion>.jpg) agrupa tambien por condicion.
 * --detalle lista las fotos 'aviso' y 'mala' con sus motivos y metricas.
 */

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

use App\Services\E14\CalidadFotoActa;

$o = getopt('', ['directorio::', 'json', 'detalle']);
$directorio = rtrim((string) ($o['directorio'] ?? $base . '/tests/fixtures/e14-ciego'), '/' . chr(92));

if (!is_dir($directorio)) {
    fwrite(STDERR, "No existe el directorio: {$directorio}\n");
    exit(1);
}

$fotos = [];

foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
    foreach (glob($directorio . '/*.' . $extension) ?: [] as $f) {
        $fotos[] = $f;
    }
}

sort($fotos);

if ($fotos === []) {
    fwrite(STDERR, "No hay fotos en {$directorio}.\n");
    exit(1);
}

$analizador = new CalidadFotoActa();
$niveles = ['ok' => 0, 'aviso' => 0, 'mala' => 0, 'sin_analisis' => 0];
$motivos = [];
$porCondicion = [];
$detalle = [];
$inicio = microtime(true);

foreach ($fotos as $foto) {
    $r = $analizador->evaluar((string) file_get_contents($foto));
    $partes = explode('__', pathinfo($foto, PATHINFO_FILENAME));
    $condicion = count($partes) === 3 ? $partes[2] : 'sin_condicion';

    if ($r === null) {
        ++$niveles['sin_analisis'];
        $porCondicion[$condicion]['sin_analisis'] = ($porCondicion[$condicion]['sin_analisis'] ?? 0) + 1;
        continue;
    }

    ++$niveles[$r['nivel']];
    $porCondicion[$condicion][$r['nivel']] = ($porCondicion[$condicion][$r['nivel']] ?? 0) + 1;

    foreach ($r['motivos'] as $m) {
        $clave = $m . '/' . $r['nivel'];
        $motivos[$clave] = ($motivos[$clave] ?? 0) + 1;
    }

    if ($r['nivel'] !== 'ok') {
        $detalle[] = ['foto' => basename($foto), 'nivel' => $r['nivel'], 'motivos' => $r['motivos'], 'metricas' => $r['metricas']];
    }
}

$total = count($fotos);
$ms = (microtime(true) - $inicio) * 1000 / $total;
ksort($motivos);
ksort($porCondicion);

if (isset($o['json'])) {
    fwrite(STDOUT, json_encode([
        'directorio' => $directorio, 'fotos' => $total, 'niveles' => $niveles, 'motivos' => $motivos,
        'por_condicion' => $porCondicion, 'ms_por_foto' => round($ms), 'detalle' => $detalle,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
    exit(0);
}

fwrite(STDOUT, sprintf("%s: %d fotos, %.0f ms por foto\n", $directorio, $total, $ms));

foreach ($niveles as $nivel => $n) {
    if ($n > 0 || $nivel !== 'sin_analisis') {
        fwrite(STDOUT, sprintf("  %-13s %4d  (%5.1f %%)\n", $nivel, $n, 100 * $n / $total));
    }
}

if ($motivos !== []) {
    fwrite(STDOUT, "Motivos (motivo/nivel):\n");

    foreach ($motivos as $clave => $n) {
        fwrite(STDOUT, sprintf("  %-26s %d\n", $clave, $n));
    }
}

if (count($porCondicion) > 1 || !isset($porCondicion['sin_condicion'])) {
    fwrite(STDOUT, "Por condicion:\n");

    foreach ($porCondicion as $condicion => $cuenta) {
        fwrite(STDOUT, sprintf("  %-14s ok %d, aviso %d, mala %d\n", $condicion, $cuenta['ok'] ?? 0, $cuenta['aviso'] ?? 0, $cuenta['mala'] ?? 0));
    }
}

if (isset($o['detalle'])) {
    foreach ($detalle as $d) {
        fwrite(STDOUT, sprintf("  %-5s %s | %s | %s\n", $d['nivel'], $d['foto'], implode(',', $d['motivos']), json_encode($d['metricas'])));
    }
}
