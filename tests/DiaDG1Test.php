<?php

declare(strict_types=1);

/**
 * Prueba de la Fase G1 del dia D: voto en blanco, idempotencia por
 * uuid_cliente, cargo y territorio, evidencia alterada, resolucion de
 * alertas, auditoria de solo insercion y estado REEMPLAZADA.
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
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountEvidence;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\ActaAlmacen;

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

$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$araucaM = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$saravena = Municipio::create([
    'codigo' => '81736', 'codigo_departamento' => '81', 'codigo_municipio' => '736',
    'nombre' => 'Saravena', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$puestoA = PuestoVotacion::create(['codigo' => 'PV-A', 'municipio_id' => $araucaM->getKey(), 'nombre' => 'Colegio A', 'direccion' => 'C1', 'numero_mesas' => 1]);
$puestoS = PuestoVotacion::create(['codigo' => 'PV-S', 'municipio_id' => $saravena->getKey(), 'nombre' => 'Colegio S', 'direccion' => 'C2', 'numero_mesas' => 1]);
$mesaA = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoA->getKey(), 'votantes_habilitados' => 300]);
$mesaS = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoS->getKey(), 'votantes_habilitados' => 300]);

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales', 'activa' => true]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $araucaM->getKey(),
]);
$gober = ElectionPosition::create(['election_id' => $eleccion->getKey(), 'tipo' => 'gobernacion', 'nombre' => 'Gobernacion', 'nivel' => 'departamental']);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno', 'numero_tarjeton' => '02', 'activo' => true]);
$candG = Candidato::create(['election_position_id' => $gober->getKey(), 'nombre' => 'Gina', 'numero_tarjeton' => '01', 'activo' => true]);

function usuarioDe(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N', 'last_name' => 'A',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$testigo = usuarioDe('testigo', 'g1-testigo@plataforma.test', '3111111111');
$otroTestigo = usuarioDe('testigo', 'g1-otro@plataforma.test', '3222222222');
$coord = usuarioDe('coordinador', 'g1-coord@plataforma.test', '3333333333');
$admin = usuarioDe('admin_campana', 'g1-admin@plataforma.test', '3444444444');

$cargoC = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana G1', 'slug' => 'campana-g1', 'cargo_electoral_id' => $cargoC->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa',
]);

$rolTestigo = Role::where('name', 'testigo')->first();
foreach ([$testigo, $otroTestigo] as $uVinculo) {
    $uVinculo->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
}

foreach ([[$testigo, $mesaA, 'principal'], [$testigo, $mesaS, 'principal'], [$otroTestigo, $mesaA, 'suplente']] as [$u, $m, $tipoAsig]) {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $u->getKey(),
        'puesto_votacion_id' => $m->getAttribute('puesto_votacion_id'), 'mesa_id' => $m->getKey(),
        'tipo' => $tipoAsig, 'is_active' => true,
    ]);
}

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cab = static fn (User $u): array => $json + ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$cabTestigo = $cab($testigo);
$cabOtro = $cab($otroTestigo);
$cabCoord = $cab($coord);
$cabAdmin = $cab($admin);

function acta(Mesa $mesa, ElectionPosition $cargo, array $votos, array $extra = []): array
{
    return $extra + [
        'polling_table_id' => $mesa->getKey(), 'election_position_id' => $cargo->getKey(),
        'total_sufragantes' => 410, 'votos_nulos' => 30, 'votos_no_marcados' => 20,
        'resultados' => $votos,
    ];
}

$votosA = [['candidate_id' => $candA->getKey(), 'votos' => 200], ['candidate_id' => $candB->getKey(), 'votos' => 150]];
$post = static fn (array $cuerpo, array $cabeceras) => $GLOBALS['app']->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $cuerpo, $cabeceras));
$tiposDe = static fn (array $d): array => array_column($d['data']['alertas'] ?? [], 'tipo');

echo "=== 1. Voto en blanco ===\n";

$r = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => 10]), $cabTestigo);
comprobar('acta con blanco que cuadra (200+150+10+30+20=410): 201 y sin SUMA_INVALIDA', $r->status() === 201 && !in_array('SUMA_INVALIDA', $tiposDe($r->decoded()), true), $r->content());
$rec = PrecountRecord::find((int) $r->decoded()['data']['record_id']);
comprobar('guarda votos_blanco = 10 y blanco_reportado', (int) $rec->getAttribute('votos_blanco') === 10 && $rec->getAttribute('blanco_reportado') === true);

$r = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => 10, 'total_sufragantes' => 400]), $cabTestigo);
comprobar('si el blanco no se suma bien, SUMA_INVALIDA (votos_blanco entra en la suma)', in_array('SUMA_INVALIDA', $tiposDe($r->decoded()), true));

$r = $post(acta($mesaA, $alcaldia, $votosA, ['total_sufragantes' => 400]), $cabTestigo);
$rec = PrecountRecord::find((int) $r->decoded()['data']['record_id']);
comprobar('sin votos_blanco el acta cuadra como antes y blanco_reportado es falso', $r->status() === 201 && $rec->getAttribute('blanco_reportado') === false && $tiposDe($r->decoded()) === []);

$r = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => -1]), $cabTestigo);
comprobar('votos_blanco negativo: 422', $r->status() === 422);

echo "=== 2. Idempotencia con uuid_cliente ===\n";

$uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';
$antes = count(PrecountRecord::where('precount_records.polling_table_id', '=', $mesaA->getKey())->get());
$r1 = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => 10, 'uuid_cliente' => $uuid]), $cabTestigo);
$r2 = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => 10, 'uuid_cliente' => $uuid]), $cabTestigo);
$despues = count(PrecountRecord::where('precount_records.polling_table_id', '=', $mesaA->getKey())->get());
comprobar('el primer envio crea el acta: 201', $r1->status() === 201, $r1->content());
comprobar('el reintento con el mismo uuid: 200 y duplicada', $r2->status() === 200 && ($r2->decoded()['data']['duplicada'] ?? false) === true, $r2->content());
comprobar('no se crea una version nueva en el reintento', $despues === $antes + 1);
comprobar('el reintento devuelve el mismo acta', ($r2->decoded()['data']['record_id'] ?? 0) === ($r1->decoded()['data']['record_id'] ?? -1));

$r3 = $post(acta($mesaA, $alcaldia, $votosA, ['uuid_cliente' => $uuid]), $cabOtro);
comprobar('el uuid de otro usuario: 409', $r3->status() === 409, (string) $r3->status());
$r4 = $post(acta($mesaA, $alcaldia, $votosA, ['uuid_cliente' => 'no-es-un-uuid']), $cabTestigo);
comprobar('un uuid mal formado: 422', $r4->status() === 422, (string) $r4->status());

echo "=== 3. Cargo y territorio ===\n";

$r = $post(acta($mesaS, $alcaldia, $votosA), $cabTestigo);
comprobar('la Alcaldia de Arauca no aplica a una mesa de Saravena: 422', $r->status() === 422, (string) $r->status());
$r = $post(acta($mesaS, $gober, [['candidate_id' => $candG->getKey(), 'votos' => 360]], ['total_sufragantes' => 410]), $cabTestigo);
comprobar('la Gobernacion (sin territorio) si aplica: 201', $r->status() === 201, $r->content());

$cat = $app->handle(Request::create('GET', '/api/preconteo/elecciones/' . $eleccion->getKey() . '/cargos', ['mesa_id' => $mesaS->getKey()], [], ['Accept' => 'application/json']));
comprobar('el catalogo filtrado por mesa solo trae los cargos que aplican', array_column($cat->decoded()['data'] ?? [], 'nombre') === ['Gobernacion'], $cat->content());

echo "=== 4. Evidencia alterada ===\n";

$png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
$r = $post(acta($mesaA, $alcaldia, $votosA, ['votos_blanco' => 10, 'imagenes_acta' => [$png]]), $cabTestigo);
$recId = (int) $r->decoded()['data']['record_id'];
$evidencia = PrecountEvidence::where('precount_evidence.precount_record_id', '=', $recId)->first();
$rutaImg = '/api/internal/preconteo/evidencia/' . $evidencia->getKey() . '/imagen';
$ok = $app->handle(Request::create('GET', $rutaImg, [], [], $cabTestigo));
comprobar('foto intacta: 200', $ok->status() === 200, (string) $ok->status());

$archivo = ActaAlmacen::rutaDe($evidencia);
file_put_contents((string) $archivo, "\x89PNG-alterado", FILE_APPEND);
$mal = $app->handle(Request::create('GET', $rutaImg, [], [], $cabTestigo));
comprobar('foto alterada: 409 y no se entrega', $mal->status() === 409, (string) $mal->status());
$alerta = PrecountValidation::where('precount_validations.precount_record_id', '=', $recId)
    ->where('precount_validations.tipo', '=', 'EVIDENCIA_ALTERADA')->first();
comprobar('queda la alerta CRITICAL EVIDENCIA_ALTERADA', $alerta !== null && $alerta->getAttribute('severidad') === 'CRITICAL');
$app->handle(Request::create('GET', $rutaImg, [], [], $cabTestigo));
comprobar('la alerta no se duplica', count(PrecountValidation::where('precount_validations.precount_record_id', '=', $recId)
    ->where('precount_validations.tipo', '=', 'EVIDENCIA_ALTERADA')->get()) === 1);

$listaTestigo = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', ['election_position_id' => $alcaldia->getKey()], [], $cabTestigo));
comprobar('listarActas al testigo: 200', $listaTestigo->status() === 200, $listaTestigo->content());
comprobar('el testigo no ve EVIDENCIA_ALTERADA en listarActas', !str_contains($listaTestigo->content(), 'EVIDENCIA_ALTERADA'));
$listaCoord = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', ['election_position_id' => $alcaldia->getKey()], [], $cabCoord));
comprobar('el coordinador si ve EVIDENCIA_ALTERADA en listarActas', str_contains($listaCoord->content(), 'EVIDENCIA_ALTERADA'));
$publicas = $app->handle(Request::create('GET', '/api/preconteo/alertas', ['election_position_id' => $alcaldia->getKey()], [], $cabTestigo));
comprobar('getAlertas no expone EVIDENCIA_ALTERADA', !str_contains($publicas->content(), 'EVIDENCIA_ALTERADA'), $publicas->content());

echo "=== 5. Resolucion de alertas ===\n";

$ruta = '/api/internal/preconteo/alertas/' . $alerta->getKey() . '/resolver';
$comoTestigo = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'ya'], $cabTestigo));
comprobar('un testigo no resuelve alertas: 403', $comoTestigo->status() === 403);
$sinNota = $app->handle(Request::create('POST', $ruta, [], [], $cabCoord));
comprobar('sin nota: 422', $sinNota->status() === 422);
$res = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Se confirmo con el testigo por llamada.'], $cabCoord));
$alerta = PrecountValidation::find((int) $alerta->getKey());
comprobar('coordinador con nota: 200 y queda resuelta', $res->status() === 200 && $alerta->getAttribute('resuelta') === true, $res->content());
comprobar('guarda la nota, quien y cuando', $alerta->getAttribute('nota_resolucion') === 'Se confirmo con el testigo por llamada.'
    && (int) $alerta->getAttribute('resuelta_por') === (int) $coord->getKey() && $alerta->getAttribute('resuelta_at') !== null);
$otra = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'otra vez, ya resuelta'], $cabCoord));
comprobar('resolverla dos veces: 409', $otra->status() === 409);
$noExiste = $app->handle(Request::create('POST', '/api/internal/preconteo/alertas/999999/resolver', [], ['nota' => 'abc abc abc abc'], $cabCoord));
comprobar('alerta inexistente: 404', $noExiste->status() === 404);

echo "=== 6. Estado REEMPLAZADA ===\n";

$a1 = $post(acta($mesaA, $gober, [['candidate_id' => $candG->getKey(), 'votos' => 360]]), $cabTestigo);
comprobar('la Gobernacion en la mesa de Arauca: 201', $a1->status() === 201, $a1->content());
$id1 = (int) $a1->decoded()['data']['record_id'];
$v1 = $app->handle(Request::create('POST', "/api/internal/preconteo/acta/{$id1}/validar", [], ['accion' => 'VALIDAR'], $cabCoord));
$a2 = $post(acta($mesaA, $gober, [['candidate_id' => $candG->getKey(), 'votos' => 360]]), $cabTestigo);
$id2 = (int) $a2->decoded()['data']['record_id'];
$v2 = $app->handle(Request::create('POST', "/api/internal/preconteo/acta/{$id2}/validar", [], ['accion' => 'VALIDAR'], $cabCoord));
comprobar('validar v1 y luego v2: 200 y 200', $v1->status() === 200 && $v2->status() === 200, $v1->content() . $v2->content());
comprobar('la version anterior queda REEMPLAZADA', PrecountRecord::find($id1)->getAttribute('estado') === 'REEMPLAZADA');
$v3 = $app->handle(Request::create('POST', "/api/internal/preconteo/acta/{$id1}/validar", [], ['accion' => 'VALIDAR'], $cabCoord));
comprobar('una version reemplazada no admite cambios: 409', $v3->status() === 409, (string) $v3->status());

echo "=== 7. Auditoria ===\n";

$sinPermiso = $app->handle(Request::create('GET', '/api/internal/auditoria', [], [], $cabCoord));
comprobar('el coordinador no tiene auditoria.view: 403', $sinPermiso->status() === 403, (string) $sinPermiso->status());
$lista = $app->handle(Request::create('GET', '/api/internal/auditoria', ['accion' => 'acta.validar'], [], $cabAdmin));
comprobar('admin_campana consulta la auditoria: 200', $lista->status() === 200, $lista->content());
comprobar('la validacion de actas quedo auditada con quien actuo', ($lista->decoded()['data']['total'] ?? 0) >= 2
    && (int) ($lista->decoded()['data']['data'][0]['user_id'] ?? 0) === (int) $coord->getKey(), $lista->content());
$crear = $app->handle(Request::create('GET', '/api/internal/auditoria', ['accion' => 'acta.crear'], [], $cabAdmin));
comprobar('crear actas queda auditado', ($crear->decoded()['data']['total'] ?? 0) >= 1);
$resolver = $app->handle(Request::create('GET', '/api/internal/auditoria', ['accion' => 'alerta.resolver'], [], $cabAdmin));
comprobar('resolver una alerta queda auditado', ($resolver->decoded()['data']['total'] ?? 0) === 1);
$alterada = $app->handle(Request::create('GET', '/api/internal/auditoria', ['accion' => 'evidencia.alterada'], [], $cabAdmin));
comprobar('la evidencia alterada queda auditada', ($alterada->decoded()['data']['total'] ?? 0) >= 1);

$bloqueado = false;
try {
    $db->affectingStatement("UPDATE `auditoria` SET `accion` = 'x'");
} catch (Throwable) {
    $bloqueado = true;
}
comprobar('UPDATE sobre la auditoria es rechazado por el trigger', $bloqueado);
$bloqueado = false;
try {
    $db->affectingStatement('DELETE FROM `auditoria`');
} catch (Throwable) {
    $bloqueado = true;
}
comprobar('DELETE sobre la auditoria es rechazado por el trigger', $bloqueado);

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
