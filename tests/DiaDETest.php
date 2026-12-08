<?php

declare(strict_types=1);

/**
 * Prueba de la Fase E del dia D: incidencias del testigo y reclamaciones ante
 * los jurados de votacion (API, gestion, fotos con guarda, auditoria,
 * exportaciones, interfaz web y roles).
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
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\NovedadImagenService;

$app = App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');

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

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'novedad_evidencias', 'reclamaciones_mesa', 'incidencias_mesa',
    'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
// TRUNCATE no dispara los triggers de solo insercion.
$db->exec('TRUNCATE TABLE `auditoria`');

$archivosCreados = [];
register_shutdown_function(static function () use (&$archivosCreados): void {
    foreach ($archivosCreados as $ruta) {
        @unlink($ruta);
    }
});

// ---------------------------------------------------------------------
// Datos: dos municipios, tres mesas, un cargo de Arauca y un acta
// ---------------------------------------------------------------------
$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$araucaM = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$saravena = Municipio::create([
    'codigo' => '81736', 'codigo_departamento' => '81', 'codigo_municipio' => '736',
    'nombre' => 'Saravena', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$puestoA = PuestoVotacion::create(['codigo' => 'PV-A', 'municipio_id' => $araucaM->getKey(), 'nombre' => 'Colegio A', 'direccion' => 'C1', 'numero_mesas' => 2]);
$puestoB = PuestoVotacion::create(['codigo' => 'PV-B', 'municipio_id' => $saravena->getKey(), 'nombre' => 'Colegio B', 'direccion' => 'C2', 'numero_mesas' => 1]);
$mesaA1 = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoA->getKey(), 'votantes_habilitados' => 300]);
$mesaA2 = Mesa::create(['numero' => '002', 'puesto_votacion_id' => $puestoA->getKey(), 'votantes_habilitados' => 300]);
$mesaB1 = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoB->getKey(), 'votantes_habilitados' => 300]);

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales', 'activa' => true]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $araucaM->getKey(),
]);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno', 'numero_tarjeton' => '02', 'activo' => true]);

function usuarioDe(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N' . $doc, 'last_name' => 'A',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$testigo = usuarioDe('testigo', 'e-testigo@plataforma.test', '4111111111');
$testigoB = usuarioDe('testigo', 'e-testigob@plataforma.test', '4222222222');
$testigoLibre = usuarioDe('testigo', 'e-libre@plataforma.test', '4333333333');
$coord = usuarioDe('coordinador', 'e-coord@plataforma.test', '4444444444');
$admin = usuarioDe('admin_campana', 'e-admin@plataforma.test', '4555555555');
$analista = usuarioDe('analista', 'e-analista@plataforma.test', '4666666666');
$juridico = usuarioDe('juridico', 'e-juridico@plataforma.test', '4777777777');

$cargoC = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana E', 'slug' => 'campana-e', 'cargo_electoral_id' => $cargoC->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa',
]);

$rolTestigo = Role::where('name', 'testigo')->first();
foreach ([$testigo, $testigoB, $testigoLibre] as $u) {
    $u->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
}

// testigo: mesa A1 (en el puesto A); testigoB: mesa B1; testigoLibre: sin asignacion.
foreach ([[$testigo, $mesaA1], [$testigoB, $mesaB1]] as [$u, $m]) {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $u->getKey(),
        'puesto_votacion_id' => $m->getAttribute('puesto_votacion_id'), 'mesa_id' => $m->getKey(),
        'tipo' => 'principal', 'is_active' => true,
    ]);
}

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cab = static fn (User $u): array => $json + ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$cabs = [
    'testigo' => $cab($testigo), 'testigoB' => $cab($testigoB), 'libre' => $cab($testigoLibre), 'coord' => $cab($coord),
    'admin' => $cab($admin), 'analista' => $cab($analista), 'juridico' => $cab($juridico),
];

$llamar = static fn (string $metodo, string $ruta, ?string $quien, array $cuerpo = [], array $query = []): Response => $GLOBALS['app']->handle(
    Request::create($metodo, $ruta, $query, $cuerpo, $quien === null ? $GLOBALS['json'] : $GLOBALS['cabs'][$quien])
);
$cuenta = static fn (string $tabla, string $donde = '1 = 1', array $bind = []): int => (int) $GLOBALS['db']->selectOne(
    "SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}",
    $bind
)['n'];
$fila = static fn (string $sql, array $bind = []): ?array => $GLOBALS['db']->selectOne($sql, $bind);

$uuid = static fn (): string => sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff));
$png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

// =====================================================================
echo "=== 1. Permisos y rol juridico ===\n";

$permisos = static fn (string $rol): array => Role::where('name', $rol)->first()->permissionList();
$cuatro = ['diad.incidencias.view', 'diad.incidencias.manage', 'diad.reclamaciones.view', 'diad.reclamaciones.manage'];
comprobar('coordinador y admin_campana tienen los cuatro permisos', array_diff($cuatro, $permisos('coordinador')) === [] && array_diff($cuatro, $permisos('admin_campana')) === []);
comprobar('analista: solo los dos .view', in_array('diad.incidencias.view', $permisos('analista'), true) && in_array('diad.reclamaciones.view', $permisos('analista'), true)
    && !in_array('diad.incidencias.manage', $permisos('analista'), true) && !in_array('diad.reclamaciones.manage', $permisos('analista'), true));
comprobar('testigo: ninguno de los nuevos', array_intersect($cuatro, $permisos('testigo')) === []);
comprobar('juridico existe con reclamaciones view/manage, incidencias.view, actas.view y tablero.view', array_diff(
    ['diad.reclamaciones.view', 'diad.reclamaciones.manage', 'diad.incidencias.view', 'diad.actas.view', 'diad.tablero.view'],
    $permisos('juridico')
) === [] && !in_array('diad.incidencias.manage', $permisos('juridico'), true));
foreach ($cuatro as $p) {
    comprobar("existe el permiso {$p} en la tabla permissions", $cuenta('permissions', 'name = ?', [$p]) === 1);
}
comprobar('existen las tablas de la fase', $cuenta('information_schema.TABLES', "TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('incidencias_mesa', 'reclamaciones_mesa', 'novedad_evidencias')") === 3);

// =====================================================================
echo "=== 2. Crear incidencia: asignacion ===\n";

$bodyInc = static fn (array $extra = []): array => $extra + [
    'tipo' => 'compra_votos', 'mesa_id' => $GLOBALS['mesaA1']->getKey(), 'descripcion' => 'Se ofrece dinero a la salida de la mesa por el voto.',
    'uuid_cliente' => $GLOBALS['uuid'](),
];

$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc());
comprobar('testigo con asignacion: 201', $r->status() === 201, $r->content());
$incId = (int) ($r->decoded()['data']['id'] ?? 0);
$inc = $fila('SELECT * FROM incidencias_mesa WHERE id = ?', [$incId]);
comprobar('compra_votos entra con gravedad critica y estado abierta', $inc !== null && $inc['gravedad'] === 'critica' && $inc['estado'] === 'abierta');
comprobar('guarda el puesto de la mesa y quien la reporto', $inc !== null && (int) $inc['puesto_id'] === (int) $puestoA->getKey() && (int) $inc['reportado_por'] === (int) $testigo->getKey());

$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['tipo' => 'apertura_tardia']));
comprobar('apertura_tardia entra con gravedad media', ($r->decoded()['data']['registro']['gravedad'] ?? '') === 'media');
$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['tipo' => 'falta_jurados']));
comprobar('falta_jurados entra con gravedad alta', ($r->decoded()['data']['registro']['gravedad'] ?? '') === 'alta');
$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['gravedad' => 'baja']));
comprobar('el testigo no puede fijar la gravedad', ($r->decoded()['data']['registro']['gravedad'] ?? '') === 'critica');

comprobar('sin asignacion: 403', $llamar('POST', '/api/testigos/incidencias', 'libre', $bodyInc())->status() === 403);
comprobar('mesa ajena (de otro puesto): 403', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['mesa_id' => $mesaB1->getKey()]))->status() === 403);
comprobar('otra mesa del mismo puesto sin asignacion directa: 403', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['mesa_id' => $mesaA2->getKey()]))->status() === 403);
comprobar('sin token: 401', $llamar('POST', '/api/testigos/incidencias', null, $bodyInc())->status() === 401);
comprobar('el analista no tiene diad.actas.create: 403', $llamar('POST', '/api/testigos/incidencias', 'analista', $bodyInc())->status() === 403);

$porPuesto = ['tipo' => 'orden_publico', 'puesto_id' => $puestoA->getKey(), 'descripcion' => 'Disturbios frente al puesto de votacion.', 'uuid_cliente' => $uuid()];
$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $porPuesto);
comprobar('incidencia de puesto (sin mesa) con asignacion en ese puesto: 201 y mesa_id nulo', $r->status() === 201 && array_key_exists('mesa_id', $r->decoded()['data']['registro'] ?? []) && $r->decoded()['data']['registro']['mesa_id'] === null, $r->content());
comprobar('incidencia de un puesto sin asignacion: 403', $llamar('POST', '/api/testigos/incidencias', 'testigo', ['puesto_id' => $puestoB->getKey(), 'uuid_cliente' => $uuid()] + $porPuesto)->status() === 403);
comprobar('el coordinador reporta en cualquier mesa: 201', $llamar('POST', '/api/testigos/incidencias', 'coord', $bodyInc(['mesa_id' => $mesaB1->getKey()]))->status() === 201);

// =====================================================================
echo "=== 3. Idempotencia por uuid_cliente ===\n";

$u1 = $uuid();
$antes = $cuenta('incidencias_mesa');
$r1 = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['uuid_cliente' => $u1]));
$r2 = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['uuid_cliente' => $u1]));
comprobar('primer envio 201 y reintento 200 con duplicada', $r1->status() === 201 && $r2->status() === 200 && ($r2->decoded()['data']['duplicada'] ?? false) === true, $r2->content());
comprobar('dos POST con el mismo uuid crean un solo registro', $cuenta('incidencias_mesa') === $antes + 1);
comprobar('el reintento devuelve el mismo registro', ($r1->decoded()['data']['id'] ?? 0) === ($r2->decoded()['data']['id'] ?? -1));
comprobar('el uuid de otro usuario: 409', $llamar('POST', '/api/testigos/incidencias', 'coord', $bodyInc(['uuid_cliente' => $u1]))->status() === 409);
comprobar('un uuid mal formado: 422', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['uuid_cliente' => 'no-es-un-uuid']))->status() === 422);

// =====================================================================
echo "=== 4. Validaciones de la incidencia ===\n";

comprobar('tipo invalido: 422', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['tipo' => 'inventado']))->status() === 422);
comprobar('descripcion corta: 422', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['descripcion' => 'corta']))->status() === 422);
comprobar('descripcion de solo espacios: 422', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['descripcion' => str_repeat(' ', 20)]))->status() === 422);
comprobar('descripcion de mas de 2000 caracteres: 422', $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['descripcion' => str_repeat('a', 2001)]))->status() === 422);
comprobar('mesa inexistente: 422', $llamar('POST', '/api/testigos/incidencias', 'coord', $bodyInc(['mesa_id' => 999999]))->status() === 422);
comprobar('sin mesa ni puesto: 422', $llamar('POST', '/api/testigos/incidencias', 'coord', ['tipo' => 'otro', 'descripcion' => 'Algo ocurrio en el puesto hoy.'])->status() === 422);

$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['latitud' => 40.7, 'longitud' => -74.0]));
$f = $fila('SELECT latitud, longitud FROM incidencias_mesa WHERE id = ?', [(int) ($r->decoded()['data']['id'] ?? 0)]);
comprobar('coordenadas fuera de Colombia: 201 y se guardan nulas', $r->status() === 201 && $f !== null && $f['latitud'] === null && $f['longitud'] === null);
$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['latitud' => 7.0888, 'longitud' => -70.7591]));
$f = $fila('SELECT latitud, longitud FROM incidencias_mesa WHERE id = ?', [(int) ($r->decoded()['data']['id'] ?? 0)]);
comprobar('coordenadas de Arauca: se guardan', $f !== null && abs((float) $f['latitud'] - 7.0888) < 0.0001 && abs((float) $f['longitud'] + 70.7591) < 0.0001);
$r = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['ocurrida_at' => '2099-01-01T00:00:00Z']));
$f = $fila('SELECT ocurrida_at FROM incidencias_mesa WHERE id = ?', [(int) ($r->decoded()['data']['id'] ?? 0)]);
comprobar('una hora de ocurrencia en el futuro se reemplaza por la del servidor', $f !== null && strtotime((string) $f['ocurrida_at']) < time() + 700);

// =====================================================================
echo "=== 5. Crear reclamacion ===\n";

$votos = [['candidate_id' => $candA->getKey(), 'votos' => 200], ['candidate_id' => $candB->getKey(), 'votos' => 150]];
$acta = $llamar('POST', '/api/internal/preconteo/acta', 'testigo', [
    'polling_table_id' => $mesaA1->getKey(), 'election_position_id' => $alcaldia->getKey(), 'total_sufragantes' => 100,
    'votos_nulos' => 30, 'votos_no_marcados' => 20, 'resultados' => $votos,
]);
$actaId = (int) ($acta->decoded()['data']['record_id'] ?? 0);
comprobar('acta de prueba con suma invalida: 201', $acta->status() === 201 && $actaId > 0, $acta->content());

$bodyRec = static fn (array $extra = []): array => $extra + [
    'mesa_id' => $GLOBALS['mesaA1']->getKey(), 'causal' => 'error_aritmetico',
    'hechos' => 'Las sumas del acta no cuadran y los jurados no quisieron corregirla.',
    'peticion' => 'Recuento de votos', 'respuesta_jurado' => 'rechazada', 'recuento_realizado' => false,
    'precount_record_id' => $GLOBALS['actaId'], 'uuid_cliente' => $GLOBALS['uuid'](),
];

$r = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec());
comprobar('reclamacion con acta vinculada: 201', $r->status() === 201, $r->content());
$recId = (int) ($r->decoded()['data']['id'] ?? 0);
$rec = $fila('SELECT * FROM reclamaciones_mesa WHERE id = ?', [$recId]);
comprobar('guarda causal, respuesta del jurado, acta y cargo (derivado del acta)', $rec !== null && $rec['causal'] === 'error_aritmetico'
    && $rec['respuesta_jurado'] === 'rechazada' && (int) $rec['precount_record_id'] === $actaId && (int) $rec['election_position_id'] === (int) $alcaldia->getKey()
    && (int) $rec['recuento_realizado'] === 0 && $rec['estado'] === 'abierta');

comprobar('causal invalida: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['causal' => 'porque_si']))->status() === 422);
comprobar('hechos cortos: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['hechos' => 'corto']))->status() === 422);
comprobar('respuesta del jurado invalida: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['respuesta_jurado' => 'tal_vez']))->status() === 422);

$actaOtra = $llamar('POST', '/api/internal/preconteo/acta', 'coord', [
    'polling_table_id' => $mesaA2->getKey(), 'election_position_id' => $alcaldia->getKey(), 'total_sufragantes' => 400,
    'votos_nulos' => 30, 'votos_no_marcados' => 20, 'resultados' => $votos,
]);
$actaOtraId = (int) ($actaOtra->decoded()['data']['record_id'] ?? 0);
$r = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['precount_record_id' => $actaOtraId]));
comprobar('precount_record_id de otra mesa: 422', $r->status() === 422 && isset($r->decoded()['errors']['precount_record_id']), $r->content());
comprobar('precount_record_id inexistente: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['precount_record_id' => 999999]))->status() === 422);
comprobar('cargo distinto al del acta indicada: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['election_position_id' => 999999]))->status() === 422);
comprobar('sin mesa: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', ['causal' => 'otra', 'hechos' => 'Hechos con suficiente detalle para el registro.'])->status() === 422);
comprobar('mesa inexistente: 422', $llamar('POST', '/api/testigos/reclamaciones', 'coord', $bodyRec(['mesa_id' => 999999, 'precount_record_id' => null]))->status() === 422);
comprobar('mesa ajena: 403', $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['mesa_id' => $mesaB1->getKey(), 'precount_record_id' => null]))->status() === 403);
comprobar('testigo sin asignacion: 403', $llamar('POST', '/api/testigos/reclamaciones', 'libre', $bodyRec())->status() === 403);
comprobar('el cargo de Arauca no aplica a una mesa de Saravena: 422', $llamar('POST', '/api/testigos/reclamaciones', 'testigoB', $bodyRec([
    'mesa_id' => $mesaB1->getKey(), 'precount_record_id' => null, 'election_position_id' => $alcaldia->getKey(),
]))->status() === 422);
comprobar('sin acta ni cargo, con mesa propia: 201', $llamar('POST', '/api/testigos/reclamaciones', 'testigoB', $bodyRec([
    'mesa_id' => $mesaB1->getKey(), 'precount_record_id' => null, 'causal' => 'recuento_negado',
]))->status() === 201);

$u2 = $uuid();
$antes = $cuenta('reclamaciones_mesa');
$r1 = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['uuid_cliente' => $u2]));
$r2 = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['uuid_cliente' => $u2]));
comprobar('reclamacion idempotente: 201 y luego 200 duplicada, un solo registro', $r1->status() === 201 && $r2->status() === 200
    && ($r2->decoded()['data']['duplicada'] ?? false) === true && $cuenta('reclamaciones_mesa') === $antes + 1, $r2->content());
comprobar('el uuid de reclamacion de otro usuario: 409', $llamar('POST', '/api/testigos/reclamaciones', 'coord', $bodyRec(['uuid_cliente' => $u2]))->status() === 409);

// =====================================================================
echo "=== 6. Fotos: guardado, hash y guarda de acceso ===\n";

$rf = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['imagenes' => [$png, 'esto-no-es-una-imagen', $png]]));
$recFotoId = (int) ($rf->decoded()['data']['id'] ?? 0);
comprobar('reclamacion con fotos: 201 y avisa de la foto que no se acepto', $rf->status() === 201 && ($rf->decoded()['data']['imagenes_rechazadas'] ?? 0) === 1, $rf->content());
$evs = $db->select("SELECT * FROM novedad_evidencias WHERE entidad = 'reclamacion' AND entidad_id = ?", [$recFotoId]);
comprobar('guarda las dos fotos validas', count($evs) === 2);
$crudo = base64_decode(substr($png, strpos($png, ',') + 1), true);
comprobar('sha256 es el de la imagen decodificada', $evs !== [] && $evs[0]['sha256'] === hash('sha256', (string) $crudo) && $evs[0]['mime'] === 'image/png' && (int) $evs[0]['tamano'] === strlen((string) $crudo));
$rutaFoto = (new NovedadImagenService())->ruta((string) ($evs[0]['ruta'] ?? ''));
comprobar('el archivo esta en la carpeta novedades del almacen', $rutaFoto !== null && str_contains(str_replace('\\', '/', $rutaFoto), '/novedades/'));
foreach ($evs as $e) {
    $archivosCreados[] = (string) (new NovedadImagenService())->ruta((string) $e['ruta']);
}

$ev1 = (int) $evs[0]['id'];
$ruta = '/api/internal/novedades/evidencias/' . $ev1;
$ok = $llamar('GET', $ruta, 'testigo');
comprobar('la ve quien la subio: 200 con el contenido original', $ok->status() === 200 && $ok->content() === $crudo, (string) $ok->status());
comprobar('cabecera Content-Type image/png', ($ok->headers()['Content-Type'] ?? '') === 'image/png');
comprobar('otro testigo (con otra mesa): 403', $llamar('GET', $ruta, 'testigoB')->status() === 403);
comprobar('testigo sin asignacion: 403', $llamar('GET', $ruta, 'libre')->status() === 403);
comprobar('sin token: 401', $llamar('GET', $ruta, null)->status() === 401);
comprobar('coordinador (reclamaciones.view): 200', $llamar('GET', $ruta, 'coord')->status() === 200);
comprobar('juridico (reclamaciones.view): 200', $llamar('GET', $ruta, 'juridico')->status() === 200);
comprobar('analista (reclamaciones.view): 200', $llamar('GET', $ruta, 'analista')->status() === 200);
comprobar('evidencia inexistente: 404', $llamar('GET', '/api/internal/novedades/evidencias/999999', 'coord')->status() === 404);

$ri = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['imagenes' => [$png]]));
$incFotoId = (int) ($ri->decoded()['data']['id'] ?? 0);
$evInc = $fila("SELECT * FROM novedad_evidencias WHERE entidad = 'incidencia' AND entidad_id = ?", [$incFotoId]);
$archivosCreados[] = (string) (new NovedadImagenService())->ruta((string) ($evInc['ruta'] ?? ''));
comprobar('foto de incidencia: la ve un coordinador y NO un testigo ajeno', $evInc !== null
    && $llamar('GET', '/api/internal/novedades/evidencias/' . $evInc['id'], 'coord')->status() === 200
    && $llamar('GET', '/api/internal/novedades/evidencias/' . $evInc['id'], 'testigoB')->status() === 403);
comprobar('el juridico ve fotos de incidencias (incidencias.view)', $llamar('GET', '/api/internal/novedades/evidencias/' . $evInc['id'], 'juridico')->status() === 200);

$siete = array_fill(0, 7, $png);
$rm = $llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['imagenes' => $siete]));
comprobar('maximo 5 fotos por novedad', $cuenta('novedad_evidencias', "entidad = 'incidencia' AND entidad_id = ?", [(int) ($rm->decoded()['data']['id'] ?? 0)]) === 5);

$rutaReal = (string) (new NovedadImagenService())->ruta((string) $evs[1]['ruta']);
file_put_contents($rutaReal, 'alterado', FILE_APPEND);
comprobar('foto alterada en disco: 409 y no se entrega', $llamar('GET', '/api/internal/novedades/evidencias/' . $evs[1]['id'], 'coord')->status() === 409);
comprobar('la alteracion queda en la auditoria', $cuenta('auditoria', "accion = 'evidencia.alterada' AND entidad = 'novedad_evidencia'") >= 1);

// =====================================================================
echo "=== 7. Mis novedades ===\n";

$mias = $llamar('GET', '/api/testigos/novedades', 'testigo');
comprobar('el testigo ve sus incidencias y reclamaciones con estado', $mias->status() === 200
    && count($mias->decoded()['data']['incidencias'] ?? []) > 0 && count($mias->decoded()['data']['reclamaciones'] ?? []) > 0
    && isset($mias->decoded()['data']['incidencias'][0]['estado']), $mias->content());
$otras = $llamar('GET', '/api/testigos/novedades', 'libre');
comprobar('otro testigo no ve lo ajeno', ($otras->decoded()['data']['incidencias'] ?? null) === [] && ($otras->decoded()['data']['reclamaciones'] ?? null) === []);
$soloB = $llamar('GET', '/api/testigos/novedades', 'testigoB')->decoded()['data'];
comprobar('testigoB solo ve su reclamacion', count($soloB['reclamaciones']) === 1 && $soloB['incidencias'] === []);

// =====================================================================
echo "=== 8. Gestion de incidencias ===\n";

$lista = $llamar('GET', '/api/internal/incidencias', 'coord');
comprobar('coordinador lista incidencias: 200 y paginado', $lista->status() === 200 && ($lista->decoded()['meta']['total'] ?? 0) >= 5 && count($lista->decoded()['data']) > 0, $lista->content());
comprobar('la critica va primero', ($lista->decoded()['data'][0]['gravedad'] ?? '') === 'critica');
$crit = $llamar('GET', '/api/internal/incidencias', 'coord', [], ['gravedad' => 'critica', 'estado' => 'abierta']);
comprobar('filtro por gravedad y estado', $crit->status() === 200 && count(array_filter($crit->decoded()['data'], static fn (array $i): bool => $i['gravedad'] !== 'critica')) === 0);
$porMuni = $llamar('GET', '/api/internal/incidencias', 'coord', [], ['municipio_id' => $saravena->getKey()]);
comprobar('filtro por municipio', $porMuni->status() === 200 && count($porMuni->decoded()['data']) === 1 && $porMuni->decoded()['data'][0]['municipio'] === 'Saravena');
$porPag = $llamar('GET', '/api/internal/incidencias', 'coord', [], ['per_page' => 2, 'page' => 2]);
comprobar('paginacion', $porPag->status() === 200 && count($porPag->decoded()['data']) === 2 && ($porPag->decoded()['meta']['current_page'] ?? 0) === 2);
$det = $llamar('GET', '/api/internal/incidencias/' . $incFotoId, 'coord');
comprobar('detalle con fotos e historial', $det->status() === 200 && count($det->decoded()['data']['evidencias'] ?? []) === 1
    && str_contains((string) ($det->decoded()['data']['evidencias'][0]['url'] ?? ''), '/api/internal/novedades/evidencias/')
    && ($det->decoded()['data']['historial'][0]['accion'] ?? '') === 'incidencia.crear', $det->content());
comprobar('incidencia inexistente: 404', $llamar('GET', '/api/internal/incidencias/999999', 'coord')->status() === 404);

$ruta = '/api/internal/incidencias/' . $incId;
comprobar('testigo no gestiona: 403 (lista y detalle)', $llamar('GET', '/api/internal/incidencias', 'testigo')->status() === 403 && $llamar('GET', $ruta, 'testigo')->status() === 403);
comprobar('testigo no hace PATCH: 403', $llamar('PATCH', $ruta, 'testigo', ['estado' => 'resuelta', 'nota' => 'Intento de resolver sin permiso.'])->status() === 403);
comprobar('analista: lectura 200', $llamar('GET', '/api/internal/incidencias', 'analista')->status() === 200 && $llamar('GET', $ruta, 'analista')->status() === 200);
comprobar('analista: PATCH 403', $llamar('PATCH', $ruta, 'analista', ['estado' => 'en_revision'])->status() === 403);
comprobar('juridico: ve incidencias (200) pero no hace PATCH (403)', $llamar('GET', $ruta, 'juridico')->status() === 200
    && $llamar('PATCH', $ruta, 'juridico', ['estado' => 'en_revision'])->status() === 403);

$r = $llamar('PATCH', $ruta, 'coord', ['estado' => 'en_revision', 'gravedad' => 'alta', 'asignada_a' => $coord->getKey()]);
$f = $fila('SELECT * FROM incidencias_mesa WHERE id = ?', [$incId]);
comprobar('coordinador cambia estado, gravedad y asignacion: 200', $r->status() === 200 && $f['estado'] === 'en_revision' && $f['gravedad'] === 'alta'
    && (int) $f['asignada_a'] === (int) $coord->getKey() && $f['resuelta_por'] === null, $r->content());
comprobar('asignar a quien no puede atender (testigo): 422', $llamar('PATCH', $ruta, 'coord', ['asignada_a' => $testigo->getKey()])->status() === 422);
comprobar('estado invalido: 422', $llamar('PATCH', $ruta, 'coord', ['estado' => 'archivada'])->status() === 422);
comprobar('gravedad invalida: 422', $llamar('PATCH', $ruta, 'coord', ['gravedad' => 'extrema'])->status() === 422);
comprobar('resolver sin nota: 422', $llamar('PATCH', $ruta, 'coord', ['estado' => 'resuelta'])->status() === 422);
comprobar('resolver con nota corta: 422', $llamar('PATCH', $ruta, 'coord', ['estado' => 'resuelta', 'nota' => 'ok'])->status() === 422);
comprobar('descartar sin nota: 422', $llamar('PATCH', $ruta, 'coord', ['estado' => 'descartada'])->status() === 422);
comprobar('tras los rechazos nada cambio', $fila('SELECT estado FROM incidencias_mesa WHERE id = ?', [$incId])['estado'] === 'en_revision');
$r = $llamar('PATCH', $ruta, 'admin', ['estado' => 'resuelta', 'nota' => 'Se hablo con la policia y se retiro a la persona.']);
$f = $fila('SELECT * FROM incidencias_mesa WHERE id = ?', [$incId]);
comprobar('resolver con nota: 200, guarda nota, resuelta_por y resuelta_at', $r->status() === 200 && $f['estado'] === 'resuelta'
    && (int) $f['resuelta_por'] === (int) $admin->getKey() && $f['resuelta_at'] !== null && str_contains((string) $f['nota_resolucion'], 'policia'), $r->content());
$r = $llamar('PATCH', $ruta, 'coord', ['estado' => 'abierta']);
$f = $fila('SELECT * FROM incidencias_mesa WHERE id = ?', [$incId]);
comprobar('reabrirla limpia resuelta_por y resuelta_at', $r->status() === 200 && $f['estado'] === 'abierta' && $f['resuelta_por'] === null && $f['resuelta_at'] === null);
$r = $llamar('PATCH', $ruta, 'coord', ['asignada_a' => null]);
comprobar('se puede quitar la asignacion', $r->status() === 200 && $fila('SELECT asignada_a FROM incidencias_mesa WHERE id = ?', [$incId])['asignada_a'] === null);
comprobar('PATCH inexistente: 404', $llamar('PATCH', '/api/internal/incidencias/999999', 'coord', ['estado' => 'en_revision'])->status() === 404);

// =====================================================================
echo "=== 9. Gestion de reclamaciones ===\n";

$rutaR = '/api/internal/reclamaciones/' . $recId;
$lr = $llamar('GET', '/api/internal/reclamaciones', 'juridico');
comprobar('juridico lista reclamaciones: 200', $lr->status() === 200 && ($lr->decoded()['meta']['total'] ?? 0) >= 3, $lr->content());
$fr = $llamar('GET', '/api/internal/reclamaciones', 'juridico', [], ['respuesta_jurado' => 'rechazada', 'causal' => 'error_aritmetico']);
comprobar('filtros por respuesta del jurado y causal', $fr->status() === 200 && count($fr->decoded()['data']) >= 1
    && count(array_filter($fr->decoded()['data'], static fn (array $x): bool => $x['causal'] !== 'error_aritmetico')) === 0);
$dr = $llamar('GET', $rutaR, 'juridico');
comprobar('detalle con fotos e historial', $dr->status() === 200 && isset($dr->decoded()['data']['evidencias'], $dr->decoded()['data']['historial'])
    && ($dr->decoded()['data']['cargo'] ?? '') === 'Alcaldia de Arauca', $dr->content());
comprobar('testigo y analista: 403 al PATCH', $llamar('PATCH', $rutaR, 'testigo', ['estado' => 'escalada'])->status() === 403 && $llamar('PATCH', $rutaR, 'analista', ['estado' => 'escalada'])->status() === 403);
comprobar('analista lee reclamaciones: 200', $llamar('GET', '/api/internal/reclamaciones', 'analista')->status() === 200);
comprobar('testigo no lista reclamaciones: 403', $llamar('GET', '/api/internal/reclamaciones', 'testigo')->status() === 403);

$r = $llamar('PATCH', $rutaR, 'juridico', [
    'estado' => 'en_revision_juridica', 'abogado_id' => $juridico->getKey(), 'respuesta_jurado' => 'aceptada',
    'detalle_respuesta' => 'Reconocieron el error al final de la jornada.', 'recuento_realizado' => true,
    'nota_juridica' => 'Se prepara el escrito para la comision escrutadora.',
]);
$f = $fila('SELECT * FROM reclamaciones_mesa WHERE id = ?', [$recId]);
comprobar('juridico gestiona la reclamacion: 200', $r->status() === 200 && $f['estado'] === 'en_revision_juridica' && (int) $f['abogado_id'] === (int) $juridico->getKey()
    && $f['respuesta_jurado'] === 'aceptada' && (int) $f['recuento_realizado'] === 1 && str_contains((string) $f['nota_juridica'], 'escrito'), $r->content());
comprobar('abogado invalido (un testigo): 422', $llamar('PATCH', $rutaR, 'juridico', ['abogado_id' => $testigo->getKey()])->status() === 422);

$r = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', $bodyRec(['causal' => 'firmas_insuficientes']));
$recNuevaId = (int) $r->decoded()['data']['id'];
comprobar('cerrar sin nota juridica: 422', $llamar('PATCH', '/api/internal/reclamaciones/' . $recNuevaId, 'coord', ['estado' => 'cerrada'])->status() === 422);
$r = $llamar('PATCH', '/api/internal/reclamaciones/' . $recNuevaId, 'coord', ['estado' => 'cerrada', 'nota_juridica' => 'Sin merito: el acta se corrigio en la mesa.']);
$f = $fila('SELECT * FROM reclamaciones_mesa WHERE id = ?', [$recNuevaId]);
comprobar('cerrar con nota: 200, guarda cerrada_por y cerrada_at', $r->status() === 200 && $f['estado'] === 'cerrada' && (int) $f['cerrada_por'] === (int) $coord->getKey() && $f['cerrada_at'] !== null, $r->content());
comprobar('estado de reclamacion invalido: 422', $llamar('PATCH', $rutaR, 'coord', ['estado' => 'archivada'])->status() === 422);
comprobar('PATCH de reclamacion inexistente: 404', $llamar('PATCH', '/api/internal/reclamaciones/999999', 'coord', ['estado' => 'escalada'])->status() === 404);

// =====================================================================
echo "=== 10. Auditoria ===\n";

foreach (['incidencia.crear', 'incidencia.actualizar', 'reclamacion.crear', 'reclamacion.actualizar'] as $accion) {
    comprobar("queda auditada la accion {$accion}", $cuenta('auditoria', 'accion = ?', [$accion]) >= 1);
}
$aud = $fila("SELECT * FROM auditoria WHERE accion = 'incidencia.actualizar' AND entidad_id = ? ORDER BY id ASC LIMIT 1", [$incId]);
$datosAud = json_decode((string) ($aud['datos'] ?? ''), true) ?: [];
comprobar('la auditoria del cambio guarda el antes y el despues', isset($datosAud['cambios']['estado']) && count($datosAud['cambios']['estado']) === 2);
comprobar('y quien lo hizo', $aud !== null && (int) $aud['user_id'] === (int) $coord->getKey());
$audCrear = $fila("SELECT * FROM auditoria WHERE accion = 'incidencia.crear' AND entidad_id = ?", [$incId]);
comprobar('la creacion queda a nombre del testigo', $audCrear !== null && (int) $audCrear['user_id'] === (int) $testigo->getKey() && $audCrear['rol'] === 'testigo');

// =====================================================================
echo "=== 11. Exportaciones ===\n";

$x = $llamar('GET', '/api/internal/reclamaciones/exportar', 'juridico');
comprobar('Excel de reclamaciones: 200, no vacio y es un xlsx', $x->status() === 200 && strlen($x->content()) > 1000 && str_starts_with($x->content(), 'PK'), (string) $x->status());
comprobar('con el tipo MIME de xlsx', str_contains((string) ($x->headers()['Content-Type'] ?? ''), 'spreadsheetml'));
$p = $llamar('GET', $rutaR . '/pdf', 'juridico');
comprobar('PDF de la reclamacion: 200, no vacio y empieza por %PDF', $p->status() === 200 && strlen($p->content()) > 1000 && str_starts_with($p->content(), '%PDF'), (string) $p->status());
$pf = $llamar('GET', '/api/internal/reclamaciones/' . $recFotoId . '/pdf', 'coord');
comprobar('PDF de una reclamacion con fotos tambien sale', $pf->status() === 200 && str_starts_with($pf->content(), '%PDF'));
comprobar('PDF de reclamacion inexistente: 404', $llamar('GET', '/api/internal/reclamaciones/999999/pdf', 'coord')->status() === 404);
$xi = $llamar('GET', '/api/internal/incidencias/exportar', 'coord', [], ['gravedad' => 'critica']);
comprobar('Excel de incidencias (filtrado): 200 y xlsx', $xi->status() === 200 && str_starts_with($xi->content(), 'PK'));
comprobar('el testigo no exporta: 403', $llamar('GET', '/api/internal/reclamaciones/exportar', 'testigo')->status() === 403 && $llamar('GET', '/api/internal/incidencias/exportar', 'testigo')->status() === 403);
comprobar('el analista exporta (view): 200', $llamar('GET', '/api/internal/reclamaciones/exportar', 'analista')->status() === 200);
comprobar('exportar queda auditado', $cuenta('auditoria', "accion = 'reclamacion.exportar'") >= 2 && $cuenta('auditoria', "accion = 'incidencia.exportar'") >= 1);

// =====================================================================
echo "=== 12. Las incidencias no se mezclan con las alertas publicas ===\n";

$secreta = 'XYZ-INCIDENCIA-RESERVADA-' . bin2hex(random_bytes(3));
$validacionesAntes = $cuenta('precount_validations');
$llamar('POST', '/api/testigos/incidencias', 'testigo', $bodyInc(['descripcion' => $secreta . ' compra de votos en la fila']));
comprobar('crear una incidencia no genera alertas de preconteo', $cuenta('precount_validations') === $validacionesAntes);
$publicas = $llamar('GET', '/api/preconteo/alertas', null, [], ['election_position_id' => $alcaldia->getKey()]);
comprobar('GET /api/preconteo/alertas (publico) no expone incidencias', $publicas->status() === 200 && !str_contains($publicas->content(), 'XYZ-INCIDENCIA') && !str_contains(strtolower($publicas->content()), 'incidencia'), $publicas->content());
$resumenPublico = $llamar('GET', '/api/internal/preconteo/actas', 'testigo', [], ['election_position_id' => $alcaldia->getKey()]);
comprobar('ni el listado de actas del testigo', !str_contains($resumenPublico->content(), 'XYZ-INCIDENCIA'));

// =====================================================================
echo "=== 13. Interfaz web ===\n";

$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $campos = [], array $query = []): Response => $GLOBALS['app']->handle(
    Request::create($metodo, $ruta, $query, $campos, $metodo === 'GET' ? ['Accept' => 'text/html'] : $GLOBALS['form'])
);

$_SESSION = [];
comprobar('sin sesion redirige al login', $web('GET', '/dia-d/incidencias')->status() === 302);
$entrar($testigo);
comprobar('el testigo se redirige a /testigos en incidencias y reclamaciones', redirigeATestigos($web('GET', '/dia-d/incidencias')) && redirigeATestigos($web('GET', '/dia-d/reclamaciones')));

$entrar($coord);
$web('GET', '/dia-d', [], ['campana_id' => $campana->getKey()]);
$pagina = $web('GET', '/dia-d/incidencias');
comprobar('coordinador abre la tabla de incidencias', $pagina->status() === 200 && str_contains($pagina->content(), 'Compra de votos') && str_contains($pagina->content(), 'Colegio A'), (string) $pagina->status());
comprobar('el filtro de gravedad funciona en la web', str_contains($web('GET', '/dia-d/incidencias')->content(), 'href="/dia-d/incidencias/' . $incId . '"')
    && !str_contains($web('GET', '/dia-d/incidencias', [], ['gravedad' => 'baja'])->content(), 'href="/dia-d/incidencias/' . $incId . '"'));
$detalle = $web('GET', '/dia-d/incidencias/' . $incFotoId);
comprobar('detalle de la incidencia con la foto y el formulario', $detalle->status() === 200 && str_contains($detalle->content(), '/dia-d/novedades/evidencia/') && str_contains($detalle->content(), 'name="nota"'));
$foto = $web('GET', '/dia-d/novedades/evidencia/' . $evInc['id']);
comprobar('la foto se sirve por la ruta web con guarda: 200', $foto->status() === 200 && $foto->content() === $crudo);
$pagina = $web('GET', '/dia-d');
comprobar('el tablero del dia D muestra la tarjeta con contadores y enlaces', $pagina->status() === 200 && str_contains($pagina->content(), 'Incidencias y reclamaciones')
    && str_contains($pagina->content(), 'Críticas sin atender') && str_contains($pagina->content(), 'href="/dia-d/incidencias'));
comprobar('el menu lateral incluye Incidencias y Reclamaciones', str_contains($pagina->content(), 'href="/dia-d/incidencias"') && str_contains($pagina->content(), 'href="/dia-d/reclamaciones"'));

$sinToken = $web('POST', '/dia-d/incidencias/' . $incId, ['estado' => 'en_revision']);
comprobar('un formulario sin token CSRF no cambia nada', $fila('SELECT estado FROM incidencias_mesa WHERE id = ?', [$incId])['estado'] === 'abierta', (string) $sinToken->status());
$cambio = $web('POST', '/dia-d/incidencias/' . $incId, ['_token' => Session::token(), 'estado' => 'en_revision', 'gravedad' => 'critica', 'asignada_a' => (string) $coord->getKey(), 'nota' => '']);
comprobar('con token cambia el estado y redirige al detalle', $cambio->status() === 302 && $fila('SELECT estado FROM incidencias_mesa WHERE id = ?', [$incId])['estado'] === 'en_revision');
$malo = $web('POST', '/dia-d/incidencias/' . $incId, ['_token' => Session::token(), 'estado' => 'resuelta', 'nota' => 'x']);
comprobar('resolver sin nota valida vuelve con error y no cambia', $malo->status() === 302 && $fila('SELECT estado FROM incidencias_mesa WHERE id = ?', [$incId])['estado'] === 'en_revision');
$web('POST', '/dia-d/incidencias/' . $incId, ['_token' => Session::token(), 'estado' => 'resuelta', 'nota' => 'Resuelta desde la interfaz web con nota.']);
comprobar('resolver con nota desde la web: queda resuelta', $fila('SELECT estado FROM incidencias_mesa WHERE id = ?', [$incId])['estado'] === 'resuelta');

$reclamaciones = $web('GET', '/dia-d/reclamaciones');
comprobar('coordinador abre las reclamaciones', $reclamaciones->status() === 200 && str_contains($reclamaciones->content(), 'Las sumas no cuadran'));
$det = $web('GET', '/dia-d/reclamaciones/' . $recId);
comprobar('detalle de la reclamacion con el enlace al acta y al PDF', $det->status() === 200 && str_contains($det->content(), '/dia-d/acta/' . $actaId) && str_contains($det->content(), '/dia-d/reclamaciones/' . $recId . '/pdf'));
comprobar('PDF y Excel por la web', str_starts_with($web('GET', '/dia-d/reclamaciones/' . $recId . '/pdf')->content(), '%PDF')
    && str_starts_with($web('GET', '/dia-d/reclamaciones/exportar')->content(), 'PK') && str_starts_with($web('GET', '/dia-d/incidencias/exportar')->content(), 'PK'));
$web('POST', '/dia-d/reclamaciones/' . $recId, ['_token' => Session::token(), 'estado' => 'escalada', 'respuesta_jurado' => 'rechazada', 'abogado_id' => '', 'nota_juridica' => 'Escalada al apoderado general.']);
comprobar('gestion de la reclamacion desde la web', $fila('SELECT estado FROM reclamaciones_mesa WHERE id = ?', [$recId])['estado'] === 'escalada');

$entrar($juridico);
$reclJ = $web('GET', '/dia-d/reclamaciones/' . $recId);
comprobar('juridico: ve la reclamacion con el formulario de gestion', $reclJ->status() === 200 && str_contains($reclJ->content(), 'name="nota_juridica"'));
comprobar('juridico: ve incidencias pero sin el formulario de gestion', str_contains($web('GET', '/dia-d/incidencias/' . $incId)->content(), 'Descripción') && !str_contains($web('GET', '/dia-d/incidencias/' . $incId)->content(), 'name="nota"'));
comprobar('juridico: no cambia incidencias por la web (403)', $web('POST', '/dia-d/incidencias/' . $incId, ['_token' => Session::token(), 'estado' => 'abierta'])->status() === 403);
$tableroJ = $web('GET', '/dia-d');
comprobar('juridico: el tablero muestra reclamaciones pero entra', $tableroJ->status() === 200 && str_contains($tableroJ->content(), 'Reclamaciones abiertas'));

$entrar($analista);
comprobar('analista: lee pero no cambia (403 en el POST)', $web('GET', '/dia-d/reclamaciones')->status() === 200
    && $web('POST', '/dia-d/reclamaciones/' . $recId, ['_token' => Session::token(), 'estado' => 'abierta'])->status() === 403);

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
