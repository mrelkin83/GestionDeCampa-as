<?php

declare(strict_types=1);

/**
 * Simulacro del dia D: los testigos de Arauca suben el acta E-14 de preconteo
 * de cada mesa con la foto REAL del acta 2023, y se mide rendimiento y
 * comportamiento. No llama a la API de Anthropic.
 *
 *   php scripts/simulacro-dia-d.php --preparar [--importar-mesas]
 *   php scripts/simulacro-dia-d.php --ejecutar [--modo=interno|http] [--url=...] [--concurrencia=20]
 *                                   [--mesas=N] [--semilla=S] [--sin-fotos] [--leer-ia-fake] [--lecturas-ia=DIR]
 *   php scripts/simulacro-dia-d.php --informe
 *   php scripts/simulacro-dia-d.php --limpiar
 *
 * Se pueden combinar (se ejecutan en este orden: preparar, ejecutar, informe,
 * limpiar). Porcentajes de fallas inyectadas: --pct-suma=5 --pct-sin-blanco=3
 * --pct-reenvio=10 --pct-correccion=2 --pct-no-asignada=1 (y
 * --pct-ia-discrepancia=3 con --leer-ia-fake).
 *
 * --lecturas-ia=DIR procesa la cola de IA con las lecturas REALES guardadas por
 * scripts/leer-e14-lote.php en DIR (<ruta relativa del PDF>.lectura.json), sin red ni costo.
 * Implica la lectura de IA. Una mesa sin lectura guardada queda "sin lectura IA" (no se inventa).
 *
 * Aborta con APP_ENV=production salvo --forzar-produccion. Termina con codigo
 * 1 si alguna verificacion del informe no cuadra.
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

use App\Core\App;
use App\Core\Config;
use App\Services\Simulacro\EjecutorSimulacro;
use App\Services\Simulacro\InformeSimulacro;
use App\Services\Simulacro\SimulacroDiaD;

App::boot($base);
set_time_limit(0);
ini_set('memory_limit', '2G');

function decir(string $m): void
{
    fwrite(STDOUT, $m . "\n");
}

function abortar(string $m, int $codigo = 1): never
{
    fwrite(STDERR, "ERROR: {$m}\n");
    exit($codigo);
}

$o = getopt('', [
    'preparar', 'ejecutar', 'informe', 'limpiar', 'leer-ia-fake', 'sin-fotos', 'forzar-produccion', 'importar-mesas',
    'modo::', 'url::', 'concurrencia::', 'mesas::', 'semilla::',
    'pct-suma::', 'pct-sin-blanco::', 'pct-reenvio::', 'pct-correccion::', 'pct-no-asignada::', 'pct-ia-discrepancia::', 'lecturas-ia:',
]);
$tiene = static fn (string $k): bool => array_key_exists($k, $o);
$lecturasIa = isset($o['lecturas-ia']) && is_string($o['lecturas-ia']) && $o['lecturas-ia'] !== '' ? rtrim($o['lecturas-ia'], '/\\') : null;

if (array_key_exists('lecturas-ia', $o) && ($lecturasIa === null || !is_dir($lecturasIa))) {
    abortar('--lecturas-ia debe ser un directorio existente con las lecturas de scripts/leer-e14-lote.php.');
}

// Las lecturas reales guardadas se procesan por la misma via que el lector fake.
$leerIa = $tiene('leer-ia-fake') || $lecturasIa !== null;

if (!$tiene('preparar') && !$tiene('ejecutar') && !$tiene('informe') && !$tiene('limpiar')) {
    decir('Uso: php scripts/simulacro-dia-d.php --preparar | --ejecutar | --informe | --limpiar  (ver cabecera del archivo)');
    exit(0);
}

if (Config::get('app.env') === 'production' && !$tiene('forzar-produccion')) {
    abortar('APP_ENV=production: el simulacro escribe actas y usuarios. Use --forzar-produccion si de verdad lo desea.');
}

$modo = (string) ($o['modo'] ?? 'interno');

if (!in_array($modo, ['interno', 'http'], true)) {
    abortar('--modo debe ser interno o http.');
}

$url = (string) ($o['url'] ?? Config::get('app.url', 'http://localhost:8000'));
$concurrencia = max(1, (int) ($o['concurrencia'] ?? 20));
$pct = static fn (string $k, float $def): float => isset($o[$k]) ? (float) $o[$k] : $def;

$sim = new SimulacroDiaD($base);
$dir = $sim->dirStorage();
$archivoEjec = $dir . '/ultima-ejecucion.json';
$datosE14 = $base . '/datos/e14_2023/e14/divulgacion';
$codigo = 0;

try {
    // Resumen previo de lo que se va a hacer.
    decir('=== Simulacro del dia D (Arauca 2023) ===');
    decir('BD: ' . Config::get('database.connections.mysql.database', Config::get('database.database', '(configurada en .env)')) . '  entorno: ' . Config::get('app.env'));

    if ($tiene('preparar')) {
        decir('- Preparar: campana "' . SimulacroDiaD::NOMBRE . '", cargo, ' . SimulacroDiaD::CANDIDATOS . ' candidatos, un testigo por mesa y tokens.');
    }

    if ($tiene('ejecutar')) {
        decir("- Ejecutar: modo {$modo}" . ($modo === 'http' ? " ({$url}, concurrencia {$concurrencia})" : '') . ', mesas ' . ($o['mesas'] ?? 'todas')
            . ', semilla ' . ($o['semilla'] ?? 1) . ($tiene('sin-fotos') ? ', sin fotos' : ', con fotos') . ($lecturasIa !== null ? ', lecturas IA REALES de ' . $lecturasIa : ($tiene('leer-ia-fake') ? ', lectura IA fake' : '')));
    }

    if ($tiene('informe')) {
        decir('- Informe: storage/simulacro/informe-*.json y .md');
    }

    if ($tiene('limpiar')) {
        decir('- Limpiar: borra todo lo creado por el simulacro (la tabla auditoria es de solo insercion y conserva sus filas).');
    }

    decir('');

    // ---------------- Preparar ----------------
    if ($tiene('preparar')) {
        $r = $sim->asegurarMesas($tiene('importar-mesas'), 'decir');
        decir(count($r['mesas']) . ' mesas de Arauca en BD.');
        $t = microtime(true);
        $p = $sim->preparar($r['mesas'], 'decir');
        decir(sprintf('Preparado en %.1f s: %s', microtime(true) - $t, json_encode($p)));
    }

    // ---------------- Ejecutar ----------------
    if ($tiene('ejecutar')) {
        $tokensArchivo = $dir . '/tokens.json';

        if (!is_file($tokensArchivo)) {
            abortar('No hay tokens: ejecute --preparar primero.');
        }

        $tokens = json_decode((string) file_get_contents($tokensArchivo), true, 512, JSON_THROW_ON_ERROR);
        $r = $sim->asegurarMesas(false, 'decir');
        $ejecutor = new EjecutorSimulacro($dir, [
            'semilla' => (int) ($o['semilla'] ?? 1), 'sin_fotos' => $tiene('sin-fotos'),
            'mesas' => isset($o['mesas']) ? (int) $o['mesas'] : null,
            'pct_suma' => $pct('pct-suma', 5.0), 'pct_sin_blanco' => $pct('pct-sin-blanco', 3.0),
            'pct_reenvio' => $pct('pct-reenvio', 10.0), 'pct_correccion' => $pct('pct-correccion', 2.0),
            'pct_no_asignada' => $pct('pct-no-asignada', 1.0), 'pct_ia_discrepancia' => $pct('pct-ia-discrepancia', 3.0),
            'lecturas_ia' => $lecturasIa,
        ]);

        $t = microtime(true);
        $plan = $ejecutor->planificar($r['mesas'], $tokens, $datosE14);
        $total = array_sum(array_map('count', $plan['fases']));
        decir(sprintf(
            'Plan listo en %.1f s: %d mesas, %d envios, fotos adjuntas %d / omitidas %d %s',
            microtime(true) - $t, count($plan['mesas']), $total, $plan['fotos']['adjuntas'], $plan['fotos']['omitidas'], json_encode($plan['fotos']['motivos'])
        ));

        $ia = null;
        $previoIa = null;

        if ($leerIa) {
            if ($ejecutor->hayWorkerIa()) {
                abortar('Hay un worker de la cola ia en marcha: podria llamar a la API real con las lecturas del simulacro. Detengalo antes.');
            }

            $previoIa = $ejecutor->iaActivar();
            decir('Lectura IA habilitada temporalmente (se restaura al terminar).');
        }

        try {
            $salida = $ejecutor->ejecutar($plan['fases'], $modo, $url, $concurrencia, 'decir');

            if ($previoIa !== null) {
                $ia = $ejecutor->procesarIa('decir');
                decir('IA: ' . json_encode($ia));
            }
        } finally {
            if ($previoIa !== null) {
                $ejecutor->iaRestaurar($previoIa);
                decir('Ajuste de lectura IA restaurado.');
            }
        }

        file_put_contents($archivoEjec, json_encode([
            'modo' => $modo, 'concurrencia' => $concurrencia, 'semilla' => (int) ($o['semilla'] ?? 1),
            'cargo_id' => (int) $tokens['cargo_id'], 'mesas' => $plan['mesas'], 'fotos' => $plan['fotos'],
            'fases' => $salida['fases'], 'resultados' => $salida['resultados'], 'ia' => $ia,
        ], JSON_THROW_ON_ERROR));
        decir('Ejecucion guardada en ' . $archivoEjec);
    }

    // ---------------- Informe ----------------
    if ($tiene('informe')) {
        if (!is_file($archivoEjec)) {
            abortar('No hay ejecucion que informar: ejecute --ejecutar primero.');
        }

        $ejec = json_decode((string) file_get_contents($archivoEjec), true, 512, JSON_THROW_ON_ERROR);
        $gen = new InformeSimulacro();
        $inf = $gen->generar($ejec);
        $md = $gen->markdown($inf);
        $sello = date('Ymd-His');
        file_put_contents("{$dir}/informe-{$sello}.json", json_encode($inf, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        file_put_contents("{$dir}/informe-{$sello}.md", $md);
        decir($md);
        decir("Guardado en {$dir}/informe-{$sello}.json y .md");

        if (!$inf['ok']) {
            $codigo = 1;
        }
    }

    // ---------------- Limpiar ----------------
    if ($tiene('limpiar')) {
        if (EjecutorSimulacro::iaRestaurarPendiente()) {
            decir('Ajustes de IA restaurados desde una corrida interrumpida.');
        }

        $borrado = $sim->limpiar();
        decir('Borrado: ' . json_encode($borrado));
        $res = $sim->residuos();
        decir('Residuos: ' . json_encode($res));

        if (array_sum($res) > 0) {
            decir('ADVERTENCIA: quedan residuos del simulacro.');
            $codigo = 1;
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n" . ($e instanceof RuntimeException ? '' : $e->getTraceAsString() . "\n"));
    $codigo = 1;
}

exit($codigo);
