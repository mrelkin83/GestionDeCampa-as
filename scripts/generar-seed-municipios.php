<?php

declare(strict_types=1);

/**
 * Genera database/seeds/03_municipios_dane.sql a partir del CSV DIVIPOLA del DANE.
 *
 *   php scripts/generar-seed-municipios.php [csv_entrada] [sql_salida]
 *
 * Por omision lee database/seeds/data/divipola_municipios_dane_2024.csv (ver el
 * README de esa carpeta) y escribe la semilla. El CSV es dato externo: cada
 * campo se valida y una fila mal formada aborta la generacion en lugar de
 * producir SQL a medias. Solo se ejecuta por linea de comandos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$raiz = dirname(__DIR__);
$entrada = $argv[1] ?? $raiz . '/database/seeds/data/divipola_municipios_dane_2024.csv';
$salida = $argv[2] ?? $raiz . '/database/seeds/03_municipios_dane.sql';

/** Particulas que van en minuscula dentro de un nombre propio. */
const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e'];

/** 'SAN ANDRES DE TUMACO' => 'San Andres de Tumaco'; conserva 'D.C.'. */
function titulo(string $texto): string
{
    $partes = preg_split('/(\s+|-)/u', mb_strtolower($texto, 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE);
    $salida = '';
    $indice = 0;

    foreach ($partes as $parte) {
        if ($parte === '' || preg_match('/^(\s+|-)$/u', $parte) === 1) {
            $salida .= $parte;

            continue;
        }

        $salida .= ($indice > 0 && in_array($parte, PARTICULAS, true))
            ? $parte
            : mb_strtoupper(mb_substr($parte, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($parte, 1, null, 'UTF-8');
        ++$indice;
    }

    return str_replace('D.c.', 'D.C.', $salida);
}

function literal(string $texto): string
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "''"], $texto) . "'";
}

function decimal(string $texto): ?float
{
    $texto = str_replace(',', '.', trim($texto));

    return is_numeric($texto) ? (float) $texto : null;
}

$manejador = fopen($entrada, 'rb');

if ($manejador === false) {
    fwrite(STDERR, "No se pudo abrir {$entrada}\n");
    exit(1);
}

$filas = [];
$vistos = [];
$linea = 0;

// Columnas: cod_dpto, dpto, cod_mpio, nom_mpio, tipo, longitud, latitud.
while (($f = fgetcsv($manejador, 0, ',', '"', '')) !== false) {
    ++$linea;

    if ($linea === 1) {
        continue;
    }

    if ($f === [null] || count($f) < 7) {
        fwrite(STDERR, "Fila {$linea}: se esperaban 7 columnas.\n");
        exit(1);
    }

    [$dpto, , $codigo, $nombre, $tipoDane, $longitud, $latitud] = array_map('trim', $f);

    if (preg_match('/^\d{2}$/', $dpto) !== 1 || preg_match('/^\d{5}$/', $codigo) !== 1 || substr($codigo, 0, 2) !== $dpto) {
        fwrite(STDERR, "Fila {$linea}: codigos invalidos ({$dpto} / {$codigo}).\n");
        exit(1);
    }

    if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100 || !in_array($tipoDane, ['Municipio', 'Isla', 'Área no municipalizada'], true)) {
        fwrite(STDERR, "Fila {$linea}: nombre o tipo invalido.\n");
        exit(1);
    }

    if (isset($vistos[$codigo])) {
        fwrite(STDERR, "Fila {$linea}: codigo duplicado {$codigo}.\n");
        exit(1);
    }

    $vistos[$codigo] = true;
    $filas[] = compact('dpto', 'codigo', 'nombre', 'tipoDane', 'longitud', 'latitud') + ['depto_nombre' => trim($f[1])];
}

fclose($manejador);
usort($filas, static fn (array $a, array $b): int => strcmp($a['codigo'], $b['codigo']));

$sql = "-- =====================================================================\n"
    . "-- Municipios de Colombia con codigo DANE (DIVIPOLA)\n"
    . "-- =====================================================================\n--\n"
    . "-- ARCHIVO GENERADO: no se edita a mano. Regenerar con\n"
    . "--   php scripts/generar-seed-municipios.php\n"
    . "--\n"
    . "-- Fuente: DANE, \"DIVIPOLA - Codigos municipios\" (datos.gov.co, gdxc-w37w),\n"
    . "-- corte al 30/12/2024, copiada en database/seeds/data/ (ver su README).\n--\n"
    . '-- ' . count($filas) . " municipios, islas y areas no municipalizadas de los 33 departamentos\n"
    . "-- sembrados por 02_departamentos_dane.sql (por eso este archivo va despues).\n--\n"
    . "-- Columnas:\n"
    . "--   nombre         nombre en formato de titulo (Medellin, Bogota, D.C.)\n"
    . "--   nombre_oficial nombre tal como lo publica el DANE (mayusculas)\n"
    . "--   tipo           'municipio'; las areas no municipalizadas (corregimientos\n"
    . "--                  departamentales) usan 'corregimiento' (la columna es VARCHAR(20))\n"
    . "--   metadata       {tipo_dane, latitud, longitud} de la cabecera, fusionado\n"
    . "--                  con lo que la fila ya tuviera\n--\n"
    . "-- El importador de DIVIPOL resuelve los municipios de la Registraduria por\n"
    . "-- nombre contra nombre y nombre_oficial de esta tabla.\n--\n"
    . "-- Idempotente: INSERT ... ON DUPLICATE KEY UPDATE sobre la clave unica `codigo`.\n"
    . "-- No toca codigo_registraduria, poblacion ni los datos que cargue otro proceso.\n"
    . "-- =====================================================================\n\nSET NAMES utf8mb4;\n";

$actual = '';

foreach ($filas as $r) {
    if ($r['dpto'] !== $actual) {
        $actual = $r['dpto'];
        $sql .= "\n-- {$actual} " . titulo($r['depto_nombre']) . "\n";
    }

    $codigo = $r['codigo'];
    $tipo = $r['tipoDane'] === 'Área no municipalizada' ? 'corregimiento' : 'municipio';
    $meta = ['tipo_dane' => $r['tipoDane']];

    if (($lat = decimal($r['latitud'])) !== null) {
        $meta['latitud'] = $lat;
    }

    if (($lng = decimal($r['longitud'])) !== null) {
        $meta['longitud'] = $lng;
    }

    $sql .= 'INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)' . "\n"
        . "SELECT '{$codigo}', '{$r['dpto']}', '" . substr($codigo, 2, 3) . "', " . literal(titulo($r['nombre'])) . ', ' . literal($r['nombre'])
        . ", d.`id`, '{$tipo}', " . literal((string) json_encode($meta, JSON_UNESCAPED_UNICODE)) . ", NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '{$r['dpto']}'\n"
        . "ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),\n"
        . "    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();\n";
}

file_put_contents($salida, $sql);
echo count($filas) . " municipios escritos en {$salida}\n";
