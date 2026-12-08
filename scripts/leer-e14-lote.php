<?php

declare(strict_types=1);

/**
 * Lectura IA por lotes de las actas E-14 de divulgacion (Arauca 2023), reanudable y
 * paralelizable, para guardar lecturas REALES y reutilizarlas despues sin volver a pagar
 * (simulacro del dia D: php scripts/simulacro-dia-d.php --lecturas-ia=DIR).
 *
 *   php scripts/leer-e14-lote.php --confirmar-costo --particion=1/4        # IA real (cobra)
 *   php scripts/leer-e14-lote.php --simulado --limite=5 --salida=tmp/prueba   # sin costo
 *
 * Opciones:
 *   --confirmar-costo     obligatorio para usar la IA real (cobra por cada acta)
 *   --simulado            lector falso (FakeLectorE14): sin red ni costo
 *   --directorio=DIR      PDF de divulgacion (default datos/e14_2023/e14/divulgacion), recursivo
 *   --salida=DIR          default datos/lecturas_ia_2023 (datos/ esta fuera de git)
 *   --corporacion=GOB     solo esa(s) corporacion(es) (carpeta de primer nivel; lista separada por comas: GOB,ASA). Default: todas
 *   --semilla=2023        orden aleatorio determinista: una corrida parcial es muestra de todos los municipios
 *   --particion=i/n       solo los archivos con indice % n == i-1 (lanzar n procesos en paralelo)
 *   --saldo-minimo=3      USD: se detiene limpio si el saldo del proveedor es <= este valor
 *   --proveedor-id=ID     proveedor cuyo saldo se consulta (default: el primero de la cadena de BD)
 *   --cada=10             consulta el saldo cada N actas leidas por este proceso
 *   --tope-usd=X          tope adicional por costo calculado acumulado de este proceso
 *   --limite=N            solo las N primeras actas de la lista (barajada y particionada) de este proceso
 *   --modelo=M --esfuerzo=E   ajuste del lector (como scripts/evaluar-e14.php)
 *   --reintentar-errores  vuelve a leer las actas cuyo JSON quedo con estado=error
 *
 * Por acta escribe <salida>/<ruta relativa del PDF>.lectura.json (atomico: .tmp + rename). Si el
 * archivo existe se salta (reanudable). Cada consulta de saldo agrega una linea a <salida>/saldo.log
 * (CSV) para comparar el costo real (caida de saldo) con el calculado.
 *
 * Es UNA lectura por acta. La relectura de PipelineLecturaE14 (esfuerzo alto) solo se dispara al
 * comparar con lo digitado por un testigo y aqui no hay digitado; por eso no se hace relectura.
 *
 * Se detiene limpio (sin escribir JSON de esa acta, para que se reintente al reanudar) si el
 * proveedor responde saldo insuficiente / 402, o tras 3 fallos seguidos de proveedor (429, caida).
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

use App\Services\E14\CadenaLectorE14;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\LecturaE14;
use App\Services\ProveedorIaService;
use App\Services\Simulacro\ActaPdfImagen;

set_time_limit(0);
ini_set('memory_limit', '1G');

$opciones = getopt('', [
    'confirmar-costo', 'simulado', 'corporacion::', 'directorio::', 'salida::', 'semilla::', 'particion::', 'saldo-minimo::',
    'proveedor-id::', 'cada::', 'tope-usd::', 'limite::', 'modelo::', 'esfuerzo::', 'reintentar-errores',
]);
$texto = static fn (string $k): ?string => is_string($opciones[$k] ?? null) && $opciones[$k] !== '' ? $opciones[$k] : null;
$salir = static function (string $mensaje, int $codigo = 1): never {
    fwrite(STDERR, $mensaje . "\n");
    exit($codigo);
};

$simulado = array_key_exists('simulado', $opciones);

if (!$simulado && !array_key_exists('confirmar-costo', $opciones)) {
    $salir("El lector real (Claude) cuesta dinero por cada acta.\nRepite el comando con --confirmar-costo para continuar, o usa --simulado para probar sin gastar.", 2);
}

$directorio = rtrim($texto('directorio') ?? $base . '/datos/e14_2023/e14/divulgacion', '/\\');
$dirSalida = rtrim($texto('salida') ?? $base . '/datos/lecturas_ia_2023', '/\\');
$semilla = (int) ($texto('semilla') ?? 2023);
$saldoMinimo = (float) ($texto('saldo-minimo') ?? 3);
$cada = max(1, (int) ($texto('cada') ?? 10));
$topeUsd = $texto('tope-usd') !== null ? (float) $texto('tope-usd') : null;
$limite = max(0, (int) ($texto('limite') ?? 0));
$reintentarErrores = array_key_exists('reintentar-errores', $opciones);
$particion = [1, 1];

if ($texto('particion') !== null) {
    if (preg_match('#^(\d+)/(\d+)$#', (string) $texto('particion'), $m) !== 1 || (int) $m[1] < 1 || (int) $m[2] < 1 || (int) $m[1] > (int) $m[2]) {
        $salir('--particion debe ser i/n con 1 <= i <= n (ej. 1/4).');
    }

    $particion = [(int) $m[1], (int) $m[2]];
}

$etiquetaParticion = $particion[0] . '/' . $particion[1];

if (!is_dir($directorio)) {
    $salir("No existe el directorio de PDF: {$directorio}");
}

if (!is_dir($dirSalida) && !mkdir($dirSalida, 0775, true) && !is_dir($dirSalida)) {
    $salir("No se pudo crear {$dirSalida}");
}

// ---------------------------------------------------------------------
// Lista de PDF: ordenada, barajada con semilla fija y repartida por particion
// ---------------------------------------------------------------------
$todos = [];
$raiz = str_replace('\\', '/', $directorio) . '/';

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS)) as $archivo) {
    if ($archivo->isFile() && strtolower($archivo->getExtension()) === 'pdf') {
        $todos[] = substr(str_replace('\\', '/', $archivo->getPathname()), strlen($raiz));
    }
}

sort($todos);

if ($texto('corporacion') !== null) {
    $corporaciones = array_map('strtoupper', array_filter(array_map('trim', explode(',', (string) $texto('corporacion')))));
    $todos = array_values(array_filter($todos, static fn (string $r): bool => in_array(strtoupper(explode('/', $r)[0]), $corporaciones, true)));
}

if ($todos === []) {
    $salir("No hay PDF en {$directorio}");
}

mt_srand($semilla);
shuffle($todos);

$mios = [];

foreach ($todos as $i => $rel) {
    if ($i % $particion[1] === $particion[0] - 1) {
        $mios[] = $rel;
    }
}

if ($limite > 0) {
    $mios = array_slice($mios, 0, $limite);
}

// ---------------------------------------------------------------------
// Lector (igual que scripts/evaluar-e14.php)
// ---------------------------------------------------------------------
$servicioIa = new ProveedorIaService();
$proveedorId = $texto('proveedor-id') !== null ? (int) $texto('proveedor-id') : null;

if ($simulado) {
    $lector = new FakeLectorE14(static function (string $imagen): LecturaE14 {
        $h = crc32($imagen);
        $resultados = [];
        $suma = 0;

        foreach (range(1, 5) as $id) {
            $v = ($h >> ($id * 3)) % 90;
            $suma += $v;
            $resultados[] = ['candidate_id' => $id, 'votos' => $v, 'legible' => true];
        }

        return LecturaE14::completada([
            'encabezado' => ['departamento' => 'ARAUCA', 'municipio' => null, 'zona' => null, 'puesto' => null, 'mesa' => null],
            'corporacion' => 'GOBERNACION',
            'totales' => ['sufragantes_e11' => $suma, 'votos_urna' => $suma, 'votos_incinerados' => 0, 'votos_blanco' => 0, 'votos_nulos' => 0, 'votos_no_marcados' => 0, 'suma_total' => $suma],
            'resultados' => $resultados,
            'enmendaduras' => ['presentes' => false, 'detalle' => null],
            'dudosas' => [], 'firmas_jurados' => null, 'legibilidad' => 'buena', 'observaciones' => null,
        ], 1000, 500, 0.014, 10, 'fake-e14', false, 200, 800);
    });
} else {
    $config = array_filter([
        'modelo_e14' => $texto('modelo'),
        'e14_esfuerzo' => $texto('esfuerzo'),
    ], static fn ($v): bool => is_string($v) && $v !== '');
    $cadena = $servicioIa->cadena();

    if ($proveedorId === null) {
        $id = $cadena[0]['proveedor_id'] ?? null;
        $proveedorId = is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    // Igual que produccion: cadena de respaldo y cortacircuitos.
    $lector = new CadenaLectorE14(null, null, null, null, null, array_map(static fn (array $c): array => $config + $c, $cadena));
}

/** @var LectorE14 $lector */

// ---------------------------------------------------------------------
// Saldo del proveedor
// ---------------------------------------------------------------------
$consultarSaldo = static function () use ($servicioIa, $proveedorId): ?float {
    if ($proveedorId === null) {
        return null;
    }

    try {
        $p = $servicioIa->probar($proveedorId);
    } catch (Throwable) {
        return null;
    }

    return isset($p['saldo']) && is_numeric($p['saldo']) ? (float) $p['saldo'] : null;
};

$logSaldo = static function (int $leidas, float $costoAcumulado, ?float $saldo) use ($dirSalida, $etiquetaParticion): void {
    $ruta = $dirSalida . '/saldo.log';
    $f = fopen($ruta, 'ab');

    if ($f === false) {
        return;
    }

    if (flock($f, LOCK_EX)) {
        if ((int) fstat($f)['size'] === 0) {
            fputcsv($f, ['timestamp', 'particion', 'actas_leidas_proceso', 'costo_calculado_acumulado', 'saldo_proveedor'], ',', '"', '');
        }

        fputcsv($f, [date('c'), $etiquetaParticion, $leidas, number_format($costoAcumulado, 5, '.', ''), $saldo === null ? '' : number_format($saldo, 2, '.', '')], ',', '"', '');
        fflush($f);
        flock($f, LOCK_UN);
    }

    fclose($f);
};

$saldoInicial = null;

if (!$simulado) {
    if ($proveedorId === null) {
        $salir('No se pudo determinar el proveedor para consultar el saldo (el activo usa el .env). Usa --proveedor-id=ID.');
    }

    $saldoInicial = $consultarSaldo();

    if ($saldoInicial === null) {
        $salir("El proveedor {$proveedorId} no informo el saldo: no se corre a ciegas. Verifica Ajustes > IA (soporta saldo) o usa otro --proveedor-id.");
    }

    if ($saldoInicial <= $saldoMinimo) {
        $salir(sprintf('Saldo USD %.2f <= minimo USD %.2f: no se lee nada.', $saldoInicial, $saldoMinimo), 3);
    }
}

fwrite(STDOUT, sprintf(
    "Lote E-14 | particion %s | %d de %d PDF | lector %s | salida %s%s\n",
    $etiquetaParticion, count($mios), count($todos), $lector->modelo(), $dirSalida,
    $saldoInicial !== null ? sprintf(' | saldo inicial USD %.2f (minimo %.2f)', $saldoInicial, $saldoMinimo) : ' | SIMULADO'
));

// ---------------------------------------------------------------------
// Ciclo
// ---------------------------------------------------------------------
/** Escritura atomica: .tmp y rename. */
$escribir = static function (string $destino, array $datos): void {
    $dir = dirname($destino);

    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException("No se pudo crear {$dir}");
    }

    $tmp = $destino . '.' . getmypid() . '.tmp';

    if (file_put_contents($tmp, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) === false || !rename($tmp, $destino)) {
        @unlink($tmp);

        throw new RuntimeException("No se pudo escribir {$destino}");
    }
};

$esSaldoInsuficiente = static function (Throwable $e): bool {
    for ($x = $e; $x !== null; $x = $x->getPrevious()) {
        if (($x instanceof LectorE14Exception && $x->estadoHttp === 402)
            || preg_match('/credit balance|insufficient|saldo|billing|payment required|402/i', $x->getMessage()) === 1) {
            return true;
        }
    }

    return false;
};

$cargos = ['ALC' => 'Alcaldia', 'ASA' => 'Asamblea departamental', 'CON' => 'Concejo municipal', 'GOB' => 'Gobernacion', 'JAL' => 'Junta administradora local'];
$cont = ['leidas' => 0, 'rechazadas' => 0, 'errores' => 0, 'saltadas' => 0];
$costo = 0.0;
$tokens = ['entrada' => 0, 'salida' => 0, 'cache_creacion' => 0, 'cache_lectura' => 0];
$motivoParada = null;
$fallosProveedor = 0;
$rachaErrores = 0;
$saldoActual = $saldoInicial;
$ultimoCheck = 0;
$inicio = microtime(true);

foreach ($mios as $rel) {
    $destino = $dirSalida . '/' . $rel . '.lectura.json';

    if (is_file($destino)) {
        $previo = json_decode((string) file_get_contents($destino), true);

        if (!$reintentarErrores || !is_array($previo) || ($previo['estado'] ?? '') !== 'error') {
            ++$cont['saltadas'];

            continue;
        }
    }

    $hechas = $cont['leidas'] + $cont['rechazadas'] + $cont['errores'];

    if ($hechas > 0 && $hechas % $cada === 0 && $hechas !== $ultimoCheck) {
        $ultimoCheck = $hechas;

        if (!$simulado) {
            $saldoActual = $consultarSaldo() ?? $consultarSaldo();
            $logSaldo($cont['leidas'] + $cont['rechazadas'], $costo, $saldoActual);

            if ($saldoActual === null) {
                $motivoParada = 'el proveedor dejo de informar el saldo (no se corre a ciegas)';

                break;
            }

            if ($saldoActual <= $saldoMinimo) {
                $motivoParada = sprintf('saldo USD %.2f <= minimo USD %.2f', $saldoActual, $saldoMinimo);

                break;
            }
        } else {
            $logSaldo($cont['leidas'] + $cont['rechazadas'], $costo, null);
        }
    }

    if ($topeUsd !== null && $costo >= $topeUsd) {
        $motivoParada = sprintf('tope de costo calculado alcanzado (USD %.4f >= %.4f)', $costo, $topeUsd);

        break;
    }

    $registro = ['archivo' => $rel, 'corporacion' => null, 'reg' => null, 'zona' => null, 'puesto' => null, 'mesa' => null];

    if (preg_match('#^([A-Z]{3})/(\d+)/(\d+)/(\d+)/E14_[A-Z]{3}_X_\d+_\d+_\d+_\d+_(\d+)_X_XXX\.pdf$#i', $rel, $m) === 1) {
        [$registro['corporacion'], $registro['reg'], $registro['zona'], $registro['puesto'], $registro['mesa']] = [strtoupper($m[1]), $m[2], $m[3], $m[4], $m[5]];
    }

    $contexto = ['departamento' => 'Arauca', 'cargo' => ['nombre' => $cargos[$registro['corporacion'] ?? ''] ?? null], 'candidatos' => []];

    $registro['modelo'] = $lector->modelo();
    $t0 = hrtime(true);
    $lectura = null;
    $error = null;

    $imagen = ActaPdfImagen::extraer($directorio . '/' . $rel);

    if ($imagen === null) {
        $error = 'PDF no convertible: ' . (ActaPdfImagen::$ultimoMotivo ?? 'desconocido');
    } else {
        try {
            $lectura = $lector->leer($imagen['binario'], $imagen['mime'], $contexto);
            $fallosProveedor = 0;
        } catch (LectorE14Exception $e) {
            if ($esSaldoInsuficiente($e)) {
                $motivoParada = 'el proveedor respondio saldo insuficiente / 402: ' . $e->getMessage();

                break;
            }

            $clase = CadenaLectorE14::clasificar($e);

            if ($e->caidaProveedores || $e->estadoHttp === 429 || $clase === 'transitorio' || $clase === 'auth') {
                // Fallo del proveedor, no del acta: no se guarda JSON para reintentarla al reanudar.
                if (++$fallosProveedor >= 3) {
                    $motivoParada = '3 fallos seguidos del proveedor (429 / caida): ' . $e->getMessage();

                    break;
                }

                fwrite(STDERR, "PROVEEDOR {$rel}: {$e->getMessage()}\n");
                sleep(5);

                continue;
            }

            $error = 'Lectura invalida: ' . $e->getMessage();
        } catch (Throwable $e) {
            $error = 'Error inesperado: ' . $e->getMessage();
        }
    }

    $duracionMs = (int) round((hrtime(true) - $t0) / 1_000_000);

    if ($lectura === null) {
        ++$cont['errores'];
        $registro += ['estado' => 'error', 'error' => $error, 'duracion_ms' => $duracionMs, 'leido_en' => date('c')];
        $escribir($destino, $registro);
        fwrite(STDOUT, "ERROR    {$rel}: {$error}\n");

        if (++$rachaErrores >= 20) {
            $motivoParada = '20 errores seguidos: algo esta mal (PDF o proveedor)';

            break;
        }

        continue;
    }

    $rachaErrores = 0;
    $costo += $lectura->costoUsd;
    $tokens['entrada'] += $lectura->tokensEntrada;
    $tokens['salida'] += $lectura->tokensSalida;
    $tokens['cache_creacion'] += $lectura->tokensCacheCreacion;
    $tokens['cache_lectura'] += $lectura->tokensCacheLectura;
    $lectura->rechazada ? ++$cont['rechazadas'] : ++$cont['leidas'];

    $registro += [
        'estado' => $lectura->rechazada ? 'rechazada' : 'ok',
        'motivo' => $lectura->motivoRechazo,
        'proveedor' => $lectura->origen['proveedor'] ?? null,
        'conmutada' => (bool) ($lectura->origen['conmutada'] ?? false),
        'modelo_respuesta' => $lectura->modeloRespuesta,
        'tokens' => [
            'entrada' => $lectura->tokensEntrada, 'salida' => $lectura->tokensSalida,
            'cache_creacion' => $lectura->tokensCacheCreacion, 'cache_lectura' => $lectura->tokensCacheLectura,
        ],
        'costo_usd' => $lectura->costoUsd,
        'costo_desconocido' => $lectura->costoDesconocido,
        'duracion_ms' => $duracionMs,
        'leido_en' => date('c'),
        'resultado' => $lectura->resultado,
    ];
    $escribir($destino, $registro);
    fwrite(STDOUT, sprintf(
        "%s %s (%.1fs, USD %.4f, acumulado %.4f)\n",
        $lectura->rechazada ? 'RECHAZO ' : 'OK      ', $rel, $duracionMs / 1000, $lectura->costoUsd, $costo
    ));
}

// ---------------------------------------------------------------------
// Resumen
// ---------------------------------------------------------------------
$saldoFinal = $simulado ? null : $consultarSaldo();
$leidasProceso = $cont['leidas'] + $cont['rechazadas'];
$logSaldo($leidasProceso, $costo, $saldoFinal);

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, sprintf("Particion %s | leidas %d (rechazadas %d) | errores %d | saltadas (ya hechas) %d | tiempo %.0f s\n", $etiquetaParticion, $leidasProceso, $cont['rechazadas'], $cont['errores'], $cont['saltadas'], microtime(true) - $inicio));
fwrite(STDOUT, sprintf("Tokens: entrada %d, salida %d, cache creacion %d, cache lectura %d\n", $tokens['entrada'], $tokens['salida'], $tokens['cache_creacion'], $tokens['cache_lectura']));
fwrite(STDOUT, sprintf("Costo calculado: USD %.4f%s\n", $costo, $leidasProceso > 0 ? sprintf(' (%.4f por acta)', $costo / $leidasProceso) : ''));

if (!$simulado) {
    fwrite(STDOUT, sprintf('Saldo inicial: %s | final: %s', $saldoInicial === null ? '?' : sprintf('USD %.2f', $saldoInicial), $saldoFinal === null ? '?' : sprintf('USD %.2f', $saldoFinal)));

    if ($saldoInicial !== null && $saldoFinal !== null && $leidasProceso > 0) {
        fwrite(STDOUT, sprintf(" | costo REAL por acta (caida de saldo / actas): USD %.4f (el saldo cae por TODAS las particiones en curso; ver saldo.log)", ($saldoInicial - $saldoFinal) / $leidasProceso));
    }

    fwrite(STDOUT, "\n");
}

if ($motivoParada !== null) {
    fwrite(STDOUT, "DETENIDO: {$motivoParada}\n");
    exit(4);
}

fwrite(STDOUT, "Terminado: se procesaron todas las actas de esta particion.\n");
exit(0);
