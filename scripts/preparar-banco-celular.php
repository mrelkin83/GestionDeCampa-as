<?php

declare(strict_types=1);

/**
 * Asocia cada foto de celular de un E-14 impreso con su .esperado.json del banco original.
 *
 *   php scripts/preparar-banco-celular.php [--directorio=tests/fixtures/e14-celular] [--banco=tests/fixtures/e14-ciego] [--forzar]
 *
 * Convencion de nombre de la foto:   <nombre-original>__<celular>__<condicion>.jpg
 *   ej.  alc-40-001-01-01-016__pixel7__sombra.jpg   (acta alc-40-001-01-01-016 del banco)
 * Acepta .jpg, .jpeg, .png y .webp. `<celular>` y `<condicion>` son libres (sin "__").
 *
 * Por cada foto copia <banco>/<nombre-original>.esperado.json a <directorio>/<mismo-nombre-de-la-foto>.esperado.json,
 * que es donde scripts/evaluar-e14.php busca el esperado (cambia la extension de la foto por .esperado.json).
 * Despues:  php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular --simulado   (sin costo)
 *
 * No toca las fotos. Con --forzar vuelve a copiar aunque el esperado ya exista. Sale con codigo 1 si alguna
 * foto no sigue la convencion o no tiene acta original en el banco (para corregir el nombre antes de evaluar).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = dirname(__DIR__);
$o = getopt('', ['directorio::', 'banco::', 'forzar']);
$directorio = rtrim((string) ($o['directorio'] ?? $base . '/tests/fixtures/e14-celular'), '/\\');
$banco = rtrim((string) ($o['banco'] ?? $base . '/tests/fixtures/e14-ciego'), '/\\');
$forzar = isset($o['forzar']);

foreach ([$directorio => 'de fotos', $banco => 'del banco original'] as $ruta => $que) {
    if (!is_dir($ruta)) {
        fwrite(STDERR, "No existe el directorio {$que}: {$ruta}\n");
        exit(1);
    }
}

$fotos = [];

foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
    foreach (glob($directorio . '/*.' . $extension) ?: [] as $f) {
        $fotos[] = $f;
    }
}

sort($fotos);

if ($fotos === []) {
    fwrite(STDERR, "No hay fotos en {$directorio}. Mira tests/fixtures/e14-celular/README.md.\n");
    exit(1);
}

$copiadas = 0;
$yaEstaban = 0;
$problemas = [];
$porCelular = [];
$porCondicion = [];

foreach ($fotos as $foto) {
    $nombre = pathinfo($foto, PATHINFO_FILENAME);
    $partes = explode('__', $nombre);

    if (count($partes) !== 3 || in_array('', $partes, true)) {
        $problemas[] = "{$nombre}: no sigue <original>__<celular>__<condicion>";
        continue;
    }

    [$original, $celular, $condicion] = $partes;
    $origenEsperado = $banco . '/' . $original . '.esperado.json';

    if (!is_file($origenEsperado)) {
        $problemas[] = "{$nombre}: no existe {$original}.esperado.json en el banco";
        continue;
    }

    $destino = $directorio . '/' . $nombre . '.esperado.json';

    if (is_file($destino) && !$forzar) {
        ++$yaEstaban;
    } elseif (copy($origenEsperado, $destino)) {
        ++$copiadas;
    } else {
        $problemas[] = "{$nombre}: no se pudo copiar el esperado";
        continue;
    }

    $porCelular[$celular] = ($porCelular[$celular] ?? 0) + 1;
    $porCondicion[$condicion] = ($porCondicion[$condicion] ?? 0) + 1;
}

fwrite(STDOUT, sprintf("%d fotos: %d esperados copiados, %d ya estaban, %d con problemas.\n", count($fotos), $copiadas, $yaEstaban, count($problemas)));
ksort($porCelular);
ksort($porCondicion);
fwrite(STDOUT, '  por celular:   ' . ($porCelular === [] ? '-' : implode(', ', array_map(static fn ($k, $v) => "{$k} {$v}", array_keys($porCelular), $porCelular))) . "\n");
fwrite(STDOUT, '  por condicion: ' . ($porCondicion === [] ? '-' : implode(', ', array_map(static fn ($k, $v) => "{$k} {$v}", array_keys($porCondicion), $porCondicion))) . "\n");

foreach ($problemas as $p) {
    fwrite(STDERR, "  PROBLEMA {$p}\n");
}

exit($problemas === [] ? 0 : 1);
