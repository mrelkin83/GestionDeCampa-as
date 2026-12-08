<?php

declare(strict_types=1);

/**
 * Reconstruye los agregados (resultados en vivo) de un departamento y un cargo desde las actas
 * VALIDADA, de abajo hacia arriba: PUESTO, COMUNA, MUNICIPIO y DEPARTAMENTO.
 *
 *   php scripts/reconstruir-agregados.php --depto=1 --cargo=1
 *
 * Opciones:
 *   --depto=ID   departamento (obligatorio)
 *   --cargo=ID   cargo electoral (obligatorio)
 *   --help       esta ayuda
 *
 * Para que sirve: los agregados de MUNICIPIO y DEPARTAMENTO se calculan sumando los del nivel de
 * abajo (AgregadosService). Si alguna vez quedaran inconsistentes (una base restaurada a medias,
 * una carga masiva hecha por SQL, una version anterior con la carrera corregida en la Fase J), este
 * script los rehace desde las actas. Es idempotente y solo escribe en precount_aggregates y
 * precount_aggregate_totales. Con un departamento grande tarda ~20 s.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$o = getopt('', ['depto:', 'cargo:', 'help']);

if (isset($o['help']) || !isset($o['depto'], $o['cargo'])) {
    $cab = (string) file_get_contents(__FILE__);
    preg_match('/\/\*\*(.*?)\*\//s', $cab, $m);
    fwrite(STDOUT, preg_replace('/^ \* ?/m', '', trim((string) ($m[1] ?? ''))) . "\n");
    exit(isset($o['help']) ? 0 : 2);
}

$base = dirname(__DIR__);
require $base . '/app/Core/Autoloader.php';
(new App\Core\Autoloader())->addNamespace('App', $base . '/app')->addFile($base . '/app/Support/helpers.php')->register();
App\Core\App::boot($base);

$departamento = (int) $o['depto'];
$cargo = (int) $o['cargo'];
$db = App\Core\Database::connection();
$servicio = new App\Services\AgregadosService();
$recalcular = new ReflectionMethod($servicio, 'recalcularAmbito');
$recalcular->setAccessible(true);

$t = microtime(true);
$puestos = 0;

foreach ($db->select('SELECT p.`id` FROM `puestos_votacion` p INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` WHERE mu.`departamento_id` = ?', [$departamento]) as $f) {
    $recalcular->invoke($servicio, 'PUESTO', (int) $f['id'], $cargo);
    ++$puestos;
}

$comunas = 0;

foreach ($db->select('SELECT DISTINCT p.`zona_electoral_id` AS id FROM `puestos_votacion` p INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` WHERE p.`zona_electoral_id` IS NOT NULL AND mu.`departamento_id` = ?', [$departamento]) as $f) {
    $recalcular->invoke($servicio, 'COMUNA', (int) $f['id'], $cargo);
    ++$comunas;
}

$municipios = 0;

foreach ($db->select('SELECT `id` FROM `municipios` WHERE `departamento_id` = ?', [$departamento]) as $f) {
    $recalcular->invoke($servicio, 'MUNICIPIO', (int) $f['id'], $cargo);
    ++$municipios;
}

$recalcular->invoke($servicio, 'DEPARTAMENTO', $departamento, $cargo);
fwrite(STDOUT, sprintf("Listo: %d puestos, %d comunas, %d municipios y el departamento %d en %.1f s.\n", $puestos, $comunas, $municipios, $departamento, microtime(true) - $t));
