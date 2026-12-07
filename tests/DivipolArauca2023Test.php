<?php

declare(strict_types=1);

/**
 * Prueba del archivo registraduria_mesas_arauca_2023.csv (perfil detalle_mesas).
 *
 * Escenario A: importacion directa (perfil detectado, municipios con codigo de
 * la Registraduria, puestos, mesas, codigos de puesto) e idempotencia.
 * Escenario B: reconciliacion con la DIVIPOLE 2023 (puestos con codigo
 * sintetico, sin mesas) y luego el detalle por mesa.
 *
 * Solo toca datos de Arauca (DANE 81xxx) y la importacion/usuario que crea.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Models\DivipolImportacion;
use App\Models\Role;
use App\Models\User;
use App\Services\Divipol\PerfilesDivipol;
use App\Services\DivipolImportService;

$app = App::boot($base);
$db = Database::connection();

$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'divipol-arauca-test-' . bin2hex(random_bytes(4));
mkdir($temporal . DIRECTORY_SEPARATOR . 'subidos', 0775, true);
Config::set('divipol.directorio', $temporal . DIRECTORY_SEPARATOR . 'subidos');

register_shutdown_function(static function () use ($temporal): void {
    foreach (glob($temporal . '/{,subidos/}*', GLOB_BRACE) ?: [] as $archivo) {
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }

    @rmdir($temporal . '/subidos');
    @rmdir($temporal);
});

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

/** @return array<string, int> */
function contadores(DivipolImportacion $i, string $entidad): array
{
    return $i->getAttribute('resumen')['entidades'][$entidad];
}

// ---------------------------------------------------------------------
// Datos de partida
// ---------------------------------------------------------------------

/** Municipios de Arauca: DANE (5) => [codigo Registraduria, nombre DANE]. */
const MUNICIPIOS = [
    '81001' => ['001', 'Arauca'],
    '81794' => ['005', 'Tame'],
    '81065' => ['010', 'Arauquita'],
    '81220' => ['015', 'Cravo Norte'],
    '81300' => ['017', 'Fortul'],
    '81591' => ['020', 'Puerto Rondón'],
    '81736' => ['025', 'Saravena'],
];

/** Borra solo lo de Arauca (puestos, mesas, zonas, municipios y departamento 81) y lo vuelve a sembrar. */
function reiniciarArauca(bool $sembrar = true): void
{
    global $db;

    $db->affectingStatement("DELETE FROM mesas WHERE puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')");
    $db->affectingStatement("DELETE FROM puestos_votacion WHERE codigo LIKE '81%' OR municipio_id IN (SELECT id FROM municipios WHERE codigo_departamento = '81')");
    $db->affectingStatement("DELETE FROM zonas_electorales WHERE municipio_id IN (SELECT id FROM municipios WHERE codigo_departamento = '81')");
    $db->affectingStatement("DELETE FROM municipios WHERE codigo_departamento = '81'");
    $db->affectingStatement("DELETE FROM departamentos WHERE codigo = '81'");

    if (!$sembrar) {
        return;
    }

    $db->affectingStatement("INSERT INTO departamentos (codigo, nombre, created_at, updated_at) VALUES ('81', 'Arauca', NOW(), NOW())");
    foreach (MUNICIPIOS as $codigo => [, $nombre]) {
        $codigo = (string) $codigo;
        $db->affectingStatement(
            'INSERT INTO municipios (codigo, codigo_departamento, codigo_municipio, nombre, departamento_id, tipo, created_at, updated_at)'
            . " VALUES (?, '81', ?, ?, (SELECT id FROM departamentos WHERE codigo = '81'), 'municipio', NOW(), NOW())",
            [$codigo, substr($codigo, 2), $nombre]
        );
    }
}

reiniciarArauca();

$correoAdmin = 'admin-arauca@plataforma.test';
$db->affectingStatement('DELETE FROM users WHERE email = ?', [$correoAdmin]);
$admin = User::create([
    'email' => $correoAdmin, 'password' => Hash::make('ClaveSegura123'),
    'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC',
    'document_number' => '1000000991', 'role_id' => Role::where('name', 'admin_campana')->first()->getKey(), 'is_active' => true,
]);

$servicio = new DivipolImportService();

function importar(string $ruta, ?string $perfil, string $modo): DivipolImportacion
{
    global $servicio, $admin;

    $importacion = $servicio->registrar($admin, [
        'name' => basename($ruta), 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK,
    ], $perfil, $modo);

    return $servicio->procesar((int) $importacion->getKey());
}

function limpiarTodo(): void
{
    global $db, $correoAdmin;

    reiniciarArauca(false);
    $db->affectingStatement('DELETE FROM divipol_importaciones WHERE user_id IN (SELECT id FROM users WHERE email = ?)', [$correoAdmin]);
    $db->affectingStatement('DELETE FROM users WHERE email = ?', [$correoAdmin]);
}

$fuentes = $base . '/database/seeds/data';
$csvMesas = $fuentes . '/registraduria_mesas_arauca_2023.csv';

// Lo esperado, calculado desde el propio CSV.
$esperado = ['mesas' => 0, 'porMunicipio' => [], 'puestos' => []];
$fh = fopen($csvMesas, 'rb');
fgetcsv($fh, 0, ',', '"', '');
while (($f = fgetcsv($fh, 0, ',', '"', '')) !== false) {
    if (count($f) < 6) {
        continue;
    }

    $mun = substr($f[1], 0, 3);
    ++$esperado['mesas'];
    $esperado['porMunicipio'][$mun] = ($esperado['porMunicipio'][$mun] ?? 0) + 1;
    $esperado['puestos'][$mun . '|' . $f[2] . '|' . $f[3]] = true;
}
fclose($fh);

$dane = [];
foreach (MUNICIPIOS as $codigo => [$reg]) {
    $dane[$reg] = (string) $codigo;
}

// =====================================================================
echo "=== A. Detalle por mesa de Arauca 2023 ===\n";

comprobar('el CSV tiene 675 mesas y 69 puestos', $esperado['mesas'] === 675 && count($esperado['puestos']) === 69, $esperado['mesas'] . '/' . count($esperado['puestos']));

$a = importar($csvMesas, null, 'real');
$r = $a->getAttribute('resumen');
comprobar('detecta el perfil detalle_mesas', $a->getAttribute('perfil') === 'detalle_mesas', (string) $a->getAttribute('perfil'));
comprobar('termina completada', $a->getAttribute('estado') === 'completada', (string) $a->getAttribute('estado'));
comprobar('0 filas con error', $r['filas_con_error'] === 0, json_encode(array_slice($a->getAttribute('errores_detalle') ?? [], 0, 3)));

$codigosOk = true;
foreach (MUNICIPIOS as $codigo => [$reg]) {
    $codigo = (string) $codigo;
    // codigo_registraduria = departamento (2) + municipio (3), como '01001' en los demas perfiles.
    $codigosOk = $codigosOk && cuenta('municipios', 'codigo = ? AND codigo_registraduria = ?', [$codigo, '40' . $reg]) === 1;
}

comprobar('los 7 municipios quedan con su codigo_registraduria', $codigosOk);
comprobar('el departamento Arauca guarda codigo_registraduria 40', cuenta('departamentos', "codigo = '81' AND codigo_registraduria = '40'") === 1);
comprobar('no se crean municipios nuevos', cuenta('municipios', "codigo_departamento = '81'") === 7);
comprobar('69 puestos en Arauca', cuenta('puestos_votacion', "codigo LIKE '81%'") === 69, (string) cuenta('puestos_votacion', "codigo LIKE '81%'"));
comprobar('675 mesas en Arauca', cuenta('mesas', "puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')") === 675);

$porMunOk = true;
$detalleMun = [];
foreach ($esperado['porMunicipio'] as $reg => $n) {
    $real = cuenta('mesas', 'puesto_votacion_id IN (SELECT p.id FROM puestos_votacion p JOIN municipios m ON m.id = p.municipio_id WHERE m.codigo = ?)', [$dane[$reg]]);
    $detalleMun[] = "{$reg}={$real}/{$n}";
    $porMunOk = $porMunOk && $real === $n;
}

comprobar('mesas por municipio iguales al CSV', $porMunOk, implode(' ', $detalleMun));
comprobar('codigo de puesto = DANE + ZZ + PP (Tame zona 01 puesto 01 = 817940101)', cuenta('puestos_votacion', "codigo = '817940101'") === 1);
comprobar('todos los codigos de puesto tienen 9 caracteres y empiezan por su DANE', cuenta('puestos_votacion', "codigo LIKE '81%' AND CHAR_LENGTH(codigo) = 9 AND codigo LIKE CONCAT((SELECT codigo FROM municipios WHERE id = municipio_id), '%')") === 69);
comprobar('mesas con numero de 3 digitos (001...)', cuenta('mesas', "numero NOT REGEXP '^[0-9]{3}$' AND puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')") === 0
    && cuenta('mesas', "numero = '001' AND puesto_votacion_id = (SELECT id FROM puestos_votacion WHERE codigo = '817940101')") === 1);
comprobar('numero_mesas de cada puesto coincide con sus mesas', cuenta('puestos_votacion', "codigo LIKE '81%' AND numero_mesas <> (SELECT COUNT(*) FROM mesas WHERE puesto_votacion_id = puestos_votacion.id)") === 0);
comprobar('ningun puesto de Arauca es sintetico', cuenta('puestos_votacion', "codigo LIKE '81%' AND JSON_EXTRACT(metadata, '\$.codigo_sintetico') = true") === 0);

echo "=== C. Idempotencia ===\n";

$segunda = importar($csvMesas, null, 'real');
comprobar('reimportar no crea puestos ni mesas', contadores($segunda, 'puestos')['creados'] === 0 && contadores($segunda, 'mesas')['creados'] === 0, json_encode($segunda->getAttribute('resumen')['entidades']));
comprobar('siguen 69 puestos y 675 mesas', cuenta('puestos_votacion', "codigo LIKE '81%'") === 69
    && cuenta('mesas', "puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')") === 675);

// =====================================================================
echo "=== B. Reconciliacion con la DIVIPOLE 2023 ===\n";

reiniciarArauca();

$origen = fopen($fuentes . '/divipole_puestos_2023.csv', 'rb');
$cabecera = fgetcsv($origen, 0, ',', '"', '');
$filas = [];
while (($f = fgetcsv($origen, 0, ',', '"', '')) !== false) {
    if (($f[0] ?? '') === 'ARAUCA') {
        $filas[] = $f;
    }
}
fclose($origen);

$rutaDivipole = $temporal . DIRECTORY_SEPARATOR . 'divipole_arauca.csv';
$salida = fopen($rutaDivipole, 'wb');
fputcsv($salida, $cabecera, ',', '"', '');
foreach ($filas as $f) {
    fputcsv($salida, $f, ',', '"', '');
}
fclose($salida);

comprobar('la DIVIPOLE trae 69 filas de Arauca', count($filas) === 69, (string) count($filas));

// Lo que trajo la DIVIPOLE por puesto (clave: municipio + nombre normalizado).
$colDir = array_search('DIRECCIÓN', $cabecera, true);
$colLat = array_search('LATITUD', $cabecera, true);
$colLon = array_search('LONGITUD', $cabecera, true);
$divipole = [];
foreach ($filas as $f) {
    $divipole[PerfilesDivipol::normalizarNombre($f[1]) . '|' . PerfilesDivipol::normalizarNombre($f[2])] = $f;
}

$d = importar($rutaDivipole, null, 'real');
comprobar('detecta divipole_2023 y termina completada', $d->getAttribute('perfil') === 'divipole_2023' && $d->getAttribute('estado') === 'completada', (string) $d->getAttribute('perfil') . '/' . (string) $d->getAttribute('estado'));
comprobar('crea 69 puestos sinteticos y ninguna mesa', cuenta('puestos_votacion', "codigo LIKE '81%' AND JSON_EXTRACT(metadata, '\$.codigo_sintetico') = true") === 69
    && cuenta('mesas', "puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')") === 0,
    cuenta('puestos_votacion', "codigo LIKE '81%'") . ' puestos, ' . $d->getAttribute('resumen')['filas_con_error'] . ' errores');

$b = importar($csvMesas, null, 'real');
comprobar('el detalle por mesa se completa sin errores', $b->getAttribute('estado') === 'completada' && $b->getAttribute('resumen')['filas_con_error'] === 0,
    json_encode(array_slice($b->getAttribute('errores_detalle') ?? [], 0, 3)));
comprobar('quedan exactamente 69 puestos (sin duplicados)', cuenta('puestos_votacion', "codigo LIKE '81%'") === 69, (string) cuenta('puestos_votacion', "codigo LIKE '81%'"));
comprobar('ninguno conserva codigo_sintetico', cuenta('puestos_votacion', "codigo LIKE '81%' AND JSON_EXTRACT(metadata, '\$.codigo_sintetico') = true") === 0);
comprobar('todos tienen codigo real (DANE + ZZ + PP)', cuenta('puestos_votacion', "codigo LIKE '81%' AND codigo NOT LIKE '%S%'") === 69 && cuenta('puestos_votacion', "codigo = '817940101'") === 1);
comprobar('675 mesas', cuenta('mesas', "puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE '81%')") === 675);

$sinDireccion = 0;
$conservan = 0;
$esperadoConserva = 0;
$fallos = [];
foreach ($db->select("SELECT p.nombre, p.direccion, p.latitud, p.longitud, m.nombre AS municipio FROM puestos_votacion p JOIN municipios m ON m.id = p.municipio_id WHERE p.codigo LIKE '81%'") as $p) {
    $clave = PerfilesDivipol::normalizarNombre((string) $p['municipio']) . '|' . PerfilesDivipol::normalizarNombre((string) $p['nombre']);
    $f = $divipole[$clave] ?? null;
    if ($f === null) {
        $fallos[] = 'sin fila DIVIPOLE: ' . $p['nombre'];
        continue;
    }

    $dir = trim((string) $f[$colDir]);
    $lat = trim((string) $f[$colLat]);
    $lon = trim((string) $f[$colLon]);
    if ($dir === '' && $lat === '') {
        ++$sinDireccion;
        continue;
    }

    ++$esperadoConserva;
    $okDir = $dir === '' || trim((string) $p['direccion']) === $dir;
    // Una coordenada fuera de Colombia (p. ej. 6196530000000000 en PUERTO SAN SALVADOR) el importador la deja NULL: no se exige.
    $latValida = is_numeric($lat) && (float) $lat >= -5 && (float) $lat <= 14 && is_numeric($lon) && (float) $lon >= -82 && (float) $lon <= -66;
    $okCoord = !$latValida || ($p['latitud'] !== null && abs((float) $p['latitud'] - (float) $lat) < 1e-6 && abs((float) $p['longitud'] - (float) $lon) < 1e-6);
    if ($okDir && $okCoord) {
        ++$conservan;
    } else {
        $fallos[] = $p['nombre'];
    }
}

comprobar('conservan la direccion y coordenadas de la DIVIPOLE (' . $esperadoConserva . ' con datos)', $esperadoConserva > 0 && $conservan === $esperadoConserva && $fallos === [], implode('; ', array_slice($fallos, 0, 3)));

limpiarTodo();

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";

exit($falla === 0 ? 0 : 1);
