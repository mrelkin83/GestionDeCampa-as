<?php

declare(strict_types=1);

/**
 * Prueba de la Fase B: importador de DIVIPOL.
 *
 * Cubre los perfiles (registraduria_oficial en CSV con ';' y Windows-1252,
 * esri_2026, detalle_mesas y un XLSX generado aqui), la idempotencia, la
 * simulacion, el relleno de ceros y el puesto alfanumerico, la resolucion
 * Registraduria -> DANE por nombre, los consulados, los errores de fila,
 * las mesas que sobran, los permisos, la validacion del archivo, el trabajo
 * de cola y las rutas de la interfaz web.
 */

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\Worker;
use App\Models\DivipolImportacion;
use App\Models\Role;
use App\Models\User;
use App\Services\Divipol\PerfilesDivipol;
use App\Services\DivipolImportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$app = App::boot($base);
$db = Database::connection();

// Los archivos subidos y los temporales van a un directorio aparte, no a storage/.
$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'divipol-test-' . bin2hex(random_bytes(4));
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

// ---------------------------------------------------------------------
// Datos de partida
// ---------------------------------------------------------------------

function limpiar(): void
{
    global $db;

    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['divipol_importaciones', 'jobs', 'testigo_asignaciones', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos'] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');

    // Departamentos DANE y los dos municipios que ya tiene una instalacion (con nombre, sin codigo de la Registraduria).
    foreach ([['05', 'Antioquia'], ['11', 'Bogota D.C.'], ['76', 'Valle del Cauca'], ['99', 'Vichada']] as [$codigo, $nombre]) {
        $db->affectingStatement(
            'INSERT INTO departamentos (codigo, nombre, created_at, updated_at) VALUES (?, ?, NOW(), NOW())',
            [$codigo, $nombre]
        );
    }

    foreach ([['05001', '05', '001', 'Medellin'], ['11001', '11', '001', 'Bogota D.C.'], ['76275', '76', '275', 'Florida']] as [$codigo, $dd, $mmm, $nombre]) {
        $db->affectingStatement(
            'INSERT INTO municipios (codigo, codigo_departamento, codigo_municipio, nombre, departamento_id, tipo, created_at, updated_at)'
            . " VALUES (?, ?, ?, ?, (SELECT id FROM departamentos WHERE codigo = ?), 'municipio', NOW(), NOW())",
            [$codigo, $dd, $mmm, $nombre, $dd]
        );
    }
}

limpiar();

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['personal_access_tokens', 'campana_user', 'users'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

function crearUsuario(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC',
        'document_number' => $doc, 'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$admin = crearUsuario('admin_campana', 'admin@plataforma.test', '1000000001');
$superAdmin = crearUsuario('super_admin', 'super@plataforma.test', '1000000002');
$testigo = crearUsuario('testigo', 'testigo@plataforma.test', '1000000003');
$coordinador = crearUsuario('coordinador', 'coord@plataforma.test', '1000000004');

$fixtures = __DIR__ . '/fixtures/divipol';
$servicio = new DivipolImportService();

/** Registra y procesa un archivo local; devuelve la importacion refrescada. */
function importar(string $ruta, ?string $perfil, string $modo, ?User $usuario = null): DivipolImportacion
{
    global $servicio, $admin;

    $importacion = $servicio->registrar($usuario ?? $admin, [
        'name' => basename($ruta), 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK,
    ], $perfil, $modo);

    return $servicio->procesar((int) $importacion->getKey());
}

/** @return array<string, int> */
function contadores(DivipolImportacion $i, string $entidad): array
{
    return $i->getAttribute('resumen')['entidades'][$entidad];
}

function cuenta(string $tabla, string $donde = '1 = 1', array $params = []): int
{
    global $db;

    return (int) $db->selectOne("SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}", $params)['n'];
}

/** @return list<string> */
function tiposDeAdvertencia(DivipolImportacion $i): array
{
    return array_keys($i->getAttribute('resumen')['advertencias_por_tipo']);
}

// =====================================================================
echo "=== 1. Normalizacion y perfiles ===\n";

comprobar('claveColumna ignora mayusculas, tildes y signos', PerfilesDivipol::claveColumna('NÚM._Mesas') === 'nummesas');
comprobar('normalizarNombre quita tildes y puntuacion', PerfilesDivipol::normalizarNombre('Bogotá, D.C.') === 'BOGOTA D C');

$perfiles = new PerfilesDivipol();
comprobar('detecta registraduria_oficial por los encabezados', $perfiles->detectar(['DD', 'MM', 'ZZ', 'PP', 'DEPARTAMENTO', 'MUNICIPIO', 'PUESTO', 'DIRECCION', 'MESAS']) === 'registraduria_oficial');
comprobar('detecta esri_2026 por los encabezados', $perfiles->detectar(['codigoDepartamentoMGN', 'codigoMunicipioCompleto', 'codigoPuesto', 'nombrePuesto']) === 'esri_2026');
comprobar('detecta detalle_mesas por los encabezados', $perfiles->detectar(['DEPARTAMENTO', 'MUNICIPIO', 'ZONA VOTACION', 'PUESTO', 'NOMBRE PUESTO', 'MESA']) === 'detalle_mesas');
comprobar('un exterior solo se detecta si dd es 88', $perfiles->detectar(['dd', 'mm', 'zz', 'pp', 'departamento', 'municipio', 'puesto', 'mujeres', 'hombres', 'total'], ['88', '1', '1', '1', 'x', 'y', 'z', '1', '1', '2']) === 'exterior_registraduria'
    && $perfiles->detectar(['dd', 'mm', 'zz', 'pp', 'departamento', 'municipio', 'puesto', 'mujeres', 'hombres', 'total'], ['1', '1', '1', '1', 'x', 'y', 'z', '1', '1', '2']) === null);
comprobar('encabezados desconocidos no se adivinan', $perfiles->detectar(['a', 'b', 'c']) === null);

// =====================================================================
echo "=== 2. Registraduria oficial (CSV con ; y Windows-1252) ===\n";

$antes = cuenta('puestos_votacion');
$sim = importar($fixtures . '/registraduria_oficial.csv', null, 'simulacion');
comprobar('la simulacion termina completada', $sim->getAttribute('estado') === 'completada', (string) $sim->getAttribute('estado'));
comprobar('detecto el perfil registraduria_oficial', $sim->getAttribute('perfil') === 'registraduria_oficial' && $sim->getAttribute('sistema_codigos') === 'registraduria');
comprobar('la simulacion no escribe nada: puestos', cuenta('puestos_votacion') === $antes && cuenta('mesas') === 0 && cuenta('zonas_electorales') === 0);
comprobar('la simulacion no guarda el codigo de la Registraduria', cuenta('municipios', 'codigo_registraduria IS NOT NULL') === 0 && cuenta('departamentos', 'codigo_registraduria IS NOT NULL') === 0);
comprobar('pero cuenta lo que haria: 4 puestos y 11 mesas', contadores($sim, 'puestos')['creados'] === 4 && contadores($sim, 'mesas')['creados'] === 11,
    json_encode($sim->getAttribute('resumen')['entidades']));

$real = importar($fixtures . '/registraduria_oficial.csv', 'registraduria_oficial', 'real');
$r = $real->getAttribute('resumen');
comprobar('la importacion real termina completada al 100 %', $real->getAttribute('estado') === 'completada' && $real->getAttribute('progreso_porcentaje') === 100);
comprobar('crea 4 puestos y 11 mesas', cuenta('puestos_votacion') === 4 && cuenta('mesas') === 11, cuenta('puestos_votacion') . '/' . cuenta('mesas'));
comprobar('los contadores de la real coinciden con los de la simulacion', contadores($real, 'puestos')['creados'] === 4 && contadores($real, 'mesas')['creados'] === 11 && contadores($real, 'zonas')['creados'] === contadores($sim, 'zonas')['creados']);

comprobar('Registraduria 01001 queda en el municipio DANE 05001 (resuelto por nombre)', cuenta('puestos_votacion', "codigo = '050010101'") === 1);
comprobar('y se guarda codigo_registraduria 01001', cuenta('municipios', "codigo = '05001' AND codigo_registraduria = '01001'") === 1);
comprobar('el departamento Antioquia 05 guarda codigo_registraduria 01', cuenta('departamentos', "codigo = '05' AND codigo_registraduria = '01'") === 1);
comprobar('Bogota 16 se resuelve por nombre a 11001 y guarda 16001', cuenta('municipios', "codigo = '11001' AND codigo_registraduria = '16001'") === 1 && cuenta('puestos_votacion', "codigo = '110010101'") === 1);
comprobar('el puesto alfanumerico 0500199A1 se conserva como texto', cuenta('puestos_votacion', "codigo = '0500199A1'") === 1);
comprobar('relleno de ceros: ZZ 1 y PP 2 dan 050010102', cuenta('puestos_votacion', "codigo = '050010102'") === 1);
comprobar('las zonas se crean con codigo de 7 caracteres', cuenta('zonas_electorales', "codigo IN ('0500101', '0500199', '1100101')") === 3);
comprobar('zona 99 queda rural y la 01 urbana', cuenta('puestos_votacion', "codigo = '0500199A1' AND zona = 'rural'") === 1 && cuenta('puestos_votacion', "codigo = '050010101' AND zona = 'urbana'") === 1);
comprobar('mesas con numero de 3 digitos (001..003)', cuenta('mesas', "numero IN ('001', '002', '003') AND puesto_votacion_id = (SELECT id FROM puestos_votacion WHERE codigo = '050010101')") === 3);
comprobar('numero_mesas del puesto queda en 3', cuenta('puestos_votacion', "codigo = '050010101' AND numero_mesas = 3") === 1);
comprobar('direccion con tildes bien decodificada (Windows-1252)', cuenta('puestos_votacion', "nombre = 'I.E. SAN JOSÉ'") === 1);

comprobar('los consulados (dd 88) se omiten con advertencia', ($r['advertencias_por_tipo']['consulado_omitido'] ?? 0) === 1 && $r['filas_omitidas'] === 1
    && cuenta('puestos_votacion', "nombre LIKE 'CONSULADO%'") === 0 && cuenta('municipios', "nombre LIKE 'ESPA%'") === 0);
comprobar('un municipio no resoluble es error de fila y no aborta el resto', $r['filas_con_error'] === 1 && contadores($real, 'municipios')['errores'] === 1 && cuenta('puestos_votacion') === 4);
comprobar('el error queda en el detalle con su numero de fila', ($real->getAttribute('errores_detalle')[0]['nivel'] ?? '') !== '' && in_array(6, array_column(
    array_filter($real->getAttribute('errores_detalle'), static fn (array $e): bool => $e['nivel'] === 'error'), 'fila'
), true));
comprobar('nunca se crean municipios inventados', cuenta('municipios') === 3);

// ---------------------------------------------------------------------
echo "=== 3. Idempotencia y mesas ===\n";

$segunda = importar($fixtures . '/registraduria_oficial.csv', null, 'real');
comprobar('importar dos veces: la segunda no crea nada', contadores($segunda, 'puestos')['creados'] === 0 && contadores($segunda, 'mesas')['creados'] === 0
    && contadores($segunda, 'zonas')['creados'] === 0 && contadores($segunda, 'municipios')['creados'] === 0, json_encode($segunda->getAttribute('resumen')['entidades']));
comprobar('todo queda sin cambio: 4 puestos y 11 mesas', contadores($segunda, 'puestos')['sin_cambio'] === 4 && contadores($segunda, 'mesas')['sin_cambio'] === 11
    && contadores($segunda, 'puestos')['actualizados'] === 0 && contadores($segunda, 'municipios')['actualizados'] === 0);
comprobar('no se duplicaron filas', cuenta('puestos_votacion') === 4 && cuenta('mesas') === 11);

$original = (string) file_get_contents($fixtures . '/registraduria_oficial.csv');
$conMas = $temporal . '/mas_mesas.csv';
file_put_contents($conMas, preg_replace('/(SAN JOS\xC9;CALLE 1 # 2-3;)3/', '${1}5', $original));
$mas = importar($conMas, null, 'real');
comprobar('aumentar mesas de 3 a 5 crea solo las nuevas', contadores($mas, 'mesas')['creados'] === 2 && cuenta('mesas') === 13
    && cuenta('puestos_votacion', "codigo = '050010101' AND numero_mesas = 5") === 1, json_encode(contadores($mas, 'mesas')));

$conMenos = $temporal . '/menos_mesas.csv';
file_put_contents($conMenos, preg_replace('/(SAN JOS\xC9;CALLE 1 # 2-3;)3/', '${1}1', $original));
$menos = importar($conMenos, null, 'real');
comprobar('reducir mesas no borra ninguna', cuenta('mesas') === 13);
comprobar('y avisa de las que sobran', in_array('mesas_sobrantes', tiposDeAdvertencia($menos), true) && contadores($menos, 'mesas')['advertencias'] >= 1);
comprobar('el aviso nombra el puesto', str_contains(json_encode($menos->getAttribute('errores_detalle')), '050010101'));

// ---------------------------------------------------------------------
echo "=== 4. Esri 2026 (codigos DANE) ===\n";

limpiar();
$sim = importar($fixtures . '/esri_2026.csv', null, 'simulacion');
comprobar('detecta esri_2026 y sistema dane', $sim->getAttribute('perfil') === 'esri_2026' && $sim->getAttribute('sistema_codigos') === 'dane');
comprobar('la simulacion no crea municipios ni puestos', cuenta('municipios') === 3 && cuenta('puestos_votacion') === 0);
comprobar('pero cuenta 2 municipios nuevos y 5 puestos', contadores($sim, 'municipios')['creados'] === 2 && contadores($sim, 'puestos')['creados'] === 5, json_encode($sim->getAttribute('resumen')['entidades']));

$esri = importar($fixtures . '/esri_2026.csv', 'esri_2026', 'real');
comprobar('importa 5 puestos', cuenta('puestos_votacion') === 5, (string) cuenta('puestos_votacion'));
comprobar('crea los municipios que faltan con codigo y nombre', cuenta('municipios', "codigo IN ('05002', '99999')") === 2 && cuenta('municipios', "codigo = '05002' AND nombre = 'ABEJORRAL' AND codigo_departamento = '05' AND codigo_municipio = '002'") === 1);
comprobar('un departamento inexistente es error de fila (no se crea)', contadores($esri, 'municipios')['errores'] === 1 && cuenta('departamentos') === 4);
comprobar('el potencial pasa a votantes_habilitados', cuenta('puestos_votacion', "codigo = '050010101' AND votantes_habilitados = 2500") === 1);
comprobar('la categoria Rural da zona rural y el potencial 220', cuenta('puestos_votacion', "codigo = '0500199A1' AND zona = 'rural' AND votantes_habilitados = 220") === 1);
comprobar('el barrio sale de comuna_localidad', cuenta('puestos_votacion', "codigo = '050010101' AND barrio = 'Comuna 1'") === 1);
comprobar('relleno de ceros: dd 5, mun 5001 y puesto 50010102 dan 050010102', cuenta('puestos_votacion', "codigo = '050010102'") === 1);
comprobar('sin numero de mesas: advertencia puesto_sin_mesas por cada puesto', ($esri->getAttribute('resumen')['advertencias_por_tipo']['puesto_sin_mesas'] ?? 0) === 5 && cuenta('mesas') === 0);

$esri2 = importar($fixtures . '/esri_2026.csv', null, 'real');
comprobar('Esri dos veces: nada creado ni actualizado', contadores($esri2, 'puestos')['creados'] === 0 && contadores($esri2, 'puestos')['actualizados'] === 0
    && contadores($esri2, 'puestos')['sin_cambio'] === 5 && contadores($esri2, 'municipios')['creados'] === 0, json_encode($esri2->getAttribute('resumen')['entidades']));

// Cambia el potencial de un puesto: se actualiza solo ese.
$cambiado = $temporal . '/esri_cambiado.csv';
file_put_contents($cambiado, str_replace('Comuna 1,1200,1300,2500', 'Comuna 1,1200,1300,2600', (string) file_get_contents($fixtures . '/esri_2026.csv')));
$esri3 = importar($cambiado, null, 'real');
comprobar('un dato distinto actualiza solo ese puesto', contadores($esri3, 'puestos')['actualizados'] === 1 && cuenta('puestos_votacion', "codigo = '050010101' AND votantes_habilitados = 2600") === 1);

// Despues de Esri, el archivo de la Registraduria encuentra los municipios por nombre.
$oficial = importar($fixtures . '/registraduria_oficial.csv', null, 'real');
comprobar('tras cargar DANE, la Registraduria resuelve a los mismos puestos (sin duplicar 05001)', cuenta('puestos_votacion', "codigo LIKE '05001%'") === 3
    && contadores($oficial, 'puestos')['creados'] === 1 && contadores($oficial, 'puestos')['actualizados'] === 3, json_encode($oficial->getAttribute('resumen')['entidades']));
comprobar('y el municipio de Esri queda vinculado a la Registraduria', cuenta('municipios', "codigo = '05001' AND codigo_registraduria = '01001'") === 1 && contadores($oficial, 'municipios')['actualizados'] >= 1);

// ---------------------------------------------------------------------
echo "=== 5. Detalle por mesa ===\n";

limpiar();
$det = importar($fixtures . '/detalle_mesas.csv', null, 'real');
comprobar('detecta detalle_mesas', $det->getAttribute('perfil') === 'detalle_mesas');
comprobar('crea los 2 puestos y exactamente las 5 mesas listadas', cuenta('puestos_votacion') === 2 && cuenta('mesas') === 5, cuenta('puestos_votacion') . '/' . cuenta('mesas'));
comprobar('el municipio Medellin queda vinculado con la Registraduria 01001', cuenta('municipios', "codigo = '05001' AND codigo_registraduria = '01001'") === 1);
comprobar('el puesto 1 de la zona 01 es 050010101 con 3 mesas', cuenta('puestos_votacion', "codigo = '050010101' AND numero_mesas = 3") === 1);

$det2 = importar($fixtures . '/detalle_mesas.csv', null, 'real');
comprobar('detalle dos veces: no crea nada', contadores($det2, 'mesas')['creados'] === 0 && contadores($det2, 'mesas')['sin_cambio'] === 5 && contadores($det2, 'puestos')['creados'] === 0);

$db->affectingStatement(
    "INSERT INTO mesas (numero, puesto_votacion_id, votantes_habilitados, es_especial, created_at, updated_at) VALUES ('010', (SELECT id FROM puestos_votacion WHERE codigo = '050010101'), 0, 0, NOW(), NOW())"
);
$det3 = importar($fixtures . '/detalle_mesas.csv', null, 'real');
comprobar('una mesa de la base que no esta en el archivo se avisa y NO se borra', cuenta('mesas') === 6 && in_array('mesas_sobrantes', tiposDeAdvertencia($det3), true));

// ---------------------------------------------------------------------
echo "=== 6. Excel (XLSX generado) ===\n";

limpiar();
$libro = new Spreadsheet();
$hoja = $libro->getActiveSheet();
$hoja->fromArray([
    ['DD', 'MM', 'ZZ', 'PP', 'DEPARTAMENTO', 'MUNICIPIO', 'PUESTO', 'DIRECCION', 'MESAS'],
    [1, 1, 1, 1, 'ANTIOQUIA', 'MEDELLÍN', 'COLEGIO EXCEL', 'CALLE 1', 2],
    [1, 1, 1, 2, 'ANTIOQUIA', 'MEDELLÍN', 'COLEGIO EXCEL DOS', 'CALLE 2', 1],
], null, 'A1');
$rutaXlsx = $temporal . '/muestra.xlsx';
(new Xlsx($libro))->save($rutaXlsx);

$xl = importar($rutaXlsx, null, 'real');
comprobar('lee el XLSX y detecta el perfil', $xl->getAttribute('estado') === 'completada' && $xl->getAttribute('perfil') === 'registraduria_oficial', (string) $xl->getAttribute('estado'));
comprobar('codigos numericos sin ceros se rellenan: 050010101 y 050010102', cuenta('puestos_votacion', "codigo IN ('050010101', '050010102')") === 2);
comprobar('crea las 3 mesas del XLSX', cuenta('mesas') === 3);

// ---------------------------------------------------------------------
echo "=== 7. Validacion del archivo ===\n";

limpiar();
$txt = $temporal . '/notas.txt';
file_put_contents($txt, 'hola');
$rechazado = null;

try {
    $servicio->registrar($admin, ['name' => 'notas.txt', 'tmp_name' => $txt, 'size' => 4, 'error' => 0], null, 'simulacion');
} catch (ValidationException $e) {
    $rechazado = $e;
}
comprobar('extension invalida: ValidationException', $rechazado !== null && isset($rechazado->errors()['archivo']));

$raro = $temporal . '/raro.csv';
file_put_contents($raro, "uno,dos\n1,2\n");
$sinPerfil = null;

try {
    $servicio->registrar($admin, ['name' => 'raro.csv', 'tmp_name' => $raro, 'size' => 12, 'error' => 0], null, 'simulacion');
} catch (ValidationException $e) {
    $sinPerfil = $e;
}
comprobar('encabezados desconocidos: pide elegir perfil, no adivina', $sinPerfil !== null && isset($sinPerfil->errors()['perfil']));

$faltan = null;

try {
    $servicio->registrar($admin, ['name' => 'raro.csv', 'tmp_name' => $raro, 'size' => 12, 'error' => 0], 'esri_2026', 'simulacion');
} catch (ValidationException $e) {
    $faltan = $e;
}
comprobar('perfil elegido a mano sin sus columnas: error que las nombra', $faltan !== null && str_contains(json_encode($faltan->errors()), 'codigoPuesto'));

// ---------------------------------------------------------------------
echo "=== 8. API: permisos, subida, listado y confirmacion ===\n";

limpiar();
$cab = static fn (User $u): array => ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$subida = static function (string $ruta, string $nombre, array $campos = []): array {
    return [$campos, ['archivo' => ['name' => $nombre, 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK, 'type' => 'text/csv']]];
};
$llamar = static function (string $metodo, string $ruta, User $u, array $campos = [], array $archivos = []) use ($app, $cab): Response {
    return $app->handle(Request::create($metodo, $ruta, [], $campos, $cab($u), $archivos));
};

[$campos, $archivos] = $subida($fixtures . '/registraduria_oficial.csv', 'oficial.csv', ['modo' => 'simulacion']);

$r403 = $llamar('POST', '/api/electoral/divipol/importar', $testigo, $campos, $archivos);
comprobar('el testigo no puede importar: 403', $r403->status() === 403, (string) $r403->status());
$r403b = $llamar('POST', '/api/electoral/divipol/importar', $coordinador, $campos, $archivos);
comprobar('el coordinador tampoco: 403', $r403b->status() === 403);
$r403c = $llamar('GET', '/api/electoral/divipol/importaciones', $testigo);
comprobar('ni listar las importaciones', $r403c->status() === 403);
comprobar('sin importaciones creadas por los rechazados', cuenta('divipol_importaciones') === 0);

$ok = $llamar('POST', '/api/electoral/divipol/importar', $admin, $campos, $archivos);
$cuerpo = json_decode($ok->content(), true);
comprobar('admin_campana importa: 201 y procesada en linea', $ok->status() === 201 && ($cuerpo['procesamiento'] ?? '') === 'en_linea', $ok->status() . ' ' . $ok->content());
comprobar('la respuesta trae el estado completada y el resumen', ($cuerpo['data']['estado'] ?? '') === 'completada' && isset($cuerpo['data']['resumen']['entidades']['puestos']));
comprobar('la respuesta no expone la ruta del archivo en el servidor', !isset($cuerpo['data']['ruta_archivo']) && !str_contains($ok->content(), 'subidos'));
comprobar('la simulacion por API no escribio puestos', cuenta('puestos_votacion') === 0);

$idSim = (int) $cuerpo['data']['id'];
$sa = $llamar('POST', '/api/electoral/divipol/importar', $superAdmin, $campos, $archivos);
comprobar('super_admin tambien importa', $sa->status() === 201);

$lista = json_decode($llamar('GET', '/api/electoral/divipol/importaciones', $admin)->content(), true);
comprobar('el listado trae las importaciones sin el detalle', count($lista['data'] ?? []) === 2 && !isset($lista['data'][0]['errores_detalle']));

$uno = json_decode($llamar('GET', '/api/electoral/divipol/importaciones/' . $idSim, $admin)->content(), true);
comprobar('el estado de una importacion trae resumen y errores', ($uno['data']['id'] ?? 0) === $idSim && is_array($uno['data']['errores_detalle'] ?? null) && ($uno['data']['resumen']['filas_con_error'] ?? 0) === 1);
comprobar('una importacion inexistente da 404', $llamar('GET', '/api/electoral/divipol/importaciones/999999', $admin)->status() === 404);

[$camposTxt, $archivosTxt] = $subida($txt, 'notas.txt', ['modo' => 'simulacion']);
$r422 = $llamar('POST', '/api/electoral/divipol/importar', $admin, $camposTxt, $archivosTxt);
comprobar('extension invalida por API: 422', $r422->status() === 422 && isset(json_decode($r422->content(), true)['errors']['archivo']), (string) $r422->status());
$r422b = $llamar('POST', '/api/electoral/divipol/importar', $admin, ['modo' => 'simulacion']);
comprobar('sin archivo: 422', $r422b->status() === 422);
[$camposModo, $archivosModo] = $subida($fixtures . '/registraduria_oficial.csv', 'o.csv', ['modo' => 'quizas']);
comprobar('modo invalido: 422', $llamar('POST', '/api/electoral/divipol/importar', $admin, $camposModo, $archivosModo)->status() === 422);

$conf = $llamar('POST', '/api/electoral/divipol/importaciones/' . $idSim . '/confirmar', $admin);
$cc = json_decode($conf->content(), true);
comprobar('confirmar la simulacion crea la importacion real y la procesa', $conf->status() === 201 && ($cc['data']['modo'] ?? '') === 'real' && ($cc['data']['estado'] ?? '') === 'completada'
    && ($cc['data']['simulacion_origen_id'] ?? 0) === $idSim, $conf->content());
comprobar('y ahora si hay puestos y mesas', cuenta('puestos_votacion') === 4 && cuenta('mesas') === 11);
comprobar('confirmar una importacion real no se permite: 422', $llamar('POST', '/api/electoral/divipol/importaciones/' . $cc['data']['id'] . '/confirmar', $admin)->status() === 422);

// ---------------------------------------------------------------------
echo "=== 9. Cola: el trabajo divipol:importar ===\n";

limpiar();
Config::set('divipol.umbral_en_linea', 0);
$enCola = $llamar('POST', '/api/electoral/divipol/importar', $admin, ['modo' => 'real'], $subida($fixtures . '/detalle_mesas.csv', 'detalle.csv')[1]);
$cuerpoCola = json_decode($enCola->content(), true);
comprobar('un archivo por encima del umbral se encola: pendiente', $enCola->status() === 201 && ($cuerpoCola['procesamiento'] ?? '') === 'cola' && ($cuerpoCola['data']['estado'] ?? '') === 'pendiente', $enCola->content());
comprobar('hay un trabajo en la cola importaciones', Queue::pending('importaciones') === 1);
comprobar('todavia no se escribio nada', cuenta('puestos_votacion') === 0);

$hechos = (new Worker())->trabajar('importaciones', 5);
$estadoCola = DivipolImportacion::find((int) $cuerpoCola['data']['id']);
comprobar('el trabajador procesa el trabajo', $hechos === 1 && Queue::pending('importaciones') === 0);
comprobar('la importacion queda completada al 100 %', $estadoCola->getAttribute('estado') === 'completada' && $estadoCola->getAttribute('progreso_porcentaje') === 100);
comprobar('y volco los puestos y las mesas', cuenta('puestos_votacion') === 2 && cuenta('mesas') === 5);

// Un trabajo para una importacion cuyo archivo desaparecio: queda fallida, sin reintentos.
$huerfana = $servicio->registrar($admin, ['name' => 'd.csv', 'tmp_name' => $fixtures . '/detalle_mesas.csv', 'size' => 100, 'error' => 0], null, 'real');
@unlink($servicio->rutaAbsoluta($huerfana));
Queue::push('divipol:importar', ['importacion_id' => (int) $huerfana->getKey()], 'importaciones');
(new Worker())->trabajar('importaciones', 5);
$huerfana->refresh();
comprobar('si el archivo ya no existe: fallida con motivo y sin reintentar', $huerfana->getAttribute('estado') === 'fallida'
    && str_contains((string) $huerfana->getAttribute('resumen')['error'], 'archivo') && Queue::pending('importaciones') === 0);
Config::set('divipol.umbral_en_linea', 2000);

// ---------------------------------------------------------------------
echo "=== 10. Interfaz web ===\n";

limpiar();
$html = ['Accept' => 'text/html'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};

$_SESSION = [];
$sinSesion = $app->handle(Request::create('GET', '/electoral/importar', [], [], $html));
comprobar('sin sesion redirige a la entrada', $sinSesion->status() === 302 && ($sinSesion->headers()['Location'] ?? '') === '/login');

$entrar($testigo);
comprobar('un testigo no abre la pagina: 403', $app->handle(Request::create('GET', '/electoral/importar', [], [], $html))->status() === 403);

$entrar($coordinador);
$menuCoord = $app->handle(Request::create('GET', '/perfil', [], [], $html));
comprobar('el coordinador no ve el enlace en el menu', !str_contains($menuCoord->content(), '/electoral/importar'), (string) $menuCoord->status());
comprobar('y tampoco abre la pagina: 403', $app->handle(Request::create('GET', '/electoral/importar', [], [], $html))->status() === 403);

$entrar($admin);
$pagina = $app->handle(Request::create('GET', '/electoral/importar', [], [], $html));
comprobar('admin_campana abre la pagina: 200', $pagina->status() === 200, (string) $pagina->status());
comprobar('la pagina ofrece los perfiles, el modo y el JavaScript', str_contains($pagina->content(), 'registraduria_oficial') && str_contains($pagina->content(), 'name="modo"')
    && str_contains($pagina->content(), 'importar-divipol.js') && str_contains($pagina->content(), 'data-importador'));
comprobar('el menu lateral enlaza la pagina solo con el permiso', str_contains($pagina->content(), 'href="/electoral/importar"'));

$subir = $app->handle(Request::create('POST', '/electoral/importar', [], ['_token' => Session::token(), 'modo' => 'simulacion'], ['Accept' => 'application/json'], $subida($fixtures . '/registraduria_oficial.csv', 'oficial.csv')[1]));
$cuerpoWeb = json_decode($subir->content(), true);
comprobar('subir desde la web devuelve JSON con la simulacion', $subir->status() === 201 && ($cuerpoWeb['data']['estado'] ?? '') === 'completada', $subir->status() . ' ' . substr($subir->content(), 0, 200));

$estadoWeb = $app->handle(Request::create('GET', '/electoral/importar/' . $cuerpoWeb['data']['id'], [], [], ['Accept' => 'application/json']));
comprobar('el estado para el polling sale por la ruta web', $estadoWeb->status() === 200 && (json_decode($estadoWeb->content(), true)['data']['progreso_porcentaje'] ?? 0) === 100);

$confWeb = $app->handle(Request::create('POST', '/electoral/importar/' . $cuerpoWeb['data']['id'] . '/confirmar', [], ['_token' => Session::token()], ['Accept' => 'application/json']));
comprobar('confirmar desde la web importa de verdad', $confWeb->status() === 201 && cuenta('puestos_votacion') === 4, $confWeb->status() . ' ' . substr($confWeb->content(), 0, 200));

$sinToken = $app->handle(Request::create('POST', '/electoral/importar', [], ['modo' => 'simulacion'], ['Accept' => 'application/json'], $subida($fixtures . '/registraduria_oficial.csv', 'oficial.csv')[1]));
comprobar('sin token CSRF la subida se rechaza', $sinToken->status() === 302);

$conImportaciones = $app->handle(Request::create('GET', '/electoral/importar', [], [], $html));
comprobar('la pagina lista las importaciones recientes', str_contains($conImportaciones->content(), 'oficial.csv') && str_contains($conImportaciones->content(), 'data-ver='));

// ---------------------------------------------------------------------
echo "=== 11. Migraciones (idempotencia) ===\n";

$salida = [];
$migraciones = cuenta('schema_migrations');
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/scripts/migrar.php') . ' 2>&1', $salida);
comprobar('migrar.php dos veces: no aplica nada nuevo', cuenta('schema_migrations') === $migraciones, implode(' | ', array_slice($salida, -3)));
comprobar('admin_campana tiene electoral.importar una sola vez', substr_count((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'admin_campana'")['permissions'], 'electoral.importar') === 1);
comprobar('el permiso existe en la tabla permissions', cuenta('permissions', "name = 'electoral.importar'") === 1);

limpiar();

// ---------------------------------------------------------------------
echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";

exit($falla === 0 ? 0 : 1);
