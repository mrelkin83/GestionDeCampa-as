<?php

declare(strict_types=1);

/**
 * Prueba de las semillas DANE: departamentos (02) y los 1.122 municipios (03).
 *
 * Las demas suites borran estas tablas y trabajan con sus propios datos, asi
 * que aqui se cargan los archivos .sql tal cual y se verifican: cifras, codigos
 * unicos y bien formados, municipios de referencia, idempotencia sin pisar
 * lo que otro proceso haya guardado, y que el SQL coincida con el CSV del DANE
 * del que sale (scripts/generar-seed-municipios.php).
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Database;

$app = App::boot($base);
$db = Database::connection();

$pasa = 0;
$falla = 0;

function comprobar(string $titulo, bool $ok, string $detalle = ''): void
{
    global $pasa, $falla;

    if ($ok) {
        ++$pasa;
        echo "  OK    {$titulo}\n";
    } else {
        ++$falla;
        echo "  FALLA {$titulo}" . ($detalle === '' ? '' : " -> {$detalle}") . "\n";
    }
}

function cuenta(string $tabla, string $donde = '1 = 1', array $params = []): int
{
    global $db;

    return (int) $db->selectOne("SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}", $params)['n'];
}

function cargarSemillas(): void
{
    global $db, $base;

    foreach (['02_departamentos_dane.sql', '03_municipios_dane.sql'] as $semilla) {
        $db->pdo()->exec((string) file_get_contents($base . '/database/seeds/' . $semilla));
    }
}

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'precount_aggregates', 'precount_records', 'mesa_cargo_status', 'testigo_asignaciones',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

// =====================================================================
echo "=== 1. Carga de las semillas ===\n";

cargarSemillas();
comprobar('hay 33 departamentos', cuenta('departamentos') === 33);
comprobar('hay 1.122 municipios (DIVIPOLA, mas de 1.100)', cuenta('municipios') === 1122 && cuenta('municipios') > 1100);
comprobar('no hay codigos de municipio repetidos', (int) $db->selectOne('SELECT COUNT(DISTINCT codigo) AS n FROM municipios')['n'] === 1122);
comprobar('todos los codigos tienen 5 digitos, y el departamento y el municipio son su prefijo y su sufijo',
    cuenta('municipios', "codigo NOT REGEXP '^[0-9]{5}$' OR codigo <> CONCAT(codigo_departamento, codigo_municipio)") === 0);
comprobar('cada municipio apunta al departamento de su codigo', (int) $db->selectOne(
    'SELECT COUNT(*) AS n FROM municipios m LEFT JOIN departamentos d ON d.id = m.departamento_id WHERE d.id IS NULL OR d.codigo <> m.codigo_departamento'
)['n'] === 0);
comprobar('los 33 departamentos tienen municipios', (int) $db->selectOne('SELECT COUNT(DISTINCT departamento_id) AS n FROM municipios')['n'] === 33);

// =====================================================================
echo "=== 2. Municipios de referencia ===\n";

$nombre = static fn (string $codigo): ?string => $db->selectOne('SELECT nombre FROM municipios WHERE codigo = ?', [$codigo])['nombre'] ?? null;
comprobar('05001 es Medellin (con tilde)', $nombre('05001') === 'Medellín');
comprobar('11001 es Bogota, D.C.', $nombre('11001') === 'Bogotá, D.C.');
comprobar('88001 es San Andres', $nombre('88001') === 'San Andrés');
comprobar('el nombre oficial del DANE se conserva en mayusculas', ($db->selectOne("SELECT nombre_oficial FROM municipios WHERE codigo = '05001'")['nombre_oficial'] ?? '') === 'MEDELLÍN');
comprobar('los articulos van en minuscula: El Carmen de Viboral', $nombre('05148') === 'El Carmen de Viboral');
comprobar('Arauca (81) tiene sus 7 municipios', implode(',', array_column($db->select("SELECT codigo FROM municipios WHERE codigo_departamento = '81' ORDER BY codigo"), 'codigo')) === '81001,81065,81220,81300,81591,81736,81794');
comprobar('las areas no municipalizadas son 18 y van como corregimiento', cuenta('municipios', "tipo = 'corregimiento'") === 18 && cuenta('municipios', "tipo = 'municipio'") === 1104);
comprobar('guarda las coordenadas de la cabecera en metadata', abs((float) $db->selectOne("SELECT JSON_EXTRACT(metadata, '\$.latitud') AS v FROM municipios WHERE codigo = '05001'")['v'] - 6.246631) < 0.000001
    && abs((float) $db->selectOne("SELECT JSON_EXTRACT(metadata, '\$.longitud') AS v FROM municipios WHERE codigo = '05001'")['v'] + 75.581775) < 0.000001);
comprobar('y el tipo del DANE (Isla para San Andres)', ($db->selectOne("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, '\$.tipo_dane')) AS v FROM municipios WHERE codigo = '88001'")['v'] ?? '') === 'Isla');

// =====================================================================
echo "=== 3. Idempotencia ===\n";

$db->affectingStatement("UPDATE municipios SET codigo_registraduria = '01001', poblacion = 2500000, metadata = JSON_SET(metadata, '\$.propio', 1) WHERE codigo = '05001'");
$db->affectingStatement("UPDATE municipios SET nombre = 'Nombre cambiado' WHERE codigo = '05002'");
cargarSemillas();
cargarSemillas();
comprobar('cargarlas de nuevo no duplica nada', cuenta('municipios') === 1122 && cuenta('departamentos') === 33);
comprobar('no pisa codigo_registraduria, poblacion ni claves propias de metadata', cuenta('municipios', "codigo = '05001' AND codigo_registraduria = '01001' AND poblacion = 2500000 AND JSON_EXTRACT(metadata, '\$.propio') = 1") === 1);
comprobar('si restaura el nombre oficial de la semilla', $nombre('05002') === 'Abejorral');

// =====================================================================
echo "=== 4. El SQL sale del CSV del DANE ===\n";

$csv = $base . '/database/seeds/data/divipola_municipios_dane_2024.csv';
$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'semilla-test-' . bin2hex(random_bytes(4));
mkdir($temporal, 0775, true);
$generado = $temporal . DIRECTORY_SEPARATOR . 'municipios.sql';
$salida = [];
$codigo = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/scripts/generar-seed-municipios.php') . ' ' . escapeshellarg($csv) . ' ' . escapeshellarg($generado) . ' 2>&1', $salida, $codigo);
comprobar('el generador corre sin errores', $codigo === 0 && is_file($generado), implode(' | ', $salida));
comprobar('el SQL generado es identico a la semilla versionada', is_file($generado) && file_get_contents($generado) === file_get_contents($base . '/database/seeds/03_municipios_dane.sql'));

$filasCsv = max(0, count(file($csv, FILE_SKIP_EMPTY_LINES)) - 1);
comprobar('el CSV tiene 1.122 filas de datos', $filasCsv === 1122, (string) $filasCsv);

$malo = $temporal . DIRECTORY_SEPARATOR . 'malo.csv';
file_put_contents($malo, "cod_dpto,dpto,cod_mpio,nom_mpio,tipo,longitud,latitud\n05,ANTIOQUIA,05001,MEDELLIN,Municipio,\"-75,5\",\"6,2\"\n05,ANTIOQUIA,05001,OTRO,Municipio,\"-75,5\",\"6,2\"\n");
$salidaMala = [];
$codigoMalo = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/scripts/generar-seed-municipios.php') . ' ' . escapeshellarg($malo) . ' ' . escapeshellarg($temporal . DIRECTORY_SEPARATOR . 'malo.sql') . ' 2>&1', $salidaMala, $codigoMalo);
comprobar('el generador rechaza un CSV con codigos repetidos y no escribe SQL', $codigoMalo !== 0 && !is_file($temporal . DIRECTORY_SEPARATOR . 'malo.sql') && str_contains(implode(' ', $salidaMala), 'duplicado'), implode(' | ', $salidaMala));

foreach (glob($temporal . '/*') ?: [] as $archivo) {
    @unlink($archivo);
}
@rmdir($temporal);

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";

exit($falla === 0 ? 0 : 1);
