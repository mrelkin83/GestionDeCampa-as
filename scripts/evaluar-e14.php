<?php

declare(strict_types=1);

/**
 * Banco de pruebas de la lectura de E-14 con IA.
 *
 *   php scripts/evaluar-e14.php --confirmar-costo           # lector real (Claude)
 *   php scripts/evaluar-e14.php --simulado                  # sin costo: "lee" el esperado.json
 *   php scripts/evaluar-e14.php --confirmar-costo --modelo=claude-sonnet-5-5 --esfuerzo=high
 *   php scripts/evaluar-e14.php --directorio=ruta --json
 *
 * Recorre tests/fixtures/e14/*.{jpg,jpeg,png}. Cada foto lleva al lado su
 * <nombre>.esperado.json (formato en tests/fixtures/e14/README.md). Corre el
 * lector configurado y reporta:
 *
 *   - precision por casilla legible (aciertos / (aciertos + errores));
 *   - porcentaje de casillas en null;
 *   - lecturas ERRONEAS con seguridad (numero distinto marcado como legible);
 *   - falsos "coincide": casillas donde un error de digitacion no seria
 *     detectado por la comparacion;
 *   - costo y tiempo por acta.
 *
 * Criterio para activar la lectura en produccion: precision >= 99 % y cero
 * lecturas erroneas con seguridad. Que devuelva null es aceptable; que lea
 * mal no lo es.
 *
 * El lector real cuesta dinero: exige --confirmar-costo.
 */

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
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

if (is_file($base . '/vendor/autoload.php')) {
    require $base . '/vendor/autoload.php';
}

App\Core\App::boot($base);

use App\Core\Config;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\ComparadorE14;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14;
use App\Services\E14\LectorE14Exception;

$opciones = getopt('', ['confirmar-costo', 'simulado', 'directorio::', 'modelo::', 'esfuerzo::', 'json', 'limite::']);
$simulado = array_key_exists('simulado', $opciones);
$directorio = is_string($opciones['directorio'] ?? null) ? $opciones['directorio'] : $base . '/tests/fixtures/e14';
$limite = max(0, (int) ($opciones['limite'] ?? 0));
$comoJson = array_key_exists('json', $opciones);

$tipoLector = $simulado ? 'simulado' : (string) Config::get('services.anthropic.e14_lector', 'claude');

if ($tipoLector === 'claude' && !array_key_exists('confirmar-costo', $opciones)) {
    fwrite(STDERR, "El lector real (Claude) cuesta dinero por cada foto.\n");
    fwrite(STDERR, "Repite el comando con --confirmar-costo para continuar, o usa --simulado para probar el script.\n");
    exit(2);
}

$fotos = [];

foreach (['jpg', 'jpeg', 'png'] as $extension) {
    foreach (glob($directorio . '/*.' . $extension) ?: [] as $archivo) {
        $fotos[] = $archivo;
    }
}

sort($fotos);

if ($limite > 0) {
    $fotos = array_slice($fotos, 0, $limite);
}

if ($fotos === []) {
    fwrite(STDERR, "No hay fotos en {$directorio}. Mira tests/fixtures/e14/README.md.\n");
    exit(1);
}

$config = array_filter([
    'modelo_e14' => $opciones['modelo'] ?? null,
    'e14_esfuerzo' => $opciones['esfuerzo'] ?? null,
], static fn ($v): bool => is_string($v) && $v !== '');

// Lector simulado: "lee" exactamente el esperado.json, para ensayar el script.
$esperadoDeLaFoto = null;

$lector = match ($tipoLector) {
    'simulado' => new FakeLectorE14(static function (string $imagen, string $mime, array $contexto) use (&$esperadoDeLaFoto): array {
        $e = (array) $esperadoDeLaFoto;
        $resultados = [];

        foreach ((array) ($e['resultados'] ?? []) as $id => $votos) {
            $resultados[] = ['candidate_id' => (int) $id, 'votos' => $votos, 'legible' => $votos !== null];
        }

        return [
            'encabezado' => [
                'departamento' => $contexto['departamento'] ?? null, 'municipio' => $contexto['municipio'] ?? null,
                'zona' => null, 'puesto' => $contexto['puesto'] ?? null, 'mesa' => $contexto['mesa'] ?? null,
            ],
            'corporacion' => $contexto['cargo']['nombre'] ?? null,
            'totales' => $e['totales'] ?? [],
            'resultados' => $resultados,
            'enmendaduras' => ['presentes' => (bool) ($e['enmendaduras'] ?? false), 'detalle' => null],
            'firmas_jurados' => null,
            'legibilidad' => $e['legibilidad'] ?? 'buena',
            'observaciones' => null,
        ];
    }),
    'claude' => new ClaudeLectorE14($config),
    default => throw new RuntimeException("Lector no admitido en la evaluacion: {$tipoLector}"),
};

/** @var LectorE14 $lector */

$comparador = new ComparadorE14();
$resumen = [
    'fotos' => 0, 'casillas' => 0, 'aciertos' => 0, 'errores_con_seguridad' => 0, 'nulls' => 0,
    'falsos_coincide' => 0, 'casillas_perturbadas' => 0, 'fallos_lector' => 0,
    'costo_usd' => 0.0, 'duracion_ms' => 0, 'rechazadas' => 0,
];
$erroneas = [];

fwrite(STDOUT, 'Lector: ' . $lector->modelo() . ' | fotos: ' . count($fotos) . "\n\n");

foreach ($fotos as $foto) {
    $nombre = basename($foto);
    $archivoEsperado = preg_replace('/\.(jpe?g|png)$/i', '.esperado.json', $foto);
    $esperado = is_file((string) $archivoEsperado) ? json_decode((string) file_get_contents((string) $archivoEsperado), true) : null;

    if (!is_array($esperado)) {
        fwrite(STDOUT, "SALTADA  {$nombre}: falta o es invalido " . basename((string) $archivoEsperado) . "\n");

        continue;
    }

    $esperadoDeLaFoto = $esperado;
    $contexto = (array) ($esperado['contexto'] ?? []);
    $binario = (string) file_get_contents($foto);
    $mime = (string) (getimagesizefromstring($binario)['mime'] ?? 'image/jpeg');

    try {
        $lectura = $lector->leer($binario, $mime, $contexto);
    } catch (LectorE14Exception $e) {
        ++$resumen['fallos_lector'];
        fwrite(STDOUT, "FALLO    {$nombre}: " . $e->getMessage() . "\n");

        continue;
    }

    ++$resumen['fotos'];
    $resumen['costo_usd'] += $lectura->costoUsd;
    $resumen['duracion_ms'] += $lectura->duracionMs;

    if ($lectura->rechazada) {
        ++$resumen['rechazadas'];
        fwrite(STDOUT, "RECHAZO  {$nombre}\n");

        continue;
    }

    $leido = (array) $lectura->resultado;
    $leidos = [];

    foreach ((array) ($leido['resultados'] ?? []) as $fila) {
        $leidos[(int) $fila['candidate_id']] = $fila;
    }

    // Casillas: [clave, esperado, leido, legible]
    $casillas = [];

    foreach ((array) ($esperado['resultados'] ?? []) as $id => $votos) {
        if ($votos === null) {
            continue;
        }

        $fila = $leidos[(int) $id] ?? null;
        $casillas[] = ["candidato {$id}", (int) $votos, $fila['votos'] ?? null, (bool) ($fila['legible'] ?? false)];
    }

    foreach ((array) ($esperado['totales'] ?? []) as $campo => $valor) {
        if ($valor === null) {
            continue;
        }

        $casillas[] = [(string) $campo, (int) $valor, $leido['totales'][$campo] ?? null, true];
    }

    foreach ($casillas as [$clave, $verdad, $valorLeido, $legible]) {
        ++$resumen['casillas'];

        if ($valorLeido === null || !$legible) {
            ++$resumen['nulls'];

            continue;
        }

        if ((int) $valorLeido === $verdad) {
            ++$resumen['aciertos'];

            continue;
        }

        ++$resumen['errores_con_seguridad'];
        $erroneas[] = ['foto' => $nombre, 'casilla' => $clave, 'esperado' => $verdad, 'leido' => (int) $valorLeido];
    }

    // Falso "coincide": se simula un error de digitacion en cada casilla y se
    // mira si la comparacion lo detectaria.
    $digitadoBueno = [
        'total_sufragantes' => (int) ($esperado['totales']['sufragantes_e11'] ?? 0),
        'votos_nulos' => (int) ($esperado['totales']['votos_nulos'] ?? 0),
        'votos_no_marcados' => (int) ($esperado['totales']['votos_no_marcados'] ?? 0),
        'votos' => array_map('intval', array_filter((array) ($esperado['resultados'] ?? []), static fn ($v): bool => $v !== null)),
    ];
    $perturbaciones = [];

    foreach (array_keys($digitadoBueno['votos']) as $id) {
        $d = $digitadoBueno;
        $d['votos'][$id] += 1;
        $perturbaciones[] = $d;
    }

    foreach (['total_sufragantes', 'votos_nulos', 'votos_no_marcados'] as $campo) {
        if (($esperado['totales'][array_search($campo, ComparadorE14::TOTALES, true)] ?? null) !== null) {
            $d = $digitadoBueno;
            $d[$campo] += 1;
            $perturbaciones[] = $d;
        }
    }

    foreach ($perturbaciones as $d) {
        ++$resumen['casillas_perturbadas'];
        $comparacion = $comparador->comparar($d, $leido, $contexto);

        if ($comparacion['coincide']) {
            ++$resumen['falsos_coincide'];
        }
    }

    fwrite(STDOUT, sprintf("OK       %s (%d casillas, %.1fs, USD %.4f)\n", $nombre, count($casillas), $lectura->duracionMs / 1000, $lectura->costoUsd));
}

$leidas = $resumen['aciertos'] + $resumen['errores_con_seguridad'];
$precision = $leidas > 0 ? $resumen['aciertos'] / $leidas * 100 : 0.0;
$pctNull = $resumen['casillas'] > 0 ? $resumen['nulls'] / $resumen['casillas'] * 100 : 0.0;
$pctFalsos = $resumen['casillas_perturbadas'] > 0 ? $resumen['falsos_coincide'] / $resumen['casillas_perturbadas'] * 100 : 0.0;
$fotosLeidas = max(1, $resumen['fotos']);
$activable = $resumen['fotos'] > 0 && $precision >= 99.0 && $resumen['errores_con_seguridad'] === 0;

$informe = [
    'lector' => $lector->modelo(),
    'fotos_evaluadas' => $resumen['fotos'],
    'fallos_del_lector' => $resumen['fallos_lector'],
    'rechazadas' => $resumen['rechazadas'],
    'casillas' => $resumen['casillas'],
    'precision_casilla_legible_pct' => round($precision, 2),
    'casillas_null_pct' => round($pctNull, 2),
    'errores_con_seguridad' => $resumen['errores_con_seguridad'],
    'falsos_coincide_pct' => round($pctFalsos, 2),
    'costo_total_usd' => round($resumen['costo_usd'], 4),
    'costo_por_acta_usd' => round($resumen['costo_usd'] / $fotosLeidas, 4),
    'tiempo_por_acta_s' => round($resumen['duracion_ms'] / 1000 / $fotosLeidas, 1),
    'cumple_criterio_de_activacion' => $activable,
    'lecturas_erroneas' => $erroneas,
];

if ($comoJson) {
    fwrite(STDOUT, json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    exit($activable ? 0 : 1);
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, sprintf("Fotos evaluadas:                   %d (fallos %d, rechazadas %d)\n", $resumen['fotos'], $resumen['fallos_lector'], $resumen['rechazadas']));
fwrite(STDOUT, sprintf("Casillas:                          %d\n", $resumen['casillas']));
fwrite(STDOUT, sprintf("Precision en casillas legibles:    %.2f %%  (criterio >= 99 %%)\n", $precision));
fwrite(STDOUT, sprintf("Casillas en null:                  %.2f %%\n", $pctNull));
fwrite(STDOUT, sprintf("Errores leidos con seguridad:      %d  (criterio: 0)\n", $resumen['errores_con_seguridad']));
fwrite(STDOUT, sprintf("Falsos 'coincide' (error no visto): %.2f %% de %d casillas perturbadas\n", $pctFalsos, $resumen['casillas_perturbadas']));
fwrite(STDOUT, sprintf("Costo: USD %.4f en total, USD %.4f por acta\n", $resumen['costo_usd'], $resumen['costo_usd'] / $fotosLeidas));
fwrite(STDOUT, sprintf("Tiempo medio por acta:             %.1f s\n", $resumen['duracion_ms'] / 1000 / $fotosLeidas));

foreach ($erroneas as $e) {
    fwrite(STDOUT, sprintf("  ERROR  %s | %s | esperado %d, leyo %d\n", $e['foto'], $e['casilla'], $e['esperado'], $e['leido']));
}

fwrite(STDOUT, "\n" . ($activable ? "CUMPLE el criterio para activar la lectura en produccion.\n" : "NO CUMPLE el criterio para activar la lectura en produccion.\n"));
exit($activable ? 0 : 1);
