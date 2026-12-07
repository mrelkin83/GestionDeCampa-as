<?php

declare(strict_types=1);

/**
 * Importa los E-14 publicados por la Registraduria (copia de divulgacion) y los
 * coteja con las actas de los testigos.
 *
 *   php scripts/cotejar-e14-oficial.php --directorio=RUTA [--corporacion=GOB|ALC] [--leer-ia --confirmar-costo]
 *
 * Recorre RUTA (recursivo) buscando PDF con el nombre de la Registraduria
 *   E14_GOB_X_40_001_001_01_001_X_XXX.pdf = corporacion, departamento, municipio,
 *   zona, puesto y mesa (codigos de la Registraduria),
 * extrae la imagen de cada uno, decodifica su QR y lo guarda en `e14_oficiales`
 * (huella del formulario). Al guardar, coteja las actas que ya existan de esa
 * mesa: E14_NO_COINCIDE_OFICIAL si la foto del testigo es de otro formulario.
 *
 * Con --leer-ia --confirmar-costo ademas lee los votos del oficial con el lector
 * de IA configurado (TIENE COSTO por PDF) para poder cotejar casilla a casilla
 * (VOTOS_DIFIEREN_PUBLICACION). --leer-ia sin --confirmar-costo no hace nada.
 *
 * Es idempotente: reimportar actualiza por mesa y corporacion y no vuelve a
 * leer con IA un PDF que ya se leyo.
 *
 * Los PDF son datos oficiales pesados: NO se copian a git ni a la base.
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

App\Core\App::boot($base);

use App\Core\Database;
use App\Models\PrecountRecord;
use App\Services\Autenticidad\CodigosE14Service;
use App\Services\Autenticidad\CotejoOficialService;
use App\Services\E14\LecturaActaService;
use App\Services\E14\PipelineLecturaE14;
use App\Services\Simulacro\ActaPdfImagen;

$opciones = getopt('', ['directorio:', 'corporacion::', 'leer-ia', 'confirmar-costo', 'ayuda']);

if (isset($opciones['ayuda']) || !is_string($opciones['directorio'] ?? null)) {
    fwrite(STDERR, "Uso: php scripts/cotejar-e14-oficial.php --directorio=RUTA [--corporacion=GOB|ALC] [--leer-ia --confirmar-costo]\n");
    exit(isset($opciones['ayuda']) ? 0 : 64);
}

$directorio = rtrim((string) $opciones['directorio'], '/\\');

if (!is_dir($directorio)) {
    fwrite(STDERR, "No existe el directorio: {$directorio}\n");
    exit(66);
}

$corporacion = isset($opciones['corporacion']) && is_string($opciones['corporacion']) ? strtoupper($opciones['corporacion']) : null;

if ($corporacion !== null && !in_array($corporacion, ['GOB', 'ALC'], true)) {
    fwrite(STDERR, "--corporacion debe ser GOB o ALC.\n");
    exit(64);
}

$leerIa = array_key_exists('leer-ia', $opciones);

if ($leerIa && !array_key_exists('confirmar-costo', $opciones)) {
    fwrite(STDERR, "--leer-ia tiene costo por cada PDF (llamada al proveedor de IA). Repita con --confirmar-costo para aceptarlo.\n");
    exit(64);
}

$cotejo = new CotejoOficialService();
$codigos = new CodigosE14Service();
$lecturas = $leerIa ? new LecturaActaService() : null;

$archivos = [];
$iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS));

foreach ($iterador as $archivo) {
    if ($archivo instanceof SplFileInfo && $archivo->isFile() && strtolower($archivo->getExtension()) === 'pdf') {
        $archivos[] = $archivo->getPathname();
    }
}

sort($archivos);

$cuenta = [
    'pdf' => count($archivos), 'omitidos_nombre' => 0, 'mesa_no_encontrada' => 0, 'sin_imagen' => 0,
    'qr_valido' => 0, 'qr_no_leido' => 0, 'guardados_nuevos' => 0, 'actualizados' => 0,
    'actas_cotejadas' => 0, 'leidos_ia' => 0, 'errores_ia' => 0,
];
$sinMesa = [];
$inicio = microtime(true);

foreach ($archivos as $ruta) {
    $nombre = basename($ruta);
    $partes = CotejoOficialService::parsearNombre($nombre);

    if ($partes === null || ($corporacion !== null && $partes['corporacion'] !== $corporacion)) {
        ++$cuenta['omitidos_nombre'];

        continue;
    }

    $mesaId = $cotejo->resolverMesa($partes);

    if ($mesaId === null) {
        ++$cuenta['mesa_no_encontrada'];
        $sinMesa[] = $nombre;

        continue;
    }

    $imagen = ActaPdfImagen::extraer($ruta);

    if ($imagen === null) {
        ++$cuenta['sin_imagen'];
        fwrite(STDERR, "{$nombre}: " . (ActaPdfImagen::$ultimoMotivo ?? 'sin imagen') . "\n");

        continue;
    }

    $qr = $codigos->leer((string) $imagen['binario']);
    $qr['qr_valido'] ? ++$cuenta['qr_valido'] : ++$cuenta['qr_no_leido'];

    $sha = (string) hash_file('sha256', $ruta);
    $votos = null;

    if ($lecturas !== null) {
        $previo = Database::connection()->selectOne(
            'SELECT `sha256_pdf`, `leido_ia` FROM `e14_oficiales` WHERE `mesa_id` = ? AND `corporacion` = ?',
            [$mesaId, $partes['corporacion']]
        );
        $yaLeido = $previo !== null && (int) $previo['leido_ia'] === 1 && $previo['sha256_pdf'] === $sha;
        $cargoId = $cotejo->cargoDeMesa($mesaId, $partes['corporacion']);

        if (!$yaLeido && $cargoId === null) {
            fwrite(STDERR, "{$nombre}: no hay un cargo de {$partes['corporacion']} para esta mesa; no se leen los votos.\n");
        } elseif (!$yaLeido) {
            try {
                $contexto = $lecturas->construirContexto(new PrecountRecord(['polling_table_id' => $mesaId, 'election_position_id' => $cargoId]));
                $lectura = $lecturas->lector()->leer((string) $imagen['binario'], (string) $imagen['mime'], $contexto);

                if ($lectura->rechazada || $lectura->resultado === null) {
                    throw new RuntimeException('La IA rechazo la imagen: ' . ($lectura->motivoRechazo ?? 'sin motivo'));
                }

                $votos = PipelineLecturaE14::normalizar($lectura->resultado, $contexto);
                ++$cuenta['leidos_ia'];
            } catch (Throwable $e) {
                ++$cuenta['errores_ia'];
                fwrite(STDERR, "{$nombre}: lectura con IA fallida: " . $e->getMessage() . "\n");
            }
        }
    }

    $guardado = $cotejo->guardarOficial($mesaId, $partes['corporacion'], $nombre, $sha, $qr, $votos);
    $guardado['nuevo'] ? ++$cuenta['guardados_nuevos'] : ++$cuenta['actualizados'];
    $cuenta['actas_cotejadas'] += $guardado['cotejadas'];
}

echo "E-14 oficiales procesados en {$directorio}\n";

foreach ($cuenta as $clave => $valor) {
    echo str_pad($clave, 20) . $valor . "\n";
}

if ($sinMesa !== []) {
    echo 'Sin mesa en la base (importe antes la DIVIPOL): ' . implode(', ', array_slice($sinMesa, 0, 5)) . (count($sinMesa) > 5 ? ' ...' : '') . "\n";
}

printf("Tiempo: %.1f s\n", microtime(true) - $inicio);
exit($cuenta['errores_ia'] > 0 ? 1 : 0);
