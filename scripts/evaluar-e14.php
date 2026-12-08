<?php

declare(strict_types=1);

/**
 * Banco de pruebas de la lectura de E-14 con IA.
 *
 *   php scripts/evaluar-e14.php --confirmar-costo           # lector real (Claude)
 *   php scripts/evaluar-e14.php --simulado                  # sin costo: "lee" el esperado.json
 *   php scripts/evaluar-e14.php --confirmar-costo --modelo=claude-sonnet-5-5 --esfuerzo=high
 *   php scripts/evaluar-e14.php --directorio=ruta --json
 *   php scripts/evaluar-e14.php --confirmar-costo --guardar-lecturas=tmp/lecturas   # guarda la lectura cruda de cada foto
 *   php scripts/evaluar-e14.php --desde-lecturas=tmp/lecturas                       # re-evalua SIN llamar a la API
 *
 * Recorre tests/fixtures/e14/*.{jpg,jpeg,png} (banco de AJUSTE; el banco
 * tests/fixtures/e14-control es de CONTROL, solo para la medicion final).
 * Cada foto lleva al lado su <nombre>.esperado.json (formato en
 * tests/fixtures/e14/README.md). Reporta, sobre la lectura CRUDA:
 *
 *   - precision por casilla legible (aciertos / (aciertos + errores));
 *   - porcentaje de casillas en null (incluye las que la IA declaro dudosas);
 *   - lecturas ERRONEAS con seguridad (numero distinto marcado como legible);
 *
 * y, sobre el PIPELINE completo (PipelineLecturaE14: lectura + dudosas +
 * autoconsistencia + relectura; el mismo codigo de produccion):
 *
 *   - actas con digitado correcto que reciben una alerta CRITICAL (falsas);
 *   - errores del testigo no detectados: se perturba +1 cada casilla (y una al
 *     azar por acta) y se mide que % no genera CRITICAL ni DUDOSA;
 *   - costo (con el precio del MODELO realmente usado, por proveedor; ver config/ia_precios.php
 *     y Ajustes > IA) y tiempo por acta, y el proveedor que leyo cada foto (y si fue el respaldo).
 *
 * Criterio para activar la lectura en produccion: precision >= 99 % en la
 * lectura cruda Y 0 alertas CRITICAL falsas en el pipeline Y errores del
 * testigo no detectados <= 1 % (sobre las casillas que la IA leyo; el % sobre
 * todas las casillas se informa aparte: un null no se puede comparar).
 *
 * --guardar-lecturas=DIR escribe <foto>.lectura.json (y <foto>.relectura.json si
 * hubo segunda lectura). --desde-lecturas=DIR lee esos archivos en lugar de
 * llamar a la API; sin <foto>.relectura.json la relectura se omite y se informa.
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
use App\Services\E14\CadenaLectorE14;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\ConsistenciaLecturaE14;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\LecturaE14;
use App\Services\E14\PipelineLecturaE14;
use App\Services\ProveedorIaService;

$opciones = getopt('', [
    'confirmar-costo', 'simulado', 'directorio::', 'modelo::', 'esfuerzo::', 'json', 'limite::',
    'guardar-lecturas::', 'desde-lecturas::', 'sin-relectura', 'semilla::', 'precio-entrada::', 'precio-salida::',
]);
$simulado = array_key_exists('simulado', $opciones);
$directorio = is_string($opciones['directorio'] ?? null) ? $opciones['directorio'] : $base . '/tests/fixtures/e14';
$limite = max(0, (int) ($opciones['limite'] ?? 0));
$comoJson = array_key_exists('json', $opciones);
$sinRelectura = array_key_exists('sin-relectura', $opciones);
$dirGuardar = is_string($opciones['guardar-lecturas'] ?? null) && $opciones['guardar-lecturas'] !== '' ? rtrim($opciones['guardar-lecturas'], '/\\') : null;
$dirDesde = is_string($opciones['desde-lecturas'] ?? null) && $opciones['desde-lecturas'] !== '' ? rtrim($opciones['desde-lecturas'], '/\\') : null;

$tipoLector = $dirDesde !== null ? 'guardado' : ($simulado ? 'simulado' : (string) Config::get('services.anthropic.e14_lector', 'claude'));

if ($tipoLector === 'claude' && !array_key_exists('confirmar-costo', $opciones)) {
    fwrite(STDERR, "El lector real (Claude) cuesta dinero por cada foto.\n");
    fwrite(STDERR, "Repite el comando con --confirmar-costo para continuar, o usa --simulado / --desde-lecturas para no gastar.\n");
    exit(2);
}

if ($dirDesde !== null && !is_dir($dirDesde)) {
    fwrite(STDERR, "No existe el directorio de lecturas guardadas: {$dirDesde}\n");
    exit(1);
}

if ($dirGuardar !== null && $dirDesde === null && !is_dir($dirGuardar) && !mkdir($dirGuardar, 0775, true) && !is_dir($dirGuardar)) {
    fwrite(STDERR, "No se pudo crear {$dirGuardar}\n");
    exit(1);
}

// Con --json la salida estandar es solo el JSON final; el avance va a STDERR.
$salida = $comoJson ? STDERR : STDOUT;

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

// Costo (D4): ya no hay un precio fijo. Cada lectura trae el costo calculado con el precio de SU modelo
// y proveedor (PreciosIaService); si ese precio no esta configurado el costo es una estimacion
// conservadora y se marca "desconocido". --precio-entrada y --precio-salida (USD por millon de
// tokens, los dos) fuerzan un precio unico para toda la evaluacion.
$ia = (new ProveedorIaService())->configuracion();
$precioForzado = is_numeric($opciones['precio-entrada'] ?? null) && is_numeric($opciones['precio-salida'] ?? null)
    ? [(float) $opciones['precio-entrada'], (float) $opciones['precio-salida']]
    : null;
$hayCostoDesconocido = false;
$costoDe = static function (LecturaE14 $l) use ($precioForzado, &$hayCostoDesconocido): float {
    if ($precioForzado !== null) {
        return $l->tokensEntrada / 1_000_000 * $precioForzado[0] + $l->tokensSalida / 1_000_000 * $precioForzado[1];
    }

    $hayCostoDesconocido = $hayCostoDesconocido || $l->costoDesconocido;

    return $l->costoUsd;
};
$proveedoresUsados = [];
$textoPrecios = $precioForzado !== null ? sprintf('precio forzado USD %.2f/%.2f por Mtok', $precioForzado[0], $precioForzado[1]) : 'precio por modelo y proveedor';

/** Lectura simulada: "lee" exactamente el esperado.json (y su suma si todo esta leido). */
$esperadoDeLaFoto = null;
$lectorSimulado = new FakeLectorE14(static function (string $imagen, string $mime, array $contexto) use (&$esperadoDeLaFoto): array {
    $e = (array) $esperadoDeLaFoto;
    $resultados = [];
    $suma = 0;
    $completa = true;

    foreach ((array) ($e['resultados'] ?? []) as $id => $votos) {
        $resultados[] = ['candidate_id' => (int) $id, 'votos' => $votos, 'legible' => $votos !== null];
        $votos === null ? $completa = false : $suma += (int) $votos;
    }

    $totales = (array) ($e['totales'] ?? []);

    foreach (['votos_blanco', 'votos_nulos', 'votos_no_marcados'] as $campo) {
        ($totales[$campo] ?? null) === null ? $completa = false : $suma += (int) $totales[$campo];
    }

    $totales['suma_total'] = $completa ? $suma : null;

    return [
        'encabezado' => [
            'departamento' => $contexto['departamento'] ?? null, 'municipio' => $contexto['municipio'] ?? null,
            'zona' => null, 'puesto' => $contexto['puesto'] ?? null, 'mesa' => $contexto['mesa'] ?? null,
        ],
        'corporacion' => $contexto['cargo']['nombre'] ?? null,
        'totales' => $totales,
        'resultados' => $resultados,
        'enmendaduras' => ['presentes' => (bool) ($e['enmendaduras'] ?? false), 'detalle' => null],
        'dudosas' => [],
        'firmas_jurados' => null,
        'legibilidad' => $e['legibilidad'] ?? 'buena',
        'observaciones' => null,
    ];
});

$lector = match ($tipoLector) {
    'simulado' => $lectorSimulado,
    // Igual que produccion: cadena de respaldo y cortacircuitos. Con --modelo/--esfuerzo el
    // ajuste se aplica a todos los proveedores de la cadena.
    'guardado', 'claude' => $tipoLector === 'claude'
        ? new CadenaLectorE14(null, null, null, null, null, array_map(
            static fn (array $c): array => $config + $c,
            (new ProveedorIaService())->cadena()
        ))
        : null,
    default => throw new RuntimeException("Lector no admitido en la evaluacion: {$tipoLector}"),
};

/** @var LectorE14|null $lector (null con --desde-lecturas: no se llama a ningun lector) */

/** Lectura guardada (JSON de --guardar-lecturas) como LecturaE14, o null si no existe o no es valida. */
$cargarLectura = static function (string $archivo): ?LecturaE14 {
    $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;

    if (!is_array($d)) {
        return null;
    }

    if (($d['rechazada'] ?? false) === true) {
        return LecturaE14::rechazada((string) ($d['motivo'] ?? ''), (int) ($d['tokens_entrada'] ?? 0), (int) ($d['tokens_salida'] ?? 0), (float) ($d['costo_usd'] ?? 0), (int) ($d['duracion_ms'] ?? 0));
    }

    if (!is_array($d['resultado'] ?? null)) {
        return null;
    }

    $lectura = LecturaE14::completada(
        $d['resultado'],
        (int) ($d['tokens_entrada'] ?? 0),
        (int) ($d['tokens_salida'] ?? 0),
        (float) ($d['costo_usd'] ?? 0),
        (int) ($d['duracion_ms'] ?? 0),
        isset($d['modelo']) ? (string) $d['modelo'] : null,
        (bool) ($d['costo_desconocido'] ?? false)
    );

    return isset($d['proveedor']) ? $lectura->conOrigen(['proveedor' => (string) $d['proveedor'], 'conmutada' => (bool) ($d['conmutada'] ?? false)]) : $lectura;
};

$guardarLectura = static function (string $archivo, string $foto, LecturaE14 $l, string $modelo): void {
    file_put_contents($archivo, json_encode([
        'foto' => $foto,
        'modelo' => $modelo,
        'rechazada' => $l->rechazada,
        'motivo' => $l->motivoRechazo,
        'tokens_entrada' => $l->tokensEntrada,
        'tokens_salida' => $l->tokensSalida,
        'costo_usd' => $l->costoUsd,
        'duracion_ms' => $l->duracionMs,
        'costo_desconocido' => $l->costoDesconocido,
        'proveedor' => $l->origen['proveedor'] ?? null,
        'conmutada' => (bool) ($l->origen['conmutada'] ?? false),
        'resultado' => $l->resultado,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};

$modeloEtiqueta = $lector?->modelo() ?? 'lecturas guardadas';

if ($lector === null) {
    foreach (glob($dirDesde . '/*.lectura.json') ?: [] as $a) {
        $m = json_decode((string) file_get_contents($a), true)['modelo'] ?? null;

        if (is_string($m) && $m !== '') {
            $modeloEtiqueta = 'lecturas guardadas (' . $m . ')';

            break;
        }
    }
}

mt_srand((int) ($opciones['semilla'] ?? 14));

$pipeline = new PipelineLecturaE14();
$resumen = [
    'fotos' => 0, 'casillas' => 0, 'aciertos' => 0, 'errores_con_seguridad' => 0, 'nulls' => 0, 'dudosas' => 0, 'dudosas_erroneas' => 0,
    'fallos_lector' => 0, 'costo_usd' => 0.0, 'duracion_ms' => 0, 'rechazadas' => 0,
    // Pipeline
    'actas_pipeline' => 0, 'actas_critica_falsa' => 0, 'actas_dudosa' => 0, 'actas_no_cuadran' => 0,
    'perturbadas' => 0, 'no_detectadas' => 0, 'perturbadas_leidas' => 0, 'no_detectadas_leidas' => 0,
    'azar' => 0, 'azar_no_detectadas' => 0, 'azar_leidas' => 0, 'azar_no_detectadas_leidas' => 0,
    'relecturas' => 0, 'relecturas_omitidas' => 0, 'relecturas_costo_usd' => 0.0,
];
$erroneas = [];
$criticasFalsas = [];

fwrite($salida, 'Lector: ' . $modeloEtiqueta . ' | fotos: ' . count($fotos) . ' | ' . $textoPrecios . "\n\n");

foreach ($fotos as $foto) {
    $nombre = basename($foto);
    $archivoEsperado = preg_replace('/\.(jpe?g|png)$/i', '.esperado.json', $foto);
    $esperado = is_file((string) $archivoEsperado) ? json_decode((string) file_get_contents((string) $archivoEsperado), true) : null;

    if (!is_array($esperado)) {
        fwrite($salida, "SALTADA  {$nombre}: falta o es invalido " . basename((string) $archivoEsperado) . "\n");

        continue;
    }

    $esperadoDeLaFoto = $esperado;
    $contexto = (array) ($esperado['contexto'] ?? []);
    $baseNombre = (string) preg_replace('/\.(jpe?g|png)$/i', '', $nombre);
    $binario = $lector === null ? '' : (string) file_get_contents($foto);
    $mime = $lector === null ? 'image/png' : (string) (getimagesizefromstring($binario)['mime'] ?? 'image/jpeg');

    try {
        if ($lector === null) {
            $lectura = $cargarLectura($dirDesde . '/' . $baseNombre . '.lectura.json');

            if ($lectura === null) {
                fwrite($salida, "SALTADA  {$nombre}: no hay {$baseNombre}.lectura.json en {$dirDesde}\n");

                continue;
            }
        } else {
            $lectura = $lector->leer($binario, $mime, $contexto);
        }
    } catch (LectorE14Exception $e) {
        ++$resumen['fallos_lector'];
        fwrite($salida, "FALLO    {$nombre}: " . $e->getMessage() . "\n");

        continue;
    }

    $costoFoto = $costoDe($lectura);
    $duracionFoto = $lectura->duracionMs;
    ++$resumen['fotos'];

    // Proveedor que leyo la foto (cadena) o, sin cadena, el configurado como activo.
    $proveedorFoto = (string) ($lectura->origen['proveedor'] ?? ($lector === null ? 'lectura guardada' : ($lector instanceof CadenaLectorE14 ? '?' : ($ia['proveedor'] ?? '.env'))));
    $claveProveedor = $proveedorFoto . ((bool) ($lectura->origen['conmutada'] ?? false) ? ' (respaldo)' : '');
    $proveedoresUsados[$claveProveedor] = ($proveedoresUsados[$claveProveedor] ?? 0) + 1;

    if ($dirGuardar !== null && $lector !== null) {
        $guardarLectura($dirGuardar . '/' . $baseNombre . '.lectura.json', $nombre, $lectura, $lector->modelo());
    }

    if ($lectura->rechazada) {
        ++$resumen['rechazadas'];
        $resumen['costo_usd'] += $costoFoto;
        $resumen['duracion_ms'] += $duracionFoto;
        fwrite($salida, "RECHAZO  {$nombre}\n");

        continue;
    }

    $leido = (array) $lectura->resultado;
    $normalizada = PipelineLecturaE14::normalizar($leido, $contexto);
    $valores = ConsistenciaLecturaE14::casillas($normalizada);
    $dudosasFoto = array_flip(ConsistenciaLecturaE14::dudosas($normalizada));

    // ---------------------------------------------------------------
    // 1. Lectura cruda: casillas [clave, esperado, leido (null si ilegible o dudosa), marcada dudosa]
    // ---------------------------------------------------------------
    $casillas = [];

    foreach ((array) ($esperado['resultados'] ?? []) as $id => $votos) {
        if ($votos === null) {
            continue;
        }

        $clave = 'candidato:' . (int) $id;
        $crudo = null;

        foreach ((array) ($normalizada['resultados'] ?? []) as $fila) {
            if ((int) $fila['candidate_id'] === (int) $id && ($fila['legible'] ?? true) !== false) {
                $crudo = $fila['votos'];
            }
        }

        $casillas[] = ["candidato {$id}", (int) $votos, $crudo, isset($dudosasFoto[$clave])];
    }

    foreach ((array) ($esperado['totales'] ?? []) as $campo => $valor) {
        if ($valor === null) {
            continue;
        }

        $casillas[] = [(string) $campo, (int) $valor, $normalizada['totales'][$campo] ?? null, isset($dudosasFoto[(string) $campo])];
    }

    foreach ($casillas as [$clave, $verdad, $valorLeido, $dudosa]) {
        ++$resumen['casillas'];

        // Una casilla dudosa es una lectura SIN seguridad: cuenta como null.
        if ($valorLeido === null || $dudosa) {
            ++$resumen['nulls'];

            if ($dudosa) {
                ++$resumen['dudosas'];

                if ($valorLeido !== null && (int) $valorLeido !== $verdad) {
                    ++$resumen['dudosas_erroneas'];
                }
            }

            continue;
        }

        if ((int) $valorLeido === $verdad) {
            ++$resumen['aciertos'];

            continue;
        }

        ++$resumen['errores_con_seguridad'];
        $erroneas[] = ['foto' => $nombre, 'casilla' => $clave, 'esperado' => $verdad, 'leido' => (int) $valorLeido];
    }

    // ---------------------------------------------------------------
    // 2. Pipeline completo con lo digitado correcto y con errores del testigo
    // ---------------------------------------------------------------
    // La segunda lectura se hace una sola vez por foto (se reutiliza entre las
    // perturbaciones) y su costo se suma una sola vez.
    $segundaCache = null;
    $segundaIntentada = false;
    $releer = null;

    if (!$sinRelectura) {
        $releer = static function (array $contextoRelectura) use (
            &$segundaCache, &$segundaIntentada, &$resumen, &$costoFoto, &$duracionFoto, &$salida,
            $lector, $dirDesde, $baseNombre, $binario, $mime, $nombre, $dirGuardar,
            $cargarLectura, $guardarLectura, $costoDe
        ): ?LecturaE14 {
            if ($segundaIntentada) {
                return $segundaCache;
            }

            $segundaIntentada = true;

            if ($lector === null) {
                $segundaCache = $cargarLectura($dirDesde . '/' . $baseNombre . '.relectura.json');

                if ($segundaCache === null) {
                    ++$resumen['relecturas_omitidas'];

                    return null;
                }

                $extra = $costoDe($segundaCache);
                $costoFoto += $extra;
                $duracionFoto += $segundaCache->duracionMs;
                $resumen['relecturas_costo_usd'] += $extra;

                return $segundaCache;
            }

            try {
                $segundaCache = $lector->leer($binario, $mime, $contextoRelectura);
            } catch (LectorE14Exception $e) {
                fwrite($salida, "RELECT.  {$nombre}: fallo la segunda lectura: " . $e->getMessage() . "\n");

                return null;
            }

            $extra = $costoDe($segundaCache);
            $costoFoto += $extra;
            $duracionFoto += $segundaCache->duracionMs;
            $resumen['relecturas_costo_usd'] += $extra;

            if ($dirGuardar !== null) {
                $guardarLectura($dirGuardar . '/' . $baseNombre . '.relectura.json', $nombre, $segundaCache, $lector->modelo());
            }

            return $segundaCache;
        };
    }

    $candidatosCtx = array_map(static fn (array $c): int => (int) $c['candidate_id'], (array) ($contexto['candidatos'] ?? []));
    $tot = (array) ($esperado['totales'] ?? []);

    // Digitado correcto: lo esperado; donde el esperado es null (ni los humanos lo
    // leyeron) se usa lo que leyo la IA, para no inventar discrepancias.
    $dato = static fn (mixed $verdad, ?int $ia): int => $verdad !== null ? (int) $verdad : (int) ($ia ?? 0);
    $digitadoBueno = [
        'total_sufragantes' => $dato($tot['sufragantes_e11'] ?? null, $valores['sufragantes_e11'] ?? null),
        'votos_nulos' => $dato($tot['votos_nulos'] ?? null, $valores['votos_nulos'] ?? null),
        'votos_no_marcados' => $dato($tot['votos_no_marcados'] ?? null, $valores['votos_no_marcados'] ?? null),
        'votos_blanco' => $dato($tot['votos_blanco'] ?? null, $valores['votos_blanco'] ?? null),
        'blanco_reportado' => true,
        'votos' => [],
    ];

    foreach ($candidatosCtx as $id) {
        $digitadoBueno['votos'][$id] = $dato(($esperado['resultados'] ?? [])[$id] ?? null, $valores['candidato:' . $id] ?? null);
    }

    $correr = static fn (array $digitado): array => $pipeline->analizar($digitado, $normalizada, $contexto, $releer);

    $conBueno = $correr($digitadoBueno);
    ++$resumen['actas_pipeline'];
    $tiposBase = array_map(static fn (array $a): string => $a['tipo'], $conBueno['comparacion']['alertas']);
    $criticas = array_values(array_filter($conBueno['comparacion']['alertas'], static fn (array $a): bool => $a['severidad'] === 'CRITICAL'));

    if ($criticas !== []) {
        ++$resumen['actas_critica_falsa'];
        $criticasFalsas[] = ['foto' => $nombre, 'alertas' => array_map(static fn (array $a): string => $a['tipo'] . ': ' . $a['mensaje'], $criticas)];
    }

    if (in_array('DISCREPANCIA_IA_DUDOSA', $tiposBase, true)) {
        ++$resumen['actas_dudosa'];
    }

    if (($conBueno['comparacion']['consistencia']['estado'] ?? null) === ConsistenciaLecturaE14::NO_CUADRA) {
        ++$resumen['actas_no_cuadran'];
    }

    // Perturbaciones: [digitado, leida] (leida = la IA leyo esa casilla con certeza).
    $perturbaciones = [];

    foreach ($candidatosCtx as $id) {
        $v = ($esperado['resultados'] ?? [])[$id] ?? null;

        if ($v === null) {
            continue;
        }

        $d = $digitadoBueno;
        $d['votos'][$id] += 1;
        $perturbaciones[] = [$d, ($valores['candidato:' . $id] ?? null) !== null];
    }

    foreach (['sufragantes_e11' => 'total_sufragantes', 'votos_nulos' => 'votos_nulos', 'votos_no_marcados' => 'votos_no_marcados', 'votos_blanco' => 'votos_blanco'] as $campoIa => $campoActa) {
        if (($tot[$campoIa] ?? null) === null) {
            continue;
        }

        $d = $digitadoBueno;
        $d[$campoActa] += 1;
        $perturbaciones[] = [$d, ($valores[$campoIa] ?? null) !== null];
    }

    $azar = $perturbaciones === [] ? -1 : mt_rand(0, count($perturbaciones) - 1);

    foreach ($perturbaciones as $i => [$d, $leidaCasilla]) {
        $r = $correr($d);
        $detectada = false;

        foreach ($r['comparacion']['alertas'] as $a) {
            if (($a['tipo'] === 'DISCREPANCIA_IA' && $a['severidad'] === 'CRITICAL') || $a['tipo'] === 'DISCREPANCIA_IA_DUDOSA') {
                $detectada = true;
            }
        }

        ++$resumen['perturbadas'];
        $resumen['no_detectadas'] += $detectada ? 0 : 1;

        if ($leidaCasilla) {
            ++$resumen['perturbadas_leidas'];
            $resumen['no_detectadas_leidas'] += $detectada ? 0 : 1;
        }

        if ($i === $azar) {
            ++$resumen['azar'];
            $resumen['azar_no_detectadas'] += $detectada ? 0 : 1;

            if ($leidaCasilla) {
                ++$resumen['azar_leidas'];
                $resumen['azar_no_detectadas_leidas'] += $detectada ? 0 : 1;
            }
        }
    }

    if ($segundaIntentada && $segundaCache !== null) {
        ++$resumen['relecturas'];
    }

    $resumen['costo_usd'] += $costoFoto;
    $resumen['duracion_ms'] += $duracionFoto;

    fwrite($salida, sprintf(
        "%s %s (%d casillas, %.1fs, USD %.4f%s%s%s)\n",
        $criticas !== [] ? 'CRITICA ' : 'OK      ',
        $nombre,
        count($casillas),
        $duracionFoto / 1000,
        $costoFoto,
        ($conBueno['comparacion']['consistencia']['estado'] ?? '') === ConsistenciaLecturaE14::NO_CUADRA ? ', lectura no cuadra' : '',
        $segundaIntentada ? ($segundaCache !== null ? ', con relectura' : ', relectura omitida') : '',
        ', proveedor ' . $claveProveedor . ($lectura->costoDesconocido && $precioForzado === null ? ', costo DESCONOCIDO (estimado)' : '')
    ));
}

$pct = static fn (int|float $a, int|float $b): float => $b > 0 ? $a / $b * 100 : 0.0;

$leidas = $resumen['aciertos'] + $resumen['errores_con_seguridad'];
$precision = $leidas > 0 ? $resumen['aciertos'] / $leidas * 100 : 0.0;
$pctNull = $pct($resumen['nulls'], $resumen['casillas']);
$pctNoDetectadas = $pct($resumen['no_detectadas'], $resumen['perturbadas']);
$pctNoDetectadasLeidas = $pct($resumen['no_detectadas_leidas'], $resumen['perturbadas_leidas']);
$pctAzar = $pct($resumen['azar_no_detectadas'], $resumen['azar']);
$pctAzarLeidas = $pct($resumen['azar_no_detectadas_leidas'], $resumen['azar_leidas']);
$fotosLeidas = max(1, $resumen['fotos']);
$activable = $resumen['fotos'] > 0
    && $precision >= 99.0
    && $resumen['actas_critica_falsa'] === 0
    && $pctNoDetectadasLeidas <= 1.0;

$informe = [
    'lector' => $modeloEtiqueta,
    'fotos_evaluadas' => $resumen['fotos'],
    'fallos_del_lector' => $resumen['fallos_lector'],
    'rechazadas' => $resumen['rechazadas'],
    'casillas' => $resumen['casillas'],
    'precision_casilla_legible_pct' => round($precision, 2),
    'casillas_null_pct' => round($pctNull, 2),
    'casillas_dudosas' => $resumen['dudosas'],
    'casillas_dudosas_erroneas' => $resumen['dudosas_erroneas'],
    'errores_con_seguridad' => $resumen['errores_con_seguridad'],
    'pipeline' => [
        'actas' => $resumen['actas_pipeline'],
        'actas_con_critica_falsa' => $resumen['actas_critica_falsa'],
        'actas_con_alerta_dudosa' => $resumen['actas_dudosa'],
        'actas_cuya_lectura_no_cuadra' => $resumen['actas_no_cuadran'],
        'actas_con_relectura' => $resumen['relecturas'],
        'relecturas_omitidas_sin_archivo' => $resumen['relecturas_omitidas'],
        'casillas_perturbadas' => $resumen['perturbadas'],
        'errores_testigo_no_detectados_pct' => round($pctNoDetectadas, 2),
        'casillas_perturbadas_leidas' => $resumen['perturbadas_leidas'],
        'errores_testigo_no_detectados_en_casillas_leidas_pct' => round($pctNoDetectadasLeidas, 2),
        'perturbacion_al_azar_por_acta' => $resumen['azar'],
        'al_azar_no_detectados_pct' => round($pctAzar, 2),
        'al_azar_no_detectados_en_casillas_leidas_pct' => round($pctAzarLeidas, 2),
    ],
    'precio_forzado_usd_mtok' => $precioForzado === null ? null : ['entrada' => $precioForzado[0], 'salida' => $precioForzado[1]],
    'costo_desconocido' => $hayCostoDesconocido,
    'fotos_por_proveedor' => $proveedoresUsados,
    'costo_total_usd' => round($resumen['costo_usd'], 4),
    'costo_relecturas_usd' => round($resumen['relecturas_costo_usd'], 4),
    'costo_por_acta_usd' => round($resumen['costo_usd'] / $fotosLeidas, 4),
    'tiempo_por_acta_s' => round($resumen['duracion_ms'] / 1000 / $fotosLeidas, 1),
    'cumple_criterio_de_activacion' => $activable,
    'lecturas_erroneas' => $erroneas,
    'criticas_falsas' => $criticasFalsas,
];

if ($comoJson) {
    fwrite(STDOUT, json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    exit($activable ? 0 : 1);
}

fwrite(STDOUT, "\n" . str_repeat('=', 72) . "\n");
fwrite(STDOUT, "LECTURA CRUDA\n");
fwrite(STDOUT, sprintf("Fotos evaluadas:                    %d (fallos %d, rechazadas %d)\n", $resumen['fotos'], $resumen['fallos_lector'], $resumen['rechazadas']));
fwrite(STDOUT, sprintf("Casillas:                           %d\n", $resumen['casillas']));
fwrite(STDOUT, sprintf("Precision en casillas legibles:     %.2f %%  (criterio >= 99 %%)\n", $precision));
fwrite(STDOUT, sprintf("Casillas en null o dudosas:         %.2f %%  (dudosas: %d, de ellas erroneas: %d)\n", $pctNull, $resumen['dudosas'], $resumen['dudosas_erroneas']));
fwrite(STDOUT, sprintf("Errores leidos con seguridad:       %d\n", $resumen['errores_con_seguridad']));
fwrite(STDOUT, "\nPIPELINE COMPLETO (lectura + dudosas + autoconsistencia + relectura)\n");
fwrite(STDOUT, sprintf("Alertas CRITICAL falsas por acta:   %d de %d actas con digitado correcto  (criterio: 0)\n", $resumen['actas_critica_falsa'], $resumen['actas_pipeline']));
fwrite(STDOUT, sprintf("  actas con alerta DUDOSA (WARNING): %d | lecturas que no cuadran: %d | con relectura: %d (omitidas por falta de archivo: %d)\n", $resumen['actas_dudosa'], $resumen['actas_no_cuadran'], $resumen['relecturas'], $resumen['relecturas_omitidas']));
fwrite(STDOUT, sprintf("Errores del testigo no detectados:  %.2f %% de %d casillas perturbadas (todas)\n", $pctNoDetectadas, $resumen['perturbadas']));
fwrite(STDOUT, sprintf("  solo casillas que la IA leyo:     %.2f %% de %d  (criterio <= 1 %%)\n", $pctNoDetectadasLeidas, $resumen['perturbadas_leidas']));
fwrite(STDOUT, sprintf("  una casilla al azar por acta:     %.2f %% de %d (todas), %.2f %% de %d (leidas)\n", $pctAzar, $resumen['azar'], $pctAzarLeidas, $resumen['azar_leidas']));
fwrite(STDOUT, sprintf("\nCosto: USD %.4f en total (relecturas USD %.4f), USD %.4f por acta | %s\n", $resumen['costo_usd'], $resumen['relecturas_costo_usd'], $resumen['costo_usd'] / $fotosLeidas, $textoPrecios));
if ($hayCostoDesconocido) {
    fwrite(STDOUT, "AVISO: hay lecturas sin precio configurado para su modelo: el costo es una ESTIMACION CONSERVADORA (desconocido). Configura los precios en Ajustes > IA o config/ia_precios.php.\n");
}
fwrite(STDOUT, 'Fotos por proveedor: ' . ($proveedoresUsados === [] ? '-' : implode(', ', array_map(static fn (string $k, int $n): string => "{$k}: {$n}", array_keys($proveedoresUsados), $proveedoresUsados))) . "\n");
fwrite(STDOUT, sprintf("Tiempo medio por acta:              %.1f s\n", $resumen['duracion_ms'] / 1000 / $fotosLeidas));

foreach ($erroneas as $e) {
    fwrite(STDOUT, sprintf("  ERROR    %s | %s | esperado %d, leyo %d\n", $e['foto'], $e['casilla'], $e['esperado'], $e['leido']));
}

foreach ($criticasFalsas as $c) {
    fwrite(STDOUT, sprintf("  CRITICA  %s | %s\n", $c['foto'], implode(' || ', $c['alertas'])));
}

fwrite(STDOUT, "\n" . ($activable ? "CUMPLE el criterio para activar la lectura en produccion.\n" : "NO CUMPLE el criterio para activar la lectura en produccion.\n"));
exit($activable ? 0 : 1);
