<?php

declare(strict_types=1);

/**
 * Prueba de la gestion de elecciones, cargos y candidatos (Fase C-electoral).
 *
 * Cubre los permisos (testigo y coordinador 403, admin_campana y super_admin
 * ok), el CRUD con sus validaciones (numero repetido 422, una sola eleccion
 * activa, no borrar con actas ni votos), la importacion masiva (simulacion sin
 * escrituras, idempotencia, CSV y XLSX), que el preconteo y el lector de E-14
 * sigan funcionando con candidatos creados por la API y las pantallas web.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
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
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Candidato;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountRecord;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LecturaActaService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$app = App::boot($base);
$db = Database::connection();

// Los catalogos publicos del preconteo no devuelven datos de ejemplo con la base vacia.
Config::set('app.env', 'production');

$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'elecciones-test-' . bin2hex(random_bytes(4));
mkdir($temporal, 0775, true);

register_shutdown_function(static function () use ($temporal): void {
    foreach (glob($temporal . '/*') ?: [] as $archivo) {
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }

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

const TABLAS_A_LIMPIAR = [
    'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia', 'precount_evidence',
    'precount_votes', 'precount_records', 'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'testigo_asignaciones', 'campana_user', 'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
];

function limpiar(): void
{
    global $db;

    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (TABLAS_A_LIMPIAR as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}

limpiar();

// ---------------------------------------------------------------------
// Datos: un municipio con un puesto y dos mesas, y los usuarios
// ---------------------------------------------------------------------

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$bogota = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);
$puesto = PuestoVotacion::create([
    'codigo' => 'PV-001', 'municipio_id' => $bogota->getKey(),
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 2,
]);
$mesa1 = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
$mesa2 = Mesa::create(['numero' => '002', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);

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

$cab = static fn (?User $u): array => ['Accept' => 'application/json', 'Content-Type' => 'application/json']
    + ($u === null ? [] : ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')]);

/** Llamada a la API; el cuerpo va como JSON salvo que haya archivos (multipart). */
function api(string $metodo, string $ruta, ?User $usuario, array $cuerpo = [], array $archivos = [], array $query = []): Response
{
    global $app, $cab;

    return $app->handle(Request::create($metodo, $ruta, $query, $cuerpo, $cab($usuario), $archivos));
}

/** @return array<string, mixed> */
function datos(Response $r): array
{
    return (array) ($r->decoded()['data'] ?? []);
}

/** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
function subida(string $ruta, string $nombre, array $campos = []): array
{
    return [$campos, ['archivo' => ['name' => $nombre, 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK, 'type' => 'text/csv']]];
}

function csvTemporal(string $nombre, string $contenido): string
{
    global $temporal;

    $ruta = $temporal . DIRECTORY_SEPARATOR . $nombre;
    file_put_contents($ruta, $contenido);

    return $ruta;
}

/** @return array<string, mixed> */
function errorDe(Response $r): array
{
    return (array) ($r->decoded()['errors'] ?? []);
}

// =====================================================================
echo "=== 1. Permisos ===\n";

comprobar('sin token la lista de elecciones da 401', api('GET', '/api/electoral/elecciones', null)->status() === 401);

foreach ([['testigo', $testigo], ['coordinador', $coordinador]] as [$nombre, $usuario]) {
    comprobar("{$nombre}: listar elecciones da 403", api('GET', '/api/electoral/elecciones', $usuario)->status() === 403);
    comprobar("{$nombre}: crear una eleccion da 403", api('POST', '/api/electoral/elecciones', $usuario, ['nombre' => 'X', 'tipo' => 'territorial', 'fecha' => '2027-10-24'])->status() === 403);
    comprobar("{$nombre}: crear un candidato da 403", api('POST', '/api/electoral/cargos/1/candidatos', $usuario, ['nombre' => 'X', 'numero_tarjeton' => '1'])->status() === 403);
    comprobar("{$nombre}: la plantilla da 403", api('GET', '/api/electoral/candidatos/plantilla', $usuario)->status() === 403);
}

comprobar('admin_campana lista las elecciones: 200', api('GET', '/api/electoral/elecciones', $admin)->status() === 200);
comprobar('super_admin tambien: 200', api('GET', '/api/electoral/elecciones', $superAdmin)->status() === 200);
comprobar('el permiso existe una sola vez', cuenta('permissions', "name = 'electoral.configurar'") === 1);
comprobar('admin_campana lo tiene una sola vez; coordinador y testigo no', substr_count((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'admin_campana'")['permissions'], 'electoral.configurar') === 1
    && !str_contains((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'coordinador'")['permissions'], 'electoral.configurar')
    && !str_contains((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'testigo'")['permissions'], 'electoral.configurar'));

// =====================================================================
echo "=== 2. Elecciones ===\n";

$crear = api('POST', '/api/electoral/elecciones', $admin, ['nombre' => 'Territoriales 2027', 'tipo' => 'territorial', 'fecha' => '2027-10-24']);
comprobar('crear una eleccion: 201', $crear->status() === 201, $crear->content());
$eleccionA = datos($crear);
comprobar('el ano sale de la fecha y nace inactiva', $eleccionA['year'] === 2027 && $eleccionA['activa'] === false && $eleccionA['fecha'] === '2027-10-24', json_encode($eleccionA));

$sinNombre = api('POST', '/api/electoral/elecciones', $admin, ['tipo' => 'territorial', 'fecha' => '2027-10-24']);
comprobar('sin nombre: 422 con el error del campo', $sinNombre->status() === 422 && isset(errorDe($sinNombre)['nombre']));
comprobar('tipo invalido: 422', api('POST', '/api/electoral/elecciones', $admin, ['nombre' => 'X', 'tipo' => 'galactica', 'fecha' => '2027-10-24'])->status() === 422);
comprobar('fecha invalida: 422', api('POST', '/api/electoral/elecciones', $admin, ['nombre' => 'X', 'tipo' => 'territorial', 'fecha' => 'manana'])->status() === 422);

$idA = (int) $eleccionA['id'];
$actualizar = api('PUT', "/api/electoral/elecciones/{$idA}", $admin, ['nombre' => 'Territoriales 2027 (oficial)', 'fecha' => '2028-01-30']);
comprobar('actualizar nombre y fecha: 200 y recalcula el ano', $actualizar->status() === 200 && datos($actualizar)['year'] === 2028 && datos($actualizar)['nombre'] === 'Territoriales 2027 (oficial)', $actualizar->content());
comprobar('una eleccion inexistente da 404', api('GET', '/api/electoral/elecciones/999999', $admin)->status() === 404);

$crearB = api('POST', '/api/electoral/elecciones', $admin, ['nombre' => 'Consulta 2027', 'tipo' => 'consulta', 'fecha' => '2027-03-13']);
$idB = (int) datos($crearB)['id'];

// Una sola activa a la vez.
api('POST', "/api/electoral/elecciones/{$idA}/activar", $admin);
comprobar('activar A deja una sola activa', cuenta('elections', 'activa = 1') === 1 && cuenta('elections', 'activa = 1 AND id = ?', [$idA]) === 1);
$activarB = api('POST', "/api/electoral/elecciones/{$idB}/activar", $admin);
comprobar('activar B desactiva A: sigue habiendo una sola', $activarB->status() === 200 && cuenta('elections', 'activa = 1') === 1 && cuenta('elections', 'activa = 1 AND id = ?', [$idB]) === 1);
$crearC = api('POST', '/api/electoral/elecciones', $admin, ['nombre' => 'Legislativas 2026', 'tipo' => 'legislativa', 'fecha' => '2026-03-08', 'activa' => true]);
$idC = (int) datos($crearC)['id'];
comprobar('crear una con activa=true desactiva las demas', cuenta('elections', 'activa = 1') === 1 && cuenta('elections', 'activa = 1 AND id = ?', [$idC]) === 1);
comprobar('el catalogo publico del preconteo lista solo la activa', count((array) (api('GET', '/api/preconteo/elecciones', null)->decoded()['data'] ?? [])) === 1
    && (api('GET', '/api/preconteo/elecciones', null)->decoded()['data'][0]['nombre'] ?? '') === 'Legislativas 2026');
api('POST', "/api/electoral/elecciones/{$idC}/desactivar", $admin);
comprobar('desactivar deja cero activas', cuenta('elections', 'activa = 1') === 0);
api('PUT', "/api/electoral/elecciones/{$idB}", $admin, ['activa' => true]);
api('PUT', "/api/electoral/elecciones/{$idA}", $admin, ['activa' => true]);
comprobar('PUT con activa=true tambien respeta la unica activa', cuenta('elections', 'activa = 1') === 1 && cuenta('elections', 'activa = 1 AND id = ?', [$idA]) === 1);

$lista = api('GET', '/api/electoral/elecciones', $admin);
comprobar('la lista trae los contadores por eleccion', count(datos($lista)) === 3 && isset(datos($lista)[0]['cargos'], datos($lista)[0]['candidatos'], datos($lista)[0]['actas']));

// =====================================================================
echo "=== 3. Cargos ===\n";

$cargoNuevo = api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Bogota', 'nivel' => 'municipal']);
comprobar('crear un cargo: 201', $cargoNuevo->status() === 201, $cargoNuevo->content());
$idAlcaldia = (int) datos($cargoNuevo)['id'];
$concejoNuevo = api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'concejo', 'nombre' => 'Concejo de Bogota', 'nivel' => 'municipal']);
$idConcejo = (int) datos($concejoNuevo)['id'];

comprobar('nivel invalido: 422', api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'x', 'nombre' => 'X', 'nivel' => 'barrial'])->status() === 422);
comprobar('tipo con mayusculas o espacios: 422', api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'Alcaldia Mayor', 'nombre' => 'X', 'nivel' => 'municipal'])->status() === 422);
$duplicado = api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'alcaldia', 'nombre' => 'ALCALDÍA DE BOGOTÁ', 'nivel' => 'municipal']);
comprobar('un cargo con el mismo nombre en la eleccion: 422', $duplicado->status() === 422 && isset(errorDe($duplicado)['nombre']));
comprobar('cargo en una eleccion inexistente: 404', api('POST', '/api/electoral/elecciones/999999/cargos', $admin, ['tipo' => 'x', 'nombre' => 'X', 'nivel' => 'municipal'])->status() === 404);

$cargos = api('GET', "/api/electoral/elecciones/{$idA}/cargos", $admin);
comprobar('lista los 2 cargos', count(datos($cargos)) === 2);
$upCargo = api('PUT', "/api/electoral/cargos/{$idConcejo}", $admin, ['nombre' => 'Concejo Distrital de Bogota']);
comprobar('actualizar un cargo: 200', $upCargo->status() === 200 && datos($upCargo)['nombre'] === 'Concejo Distrital de Bogota');
comprobar('el catalogo publico muestra los cargos de la eleccion', count((array) (api('GET', "/api/preconteo/elecciones/{$idA}/cargos", null)->decoded()['data'] ?? [])) === 2);

// =====================================================================
echo "=== 4. Candidatos ===\n";

$c1 = api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['nombre' => 'Ana Restrepo', 'numero_tarjeton' => 1, 'partido_politico' => 'Partido Uno']);
comprobar('crear un candidato: 201 (el numero JSON entero se guarda como texto)', $c1->status() === 201 && datos($c1)['numero_tarjeton'] === '1' && datos($c1)['activo'] === true, $c1->content());
$idC1 = (int) datos($c1)['id'];
$c2 = api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['nombre' => 'Bruno Salas', 'numero_tarjeton' => '02', 'partido_politico' => 'Partido Dos']);
$idC2 = (int) datos($c2)['id'];

$repetido = api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['nombre' => 'Otro', 'numero_tarjeton' => '01']);
comprobar('numero duplicado en el cargo (01 = 1): 422 con el error del campo', $repetido->status() === 422 && isset(errorDe($repetido)['numero_tarjeton']), $repetido->content());
comprobar('y no se crea el candidato', cuenta('candidates', 'election_position_id = ?', [$idAlcaldia]) === 2);
comprobar('el mismo numero en otro cargo es valido', api('POST', "/api/electoral/cargos/{$idConcejo}/candidatos", $admin, ['nombre' => 'Carla Diaz', 'numero_tarjeton' => '1'])->status() === 201);
comprobar('sin numero: 422', api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['nombre' => 'Sin numero'])->status() === 422);
comprobar('sin nombre: 422', api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['numero_tarjeton' => '9'])->status() === 422);
$blanco = api('POST', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, ['nombre' => 'Voto en blanco', 'numero_tarjeton' => '99']);
comprobar('el voto en blanco no se crea como candidato: 422', $blanco->status() === 422 && isset(errorDe($blanco)['nombre']), $blanco->content());
comprobar('cargo inexistente: 404', api('POST', '/api/electoral/cargos/999999/candidatos', $admin, ['nombre' => 'X', 'numero_tarjeton' => '1'])->status() === 404);

$cambioNumero = api('PUT', "/api/electoral/candidatos/{$idC2}", $admin, ['numero_tarjeton' => '1']);
comprobar('cambiar el numero a uno ocupado: 422', $cambioNumero->status() === 422 && isset(errorDe($cambioNumero)['numero_tarjeton']));
$mismoNumero = api('PUT', "/api/electoral/candidatos/{$idC2}", $admin, ['numero_tarjeton' => '2', 'nombre' => 'Bruno Salas Perez']);
comprobar('conservar su propio numero (02 -> 2) y cambiar el nombre: 200', $mismoNumero->status() === 200 && datos($mismoNumero)['nombre'] === 'Bruno Salas Perez', $mismoNumero->content());

$lc = api('GET', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin);
comprobar('lista ordenada por numero de tarjeton', array_column(datos($lc), 'id') === [$idC1, $idC2]);

$desactivar = api('PUT', "/api/electoral/candidatos/{$idC2}", $admin, ['activo' => false]);
comprobar('desactivar un candidato: 200', $desactivar->status() === 200 && datos($desactivar)['activo'] === false);
comprobar('solo_activos=1 no lo lista', count(datos(api('GET', "/api/electoral/cargos/{$idAlcaldia}/candidatos", $admin, [], [], ['solo_activos' => 1]))) === 1);
comprobar('el catalogo publico del preconteo tampoco', count((array) (api('GET', '/api/preconteo/candidatos', null, [], [], ['election_position_id' => $idAlcaldia])->decoded()['data'] ?? [])) === 1);
api('PUT', "/api/electoral/candidatos/{$idC2}", $admin, ['activo' => true]);
comprobar('reactivarlo: vuelve a salir', count((array) (api('GET', '/api/preconteo/candidatos', null, [], [], ['election_position_id' => $idAlcaldia])->decoded()['data'] ?? [])) === 2);

// =====================================================================
echo "=== 5. El preconteo y el lector de E-14 con candidatos creados por la API ===\n";

$acta = api('POST', '/api/internal/preconteo/acta', $admin, [
    'polling_table_id' => $mesa1->getKey(),
    'election_position_id' => $idAlcaldia,
    'total_sufragantes' => 400,
    'votos_nulos' => 30,
    'votos_no_marcados' => 20,
    'resultados' => [
        ['candidate_id' => $idC1, 'votos' => 200],
        ['candidate_id' => $idC2, 'votos' => 150],
    ],
]);
comprobar('un acta con candidatos creados por la API se carga: 201 y REPORTADA', $acta->status() === 201 && (datos($acta)['estado'] ?? '') === 'REPORTADA', $acta->content());
$idActa = (int) (datos($acta)['record_id'] ?? 0);

// Los agregados territoriales se calculan al validar el acta.
$validar = api('POST', "/api/internal/preconteo/acta/{$idActa}/validar", $admin, ['accion' => 'VALIDAR', 'comentario' => 'Coincide con el acta fisica']);
comprobar('el acta con candidatos de la API se valida: 200 VALIDADA', $validar->status() === 200 && ($validar->decoded()['data']['estado'] ?? '') === 'VALIDADA', $validar->content());

$resultados = api('GET', '/api/preconteo/resultados', null, [], [], ['election_position_id' => $idAlcaldia, 'scope_type' => 'MESA', 'scope_id' => $mesa1->getKey()]);
$filasRes = (array) ($resultados->decoded()['resultados'] ?? $resultados->decoded()['data']['resultados'] ?? []);
comprobar('los resultados por candidato salen con su nombre', $resultados->status() === 200 && count($filasRes) === 2
    && str_contains($resultados->content(), 'Ana Restrepo') && str_contains($resultados->content(), 'Partido Dos'), substr($resultados->content(), 0, 300));
comprobar('y con sus votos (200 y 150)', str_contains($resultados->content(), '200') && str_contains($resultados->content(), '150'));

$record = PrecountRecord::find($idActa);
$contexto = (new LecturaActaService(new FakeLectorE14()))->construirContexto($record);
$numeros = array_column($contexto['candidatos'], 'numero_tarjeton', 'candidate_id');
comprobar('el contexto del lector E-14 trae los candidatos de la API con su numero y partido', count($contexto['candidatos']) === 2
    && ($numeros[$idC1] ?? null) === '1' && ($numeros[$idC2] ?? null) === '2'
    && in_array('Partido Uno', array_column($contexto['candidatos'], 'partido'), true) && ($contexto['cargo']['nombre'] ?? '') === 'Alcaldia de Bogota', json_encode($contexto));

// =====================================================================
echo "=== 6. Lo que tiene votos o actas no se borra ===\n";

$delVotos = api('DELETE', "/api/electoral/candidatos/{$idC1}", $admin);
comprobar('borrar un candidato con votos: 409', $delVotos->status() === 409 && cuenta('candidates', 'id = ?', [$idC1]) === 1, (string) $delVotos->status());
comprobar('el mensaje manda a desactivarlo', str_contains((string) ($delVotos->decoded()['message'] ?? ''), 'desactivelo'));
$delCargo = api('DELETE', "/api/electoral/cargos/{$idAlcaldia}", $admin);
comprobar('borrar un cargo con actas: 409 y no se pierde ni un candidato', $delCargo->status() === 409 && cuenta('election_positions', 'id = ?', [$idAlcaldia]) === 1 && cuenta('candidates', 'election_position_id = ?', [$idAlcaldia]) === 2);
$delEleccion = api('DELETE', "/api/electoral/elecciones/{$idA}", $admin);
comprobar('borrar una eleccion con actas: 409', $delEleccion->status() === 409 && cuenta('elections', 'id = ?', [$idA]) === 1 && cuenta('precount_records') === 1);

$sinVotos = api('POST', "/api/electoral/cargos/{$idConcejo}/candidatos", $admin, ['nombre' => 'Sin votos', 'numero_tarjeton' => '5']);
$idSinVotos = (int) datos($sinVotos)['id'];
comprobar('borrar un candidato sin votos: 200', api('DELETE', "/api/electoral/candidatos/{$idSinVotos}", $admin)->status() === 200 && cuenta('candidates', 'id = ?', [$idSinVotos]) === 0);
comprobar('borrar un cargo sin actas: 200 y se van sus candidatos', api('DELETE', "/api/electoral/cargos/{$idConcejo}", $admin)->status() === 200
    && cuenta('election_positions', 'id = ?', [$idConcejo]) === 0 && cuenta('candidates', 'election_position_id = ?', [$idConcejo]) === 0);
comprobar('borrar una eleccion sin actas: 200', api('DELETE', "/api/electoral/elecciones/{$idC}", $admin)->status() === 200 && cuenta('elections', 'id = ?', [$idC]) === 0);

// =====================================================================
echo "=== 7. Importacion masiva de candidatos ===\n";

$plantilla = api('GET', '/api/electoral/candidatos/plantilla', $admin);
$tipoPlantilla = '';
foreach ($plantilla->headers() as $nombre => $valor) {
    if (strtolower((string) $nombre) === 'content-type') {
        $tipoPlantilla = (string) $valor;
    }
}
comprobar('la plantilla se descarga como CSV con cargo, numero, nombre y partido', $plantilla->status() === 200 && str_contains($tipoPlantilla, 'text/csv') && str_contains($plantilla->content(), 'cargo,numero,nombre,partido'), $tipoPlantilla);

// Concejo vuelve a crearse (se borro arriba) para tener dos cargos.
$concejo2 = api('POST', "/api/electoral/elecciones/{$idA}/cargos", $admin, ['tipo' => 'concejo', 'nombre' => 'Concejo de Bogota', 'nivel' => 'municipal']);
$idConcejo = (int) datos($concejo2)['id'];

$cuerpoCsv = "cargo,numero,nombre,partido\r\n"
    . "Alcaldia de Bogota,3,Carla Duarte,Partido Tres\r\n"          // crear
    . "Alcaldia de Bogota,4,Diego Ortiz,\r\n"                       // crear (sin partido)
    . "alcaldia,1,Ana Restrepo Gomez,Partido Uno\r\n"                // actualizar (por tipo)
    . "Concejo de Bogota,10,Lista del Partido X,Partido X\r\n"       // crear
    . "Concejo de Bogota,010,Repetido,Partido X\r\n"                 // error: 10 = 010 repetido en el archivo
    . "Gobernacion,1,Sin cargo,Partido Y\r\n"                        // error: el cargo no existe
    . ",5,Sin cargo,\r\n"                                            // error: faltan campos
    . "Alcaldia de Bogota,5,VOTO EN BLANCO,\r\n";                    // error: no es candidato
$rutaCsv = csvTemporal('candidatos.csv', $cuerpoCsv);

$antes = cuenta('candidates');
[$campos, $archivos] = subida($rutaCsv, 'candidatos.csv', ['modo' => 'simulacion']);
$sim = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, $campos, $archivos);
comprobar('simulacion: 200 y no escribe nada', $sim->status() === 200 && cuenta('candidates') === $antes && datos($sim)['escribio'] === false, $sim->content());
comprobar('simulacion: cuenta 3 por crear, 1 por actualizar y 4 errores', datos($sim)['creados'] === 3 && datos($sim)['actualizados'] === 1 && datos($sim)['sin_cambio'] === 0 && datos($sim)['errores'] === 4,
    json_encode(array_intersect_key(datos($sim), array_flip(['creados', 'actualizados', 'sin_cambio', 'errores']))));
comprobar('simulacion: el detalle explica cada error con su fila', count(datos($sim)['detalle']) === 4 && datos($sim)['detalle'][0]['fila'] === 6
    && str_contains(implode(' ', array_column(datos($sim)['detalle'], 'mensaje')), 'no existe en esta eleccion'));

[$campos, $archivos] = subida($rutaCsv, 'candidatos.csv');
$sinModo = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, $campos, $archivos);
comprobar('sin modo es simulacion', $sinModo->status() === 200 && datos($sinModo)['modo'] === 'simulacion' && cuenta('candidates') === $antes);

[$campos, $archivos] = subida($rutaCsv, 'candidatos.csv', ['modo' => 'real']);
$real = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, $campos, $archivos);
comprobar('real: aplica 3 altas y 1 cambio', $real->status() === 200 && datos($real)['escribio'] === true && cuenta('candidates') === $antes + 3, $real->content());
comprobar('real: Carla (3) y Diego (4) en la alcaldia, la lista X (10) en el concejo', cuenta('candidates', "election_position_id = ? AND numero_tarjeton IN ('3', '4')", [$idAlcaldia]) === 2
    && cuenta('candidates', "election_position_id = ? AND numero_tarjeton = '10' AND partido_politico = 'Partido X'", [$idConcejo]) === 1);
comprobar('real: Diego queda sin partido y Ana con su nombre nuevo', cuenta('candidates', "nombre = 'Diego Ortiz' AND partido_politico IS NULL") === 1
    && cuenta('candidates', 'id = ? AND nombre = ?', [$idC1, 'Ana Restrepo Gomez']) === 1);
comprobar('real: el candidato actualizado conserva su id y sus votos', cuenta('precount_votes', 'candidate_id = ?', [$idC1]) === 1);

$despues = cuenta('candidates');
$otra = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida($rutaCsv, 'candidatos.csv', ['modo' => 'real']));
comprobar('idempotente: la segunda vez no crea ni actualiza nada', datos($otra)['creados'] === 0 && datos($otra)['actualizados'] === 0 && datos($otra)['sin_cambio'] === 4 && datos($otra)['errores'] === 4 && cuenta('candidates') === $despues,
    json_encode(array_intersect_key(datos($otra), array_flip(['creados', 'actualizados', 'sin_cambio', 'errores']))));

// Excel
$libro = new Spreadsheet();
$libro->getActiveSheet()->fromArray([
    ['Cargo', 'Número', 'Candidato', 'Partido político'],
    ['Alcaldia de Bogota', 6, 'Elena Mora', 'Partido Seis'],
    ['Concejo de Bogota', 11, 'Lista Partido Y', 'Partido Y'],
], null, 'A1');
$rutaXlsx = $temporal . '/candidatos.xlsx';
(new Xlsx($libro))->save($rutaXlsx);
$xl = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida($rutaXlsx, 'candidatos.xlsx', ['modo' => 'real']));
comprobar('XLSX: lee los encabezados con tildes y crea 2 candidatos (numeros de celda numerica)', $xl->status() === 200 && datos($xl)['creados'] === 2 && cuenta('candidates', "numero_tarjeton = '6' AND nombre = 'Elena Mora'") === 1, $xl->content());

// CSV de Excel en espanol: punto y coma y Windows-1252
$cp1252 = csvTemporal('cp1252.csv', mb_convert_encoding("cargo;numero;nombre;partido\r\nAlcaldia de Bogota;7;José Ñúñez;Partido Siete\r\n", 'Windows-1252', 'UTF-8'));
$puntoComa = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida($cp1252, 'cp1252.csv', ['modo' => 'real']));
comprobar('CSV con ; y Windows-1252: conserva tildes y enie', $puntoComa->status() === 200 && cuenta('candidates', "nombre = 'José Ñúñez'") === 1, $puntoComa->content());

// Validaciones del archivo
$sinColumna = api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida(csvTemporal('mala.csv', "cargo,nombre\r\nX,Y\r\n"), 'mala.csv'));
comprobar('faltan columnas obligatorias: 422', $sinColumna->status() === 422 && isset(errorDe($sinColumna)['archivo']));
comprobar('extension no permitida: 422', api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida(csvTemporal('x.txt', 'hola'), 'x.txt'))->status() === 422);
comprobar('sin archivo: 422', api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ['modo' => 'real'])->status() === 422);
comprobar('modo invalido: 422', api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $admin, ...subida($rutaCsv, 'candidatos.csv', ['modo' => 'quizas']))->status() === 422);
comprobar('eleccion inexistente: 404', api('POST', '/api/electoral/elecciones/999999/candidatos/importar', $admin, ...subida($rutaCsv, 'candidatos.csv'))->status() === 404);
comprobar('el testigo no importa: 403', api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $testigo, ...subida($rutaCsv, 'candidatos.csv'))->status() === 403);
comprobar('el coordinador tampoco: 403', api('POST', "/api/electoral/elecciones/{$idA}/candidatos/importar", $coordinador, ...subida($rutaCsv, 'candidatos.csv'))->status() === 403);

// =====================================================================
echo "=== 8. Interfaz web ===\n";

$html = ['Accept' => 'text/html'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $campos = [], array $archivos = [], ?array $cabeceras = null): Response => $app->handle(
    Request::create($metodo, $ruta, [], $campos + ($metodo === 'POST' ? ['_token' => Session::token()] : []), $cabeceras ?? $html, $archivos)
);

$_SESSION = [];
comprobar('sin sesion redirige a la entrada', $web('GET', '/electoral/elecciones')->status() === 302);

$entrar($testigo);
comprobar('un testigo no abre el listado: redirige a /testigos', redirigeATestigos($web('GET', '/electoral/elecciones')));
$entrar($coordinador);
$menuCoord = $web('GET', '/perfil');
comprobar('el coordinador no ve el enlace del menu y tampoco abre las pantallas', !str_contains($menuCoord->content(), '/electoral/elecciones')
    && $web('GET', '/electoral/elecciones')->status() === 403 && $web('GET', "/electoral/elecciones/{$idA}")->status() === 403 && $web('GET', "/electoral/cargos/{$idAlcaldia}")->status() === 403);
comprobar('el coordinador no puede crear por la web: 403', $web('POST', '/electoral/elecciones', ['nombre' => 'X', 'tipo' => 'territorial', 'fecha' => '2027-10-24'])->status() === 403 && cuenta('elections', "nombre = 'X'") === 0);

$entrar($admin);
$listado = $web('GET', '/electoral/elecciones');
comprobar('admin_campana abre el listado: 200 con sus elecciones y el menu', $listado->status() === 200 && str_contains($listado->content(), 'Territoriales 2027 (oficial)')
    && str_contains($listado->content(), 'href="/electoral/elecciones"'), (string) $listado->status());

$antesE = cuenta('elections');
$alta = $web('POST', '/electoral/elecciones', ['_form' => 'eleccion-nueva', 'nombre' => 'Presidencial 2030', 'tipo' => 'presidencial', 'fecha' => '2030-05-31']);
comprobar('crear una eleccion por la web redirige y la crea', $alta->status() === 302 && cuenta('elections') === $antesE + 1 && cuenta('elections', "nombre = 'Presidencial 2030' AND year = 2030") === 1);
$altaMala = $web('POST', '/electoral/elecciones', ['_form' => 'eleccion-nueva', 'nombre' => '', 'tipo' => 'presidencial', 'fecha' => '2030-05-31']);
$conError = $web('GET', '/electoral/elecciones');
comprobar('con un error no se crea y el formulario muestra el aviso', $altaMala->status() === 302 && cuenta('elections') === $antesE + 1 && str_contains($conError->content(), 'obligatorio'), (string) $altaMala->status());
$idPresidencial = (int) $db->selectOne("SELECT id FROM elections WHERE nombre = 'Presidencial 2030'")['id'];

$verEleccion = $web('GET', "/electoral/elecciones/{$idA}");
comprobar('la pantalla de la eleccion lista sus cargos, ofrece la plantilla y el importador', $verEleccion->status() === 200 && str_contains($verEleccion->content(), 'Alcaldia de Bogota')
    && str_contains($verEleccion->content(), '/electoral/candidatos/plantilla') && str_contains($verEleccion->content(), 'data-importador-candidatos') && str_contains($verEleccion->content(), 'importar-candidatos.js'));
comprobar('una eleccion inexistente por la web redirige', $web('GET', '/electoral/elecciones/999999')->status() === 302);

$activarWeb = $web('POST', "/electoral/elecciones/{$idPresidencial}/activar");
comprobar('activar por la web deja una sola activa', $activarWeb->status() === 302 && cuenta('elections', 'activa = 1') === 1 && cuenta('elections', 'activa = 1 AND id = ?', [$idPresidencial]) === 1);
$editarWeb = $web('POST', "/electoral/elecciones/{$idPresidencial}", ['_form' => 'eleccion-editar', 'nombre' => 'Presidencial 2030 - primera vuelta']);
comprobar('editar por la web conserva la bandera de activa', $editarWeb->status() === 302 && cuenta('elections', "id = ? AND nombre = 'Presidencial 2030 - primera vuelta' AND activa = 1", [$idPresidencial]) === 1);

$cargoWeb = $web('POST', "/electoral/elecciones/{$idPresidencial}/cargos", ['_form' => 'cargo-nuevo', 'tipo' => 'presidencia', 'nombre' => 'Presidencia', 'nivel' => 'nacional']);
$idPresidencia = (int) ($db->selectOne("SELECT id FROM election_positions WHERE election_id = ? AND tipo = 'presidencia'", [$idPresidencial])['id'] ?? 0);
comprobar('crear un cargo por la web', $cargoWeb->status() === 302 && $idPresidencia > 0);

$verCargo = $web('GET', "/electoral/cargos/{$idAlcaldia}");
comprobar('la pantalla del cargo lista candidatos con numero y partido', $verCargo->status() === 200 && str_contains($verCargo->content(), 'Ana Restrepo Gomez') && str_contains($verCargo->content(), 'Partido Dos'));
comprobar('los candidatos con votos no ofrecen "Eliminar" (solo desactivar)', str_contains($verCargo->content(), 'Con votos') && str_contains($verCargo->content(), 'Desactivar'));
$editando = $app->handle(Request::create('GET', "/electoral/cargos/{$idAlcaldia}", ['editar' => $idC2], [], $html));
comprobar('?editar= abre el formulario de edicion del candidato', str_contains($editando->content(), 'Editar candidato') && str_contains($editando->content(), "/electoral/candidatos/{$idC2}"));

$altaCand = $web('POST', "/electoral/cargos/{$idPresidencia}/candidatos", ['_form' => 'candidato-nuevo', 'nombre' => 'Fernanda Rios', 'numero_tarjeton' => '1', 'partido_politico' => 'Partido F']);
comprobar('crear un candidato por la web', $altaCand->status() === 302 && cuenta('candidates', "election_position_id = ? AND nombre = 'Fernanda Rios'", [$idPresidencia]) === 1);
$altaRepetida = $web('POST', "/electoral/cargos/{$idPresidencia}/candidatos", ['_form' => 'candidato-nuevo', 'nombre' => 'Otra Persona', 'numero_tarjeton' => '01']);
$paginaError = $web('GET', "/electoral/cargos/{$idPresidencia}");
comprobar('un numero repetido por la web no crea nada y avisa', $altaRepetida->status() === 302 && cuenta('candidates', 'election_position_id = ?', [$idPresidencia]) === 1 && str_contains($paginaError->content(), 'ya lo tiene'));

$idFernanda = (int) $db->selectOne("SELECT id FROM candidates WHERE nombre = 'Fernanda Rios'")['id'];
$estadoWeb = $web('POST', "/electoral/candidatos/{$idFernanda}/estado", ['activo' => '0']);
comprobar('desactivar por la web', $estadoWeb->status() === 302 && cuenta('candidates', 'id = ? AND activo = 0', [$idFernanda]) === 1);
$borrarConVotos = $web('POST', "/electoral/candidatos/{$idC1}/borrar");
$avisoBorrado = $web('GET', "/electoral/cargos/{$idAlcaldia}");
comprobar('borrar un candidato con votos por la web: no lo borra y avisa', $borrarConVotos->status() === 302 && cuenta('candidates', 'id = ?', [$idC1]) === 1 && str_contains($avisoBorrado->content(), 'votos registrados'));
$borrarWeb = $web('POST', "/electoral/candidatos/{$idFernanda}/borrar");
comprobar('borrar uno sin votos por la web', $borrarWeb->status() === 302 && cuenta('candidates', 'id = ?', [$idFernanda]) === 0);
$borrarEleccionConActas = $web('POST', "/electoral/elecciones/{$idA}/borrar");
comprobar('borrar una eleccion con actas por la web: no la borra', $borrarEleccionConActas->status() === 302 && cuenta('elections', 'id = ?', [$idA]) === 1);

$importWeb = $web('POST', "/electoral/elecciones/{$idA}/candidatos/importar", ['modo' => 'simulacion'], subida($rutaCsv, 'candidatos.csv')[1], ['Accept' => 'application/json']);
$cuerpoWeb = json_decode($importWeb->content(), true);
comprobar('importar por la web responde JSON con el resumen de la simulacion', $importWeb->status() === 200 && ($cuerpoWeb['data']['modo'] ?? '') === 'simulacion' && ($cuerpoWeb['data']['sin_cambio'] ?? null) === 4, $importWeb->content());
$sinArchivoWeb = $web('POST', "/electoral/elecciones/{$idA}/candidatos/importar", ['modo' => 'simulacion'], [], ['Accept' => 'application/json']);
comprobar('importar por la web sin archivo: 422', $sinArchivoWeb->status() === 422);
$plantillaWeb = $web('GET', '/electoral/candidatos/plantilla');
comprobar('la plantilla se descarga desde la web', $plantillaWeb->status() === 200 && str_contains($plantillaWeb->content(), 'cargo,numero,nombre,partido'));
$sinToken = $app->handle(Request::create('POST', '/electoral/elecciones', [], ['nombre' => 'Sin token', 'tipo' => 'territorial', 'fecha' => '2027-10-24'], $html));
comprobar('sin token CSRF el formulario se rechaza', $sinToken->status() === 302 && cuenta('elections', "nombre = 'Sin token'") === 0);

// =====================================================================
echo "=== 9. Migracion (idempotencia) ===\n";

$salida = [];
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/scripts/migrar.php') . ' 2>&1', $salida);
$salida = [];
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/scripts/migrar.php') . ' 2>&1', $salida);
comprobar('migrar.php repetido no duplica el permiso ni en admin_campana', cuenta('permissions', "name = 'electoral.configurar'") === 1
    && substr_count((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'admin_campana'")['permissions'], 'electoral.configurar') === 1, implode(' | ', array_slice($salida, -3)));

limpiar();

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";

exit($falla === 0 ? 0 : 1);
