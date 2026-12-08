<?php

declare(strict_types=1);

/**
 * Prueba del modulo de campanas y eventos: alcance del listado segun el
 * rol, generacion de slug, token de QR, confirmacion de asistencia y
 * check-in.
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
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Evento;
use App\Models\EventoAsistencia;
use App\Models\Municipio;
use App\Models\Role;
use App\Models\User;
use App\Models\Votante;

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

// ---------------------------------------------------------------------
// Datos: dos campanas con un usuario cada una y un super_admin
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes',
    'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'donaciones', 'donantes', 'gastos', 'topes_legales',
    'eventos_asistencia', 'eventos',
    'segmento_votante', 'segmentos', 'contactos', 'votantes',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'divipol_importaciones', 'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$mpio = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);

$cargo = CargoElectoral::create([
    'nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal',
]);

function crearCampana(CargoElectoral $cargo, string $nombre, string $slug, array $extra = []): Campana
{
    return Campana::create($extra + [
        'nombre' => $nombre,
        'slug' => $slug,
        'cargo_electoral_id' => $cargo->getKey(),
        'fecha_eleccion' => '2027-10-25',
        'tipo_eleccion' => 'primera_vuelta',
        'candidato_nombre' => 'Candidato ' . $nombre,
        'estado' => 'activa',
    ]);
}

$campanaA = crearCampana($cargo, 'Campana A', 'campana-a', [
    'tope_gastos' => 100000000,
    'departamento_id' => $depto->getKey(),
    'municipio_id' => $mpio->getKey(),
]);
$campanaB = crearCampana($cargo, 'Campana B', 'campana-b', [
    'tipo_eleccion' => 'consulta',
    'estado' => 'planificacion',
]);

$rolAdmin = Role::where('name', 'admin_campana')->first();
$rolSuper = Role::where('name', 'super_admin')->first();

function crearUsuario(Role $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo,
        'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre',
        'last_name' => 'Apellido',
        'document_type' => 'CC',
        'document_number' => $doc,
        'role_id' => $rol->getKey(),
        'is_active' => true,
    ]);
}

$usuarioA = crearUsuario($rolAdmin, 'a@plataforma.test', '1111111111');
$usuarioB = crearUsuario($rolAdmin, 'b@plataforma.test', '2222222222');
$superAdmin = crearUsuario($rolSuper, 'super@plataforma.test', '3333333333');

$usuarioA->campanas()->attach($campanaA->getKey(), ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$usuarioB->campanas()->attach($campanaB->getKey(), ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);

$tokenA = Auth::createToken($usuarioA, 'prueba');
$tokenB = Auth::createToken($usuarioB, 'prueba');
$tokenSuper = Auth::createToken($superAdmin, 'prueba');

$cabA = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $tokenA];
$cabB = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $tokenB];
$cabSuper = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $tokenSuper];

$idA = (int) $campanaA->getKey();
$idB = (int) $campanaB->getKey();

// Votantes: uno en cada campana, para probar el aislamiento.
function crearVotante(int $campanaId, string $doc, string $nombre): Votante
{
    return Votante::create([
        'campana_id' => $campanaId,
        'documento' => $doc,
        'tipo_documento' => 'CC',
        'primer_nombre' => $nombre,
        'primer_apellido' => 'Perez',
        'celular' => '3001112233',
        'estado' => 'activo',
    ]);
}

$votanteA1 = crearVotante($idA, '1001001001', 'Ana');
$votanteA2 = crearVotante($idA, '1001001002', 'Bruno');
$votanteB1 = crearVotante($idB, '2002002001', 'Carla');

echo "=== 1. Slug de campana ===\n";

comprobar(
    'el slug transcribe acentos y la n con tilde',
    Campana::slugUnico('Campana Bogota 2027') === 'campana-bogota-2027',
    Campana::slugUnico('Campana Bogota 2027')
);
comprobar(
    'el slug de un nombre con acentos reales',
    Campana::slugUnico('Campaña Bogotá 2027') === 'campana-bogota-2027',
    Campana::slugUnico('Campaña Bogotá 2027')
);
comprobar(
    'un slug ya tomado recibe sufijo numerico',
    Campana::slugUnico('Campana A') === 'campana-a-1',
    Campana::slugUnico('Campana A')
);

$borrable = crearCampana($cargo, 'Campana Borrada', 'campana-borrada');
$borrable->delete();

comprobar(
    'el slug de una campana borrada sigue ocupado (la columna es unica)',
    Campana::slugUnico('Campana Borrada') === 'campana-borrada-1',
    Campana::slugUnico('Campana Borrada')
);

echo "=== 2. Modelo Evento ===\n";

$eventoProximo = Evento::create([
    'campana_id' => $idA,
    'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Mitin de cierre',
    'tipo' => 'mitin',
    'fecha_inicio' => '2027-10-20 18:00:00',
    'municipio_id' => $mpio->getKey(),
    'latitud' => 4.7110,
    'longitud' => -74.0721,
    'meta_asistentes' => 500,
    'presupuesto_estimado' => 2000000,
    'costo_real' => 1500000,
    'estado' => 'planificado',
]);

$eventoPasado = Evento::create([
    'campana_id' => $idA,
    'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Reunion de barrio',
    'tipo' => 'reunion',
    'fecha_inicio' => '2026-01-15 09:00:00',
    'estado' => 'finalizado',
]);

$eventoAjeno = Evento::create([
    'campana_id' => $idB,
    'created_by_id' => $usuarioB->getKey(),
    'nombre' => 'Capacitacion de testigos',
    'tipo' => 'capacitacion',
    'fecha_inicio' => '2027-09-01 08:00:00',
    'estado' => 'confirmado',
]);

$tokenQr = (string) $eventoProximo->getAttribute('qr_code_token');

comprobar('el evento recibe token de QR al crearse', strlen($tokenQr) === 32, $tokenQr);
comprobar(
    'dos eventos no comparten token de QR',
    $tokenQr !== (string) $eventoPasado->getAttribute('qr_code_token')
);

$eventoProximo->update(['nombre' => 'Mitin de cierre (ajustado)']);

comprobar(
    'editar el evento no regenera su token de QR',
    (string) Evento::find((int) $eventoProximo->getKey())->getAttribute('qr_code_token') === $tokenQr
);

$recargado = Evento::find((int) $eventoProximo->getKey());
$location = $recargado->getAttribute('location');

comprobar(
    'la geometria se derivo de latitud/longitud',
    is_string($location) && str_starts_with($location, 'POINT(') && str_contains($location, '-74.0721'),
    var_export($location, true)
);
comprobar(
    'el evento sin coordenadas deja la geometria vacia',
    Evento::find((int) $eventoPasado->getKey())->getAttribute('location') === null
);

comprobar(
    'scope proximos deja fuera el pasado y el de otra campana no vencido entra',
    count(Evento::scopeProximos(Evento::query())->get()) === 2,
    (string) count(Evento::scopeProximos(Evento::query())->get())
);
comprobar('scope finalizados cuenta 1', Evento::scopeFinalizados(Evento::query())->count() === 1);
comprobar(
    'scope campana acota a la campana A',
    Evento::scopeCampana(Evento::query(), $idA)->count() === 2
);
comprobar('tasa de asistencia sin confirmados es 0', $recargado->tasaAsistencia() === 0.0);
comprobar('porcentaje de meta sin asistentes es 0', $recargado->porcentajeMeta() === 0.0);

echo "=== 3. API de campanas ===\n";

$sinAuth = $app->handle(Request::create('GET', '/api/campanas', [], [], ['Accept' => 'application/json']));
comprobar('campanas exige autenticacion', $sinAuth->status() === 401);

$comoSuper = $app->handle(Request::create('GET', '/api/campanas', [], [], $cabSuper));
comprobar('GET campanas responde 200', $comoSuper->status() === 200, $comoSuper->content());
comprobar(
    'el super_admin ve las dos campanas',
    ($comoSuper->decoded()['total'] ?? null) === 2,
    json_encode($comoSuper->decoded()['total'] ?? null)
);

$comoA = $app->handle(Request::create('GET', '/api/campanas', [], [], $cabA));
comprobar(
    'el admin de la campana A solo ve la suya',
    ($comoA->decoded()['total'] ?? null) === 1
        && ($comoA->decoded()['data'][0]['nombre'] ?? null) === 'Campana A',
    json_encode($comoA->decoded()['data'] ?? null)
);
comprobar(
    'el listado trae las relaciones de cargo y territorio',
    ($comoA->decoded()['data'][0]['cargo_electoral']['nombre'] ?? null) === 'Alcalde'
        && ($comoA->decoded()['data'][0]['municipio']['nombre'] ?? null) === 'Bogota D.C.'
);

$filtroEstado = $app->handle(Request::create('GET', '/api/campanas', ['estado' => 'planificacion'], [], $cabSuper));
comprobar('filtro por estado', ($filtroEstado->decoded()['total'] ?? null) === 1);

$filtroTipo = $app->handle(Request::create('GET', '/api/campanas', ['tipo_eleccion' => 'consulta'], [], $cabSuper));
comprobar('filtro por tipo_eleccion', ($filtroTipo->decoded()['total'] ?? null) === 1);

$ordenInvalido = $app->handle(Request::create('GET', '/api/campanas', ['sort_by' => 'no_existe'], [], $cabSuper));
comprobar('sort_by invalido no rompe', $ordenInvalido->status() === 200, (string) $ordenInvalido->status());

$ajena = $app->handle(Request::create('GET', '/api/campanas/' . $idB, [], [], $cabA));
comprobar('ver una campana ajena da 403', $ajena->status() === 403, (string) $ajena->status());

$inexistente = $app->handle(Request::create('GET', '/api/campanas/999999', [], [], $cabSuper));
comprobar('campana inexistente da 404', $inexistente->status() === 404);

$propia = $app->handle(Request::create('GET', '/api/campanas/' . $idA, [], [], $cabA));
comprobar('ver la campana propia da 200', $propia->status() === 200);
comprobar(
    'el detalle incluye el equipo asignado',
    count($propia->decoded()['data']['users'] ?? []) === 1,
    json_encode($propia->decoded()['data']['users'] ?? null)
);

$crearComoAdmin = $app->handle(Request::create('POST', '/api/campanas', [], [
    'nombre' => 'Campana Intrusa',
    'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Alguien',
], $cabA));
comprobar(
    'crear campana esta cerrado a quien no es super_admin',
    $crearComoAdmin->status() === 403,
    (string) $crearComoAdmin->status()
);

$crear = $app->handle(Request::create('POST', '/api/campanas', [], [
    'nombre' => 'Campana Nueva',
    'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata Nueva',
    'tope_gastos' => 50000000,
], $cabSuper));
$nueva = $crear->decoded()['data'] ?? [];

comprobar('crear campana responde 201', $crear->status() === 201, $crear->content());
comprobar('la campana nace en planificacion', ($nueva['estado'] ?? null) === 'planificacion');
comprobar('la campana nace con slug derivado del nombre', ($nueva['slug'] ?? null) === 'campana-nueva', (string) ($nueva['slug'] ?? ''));

$asignacion = $db->selectOne(
    'SELECT role_id, is_active FROM campana_user WHERE campana_id = ? AND user_id = ?',
    [$nueva['id'] ?? 0, $superAdmin->getKey()]
);
comprobar(
    'quien crea la campana queda asignado como admin_campana',
    $asignacion !== null && (int) $asignacion['role_id'] === (int) $rolAdmin->getKey(),
    json_encode($asignacion)
);

$crearInvalida = $app->handle(Request::create('POST', '/api/campanas', [], [
    'nombre' => 'Sin cargo',
    'cargo_electoral_id' => 999999,
    'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'inventado',
    'candidato_nombre' => 'X',
], $cabSuper));
comprobar('crear campana valida cargo y tipo de eleccion', $crearInvalida->status() === 422, (string) $crearInvalida->status());

// Segunda vuelta: solo Alcaldia Mayor de Bogota (codigo 11001) o Presidencia.
$sv = static fn (int $cargoId, ?int $mpioId, string $nombre): \App\Core\Response => $app->handle(Request::create('POST', '/api/campanas', [], [
    'nombre' => $nombre,
    'cargo_electoral_id' => $cargoId,
    'municipio_id' => $mpioId,
    'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'segunda_vuelta',
    'candidato_nombre' => 'Candidata SV',
], $cabSuper));
$deptoBogota = Departamento::create(['codigo' => '11', 'nombre' => 'Bogota D.C.', 'region' => 'Andina']);
$mpioBogota = Municipio::create([
    'codigo' => '11001', 'codigo_departamento' => '11', 'codigo_municipio' => '001',
    'nombre' => 'Bogota, D.C.', 'departamento_id' => $deptoBogota->getKey(), 'tipo' => 'distrito',
]);
$cargoConcejal = CargoElectoral::create(['nombre' => 'Concejal', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$cargoPresidente = CargoElectoral::create(['nombre' => 'Presidente', 'tipo_eleccion' => 'presidencial', 'nivel' => 'nacional']);
$mensajeSv = 'La segunda vuelta solo aplica a la Alcaldía Mayor de Bogotá.';

$r = $sv((int) $cargo->getKey(), (int) $mpio->getKey(), 'SV Alcaldia otro municipio');
comprobar('segunda vuelta en alcaldia de un municipio distinto de Bogota da 422', $r->status() === 422 && ($r->decoded()['errors']['tipo_eleccion'][0] ?? '') === $mensajeSv, $r->content());
$r = $sv((int) $cargo->getKey(), null, 'SV Alcaldia sin municipio');
comprobar('segunda vuelta sin municipio da 422', $r->status() === 422, (string) $r->status());
$r = $sv((int) $cargoConcejal->getKey(), (int) $mpioBogota->getKey(), 'SV Concejo Bogota');
comprobar('segunda vuelta en un cargo que no es alcaldia (concejo de Bogota) da 422', $r->status() === 422, (string) $r->status());
$r = $sv((int) $cargo->getKey(), (int) $mpioBogota->getKey(), 'SV Alcaldia Bogota');
comprobar('segunda vuelta con Alcalde y municipio 11001 responde 201', $r->status() === 201, $r->content());
$r = $sv((int) $cargoPresidente->getKey(), null, 'SV Presidencia');
comprobar('segunda vuelta en Presidencia (art. 190) responde 201', $r->status() === 201, $r->content());

$editar = $app->handle(Request::create('PUT', '/api/campanas/' . $idA, [], [
    'nombre' => 'Campana A renombrada',
    'estado' => 'finalizada',
    'logo_url' => '/assets/logo-a.png',
], $cabA));
comprobar('editar la campana propia responde 200', $editar->status() === 200, $editar->content());
comprobar('se guardo el nombre nuevo', ($editar->decoded()['data']['nombre'] ?? null) === 'Campana A renombrada');
comprobar(
    'se guardo el logo, que el original escribia sin validar',
    ($editar->decoded()['data']['logo_url'] ?? null) === '/assets/logo-a.png'
);

$editarMal = $app->handle(Request::create('PUT', '/api/campanas/' . $idA, [], [
    'estado' => 'estado_inventado',
], $cabA));
comprobar('un estado fuera del catalogo da 422', $editarMal->status() === 422);

// Se deja la campana A como estaba para el resto de la prueba.
Campana::find($idA)->update(['estado' => 'activa']);

$stats = $app->handle(Request::create('GET', '/api/campanas/' . $idA . '/estadisticas', [], [], $cabA));
$sc = $stats->decoded()['data'] ?? [];
comprobar('estadisticas de campana responde 200', $stats->status() === 200);
comprobar('estadisticas: alcance territorial', ($sc['alcance_territorial']['municipio'] ?? null) === 'Bogota D.C.');
comprobar('estadisticas: tamano del equipo', ($sc['equipo']['total_usuarios'] ?? null) === 1);
comprobar(
    'estadisticas: sin gastos el tope usado es 0',
    ($sc['financiero']['porcentaje_tope_usado'] ?? null) === 0,
    json_encode($sc['financiero'] ?? null)
);

$db->affectingStatement('UPDATE campanas SET total_gastos = ? WHERE id = ?', [25000000, $idA]);
$stats2 = $app->handle(Request::create('GET', '/api/campanas/' . $idA . '/estadisticas', [], [], $cabA));
comprobar(
    'estadisticas: el porcentaje del tope se calcula sobre los gastos',
    // JSON no distingue 25 de 25.0, asi que la comparacion es por valor.
    (float) ($stats2->decoded()['data']['financiero']['porcentaje_tope_usado'] ?? -1) === 25.0,
    json_encode($stats2->decoded()['data']['financiero'] ?? null)
);

$statsAjena = $app->handle(Request::create('GET', '/api/campanas/' . $idB . '/estadisticas', [], [], $cabA));
comprobar('estadisticas de una campana ajena dan 403', $statsAjena->status() === 403);

echo "=== 4. API de eventos ===\n";

$sinCampana = $app->handle(Request::create('GET', '/api/eventos', [], [], $cabA));
comprobar('el listado de eventos exige campana_id', $sinCampana->status() === 400, (string) $sinCampana->status());

$listadoAjeno = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idB], [], $cabA));
comprobar('listar eventos de una campana ajena da 403', $listadoAjeno->status() === 403);

$listado = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idA], [], $cabA));
$cuerpo = $listado->decoded();
comprobar('GET eventos responde 200', $listado->status() === 200, $listado->content());
comprobar('devuelve los 2 eventos de la campana A', ($cuerpo['pagination']['total'] ?? null) === 2, json_encode($cuerpo['pagination'] ?? null));
comprobar(
    'ordena por fecha_inicio ascendente',
    ($cuerpo['data'][0]['nombre'] ?? null) === 'Reunion de barrio',
    json_encode($cuerpo['data'][0]['nombre'] ?? null)
);
comprobar('el listado trae el municipio del evento', array_key_exists('municipio', $cuerpo['data'][1] ?? []));

$porTipo = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idA, 'tipo' => 'mitin'], [], $cabA));
comprobar('filtro por tipo', ($porTipo->decoded()['pagination']['total'] ?? null) === 1);

$porEstado = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idA, 'estado' => 'finalizado'], [], $cabA));
comprobar('filtro por estado', ($porEstado->decoded()['pagination']['total'] ?? null) === 1);

$proximos = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idA, 'proximos' => '1'], [], $cabA));
comprobar(
    'filtro proximos deja fuera el evento ya pasado',
    ($proximos->decoded()['pagination']['total'] ?? null) === 1,
    json_encode($proximos->decoded()['pagination'] ?? null)
);

$paginado = $app->handle(Request::create('GET', '/api/eventos', ['campana_id' => $idA, 'per_page' => 1], [], $cabA));
comprobar(
    'la paginacion respeta per_page',
    count($paginado->decoded()['data'] ?? []) === 1
        && ($paginado->decoded()['pagination']['last_page'] ?? null) === 2
);

$crearAjeno = $app->handle(Request::create('POST', '/api/eventos', [], [
    'campana_id' => $idB,
    'nombre' => 'Evento colado',
    'tipo' => 'mitin',
    'fecha_inicio' => '2027-05-01 10:00:00',
], $cabA));
comprobar(
    'crear un evento en una campana ajena da 403',
    $crearAjeno->status() === 403,
    (string) $crearAjeno->status()
);

$crearEvento = $app->handle(Request::create('POST', '/api/eventos', [], [
    'campana_id' => $idA,
    'nombre' => 'Puerta a puerta Comuna 1',
    'tipo' => 'puerta_puerta',
    'fecha_inicio' => '2027-06-10 08:00:00',
    'fecha_fin' => '',
    'ubicacion_nombre' => 'Parque principal',
    'direccion' => 'Calle 1 # 2-3',
    'municipio_id' => $mpio->getKey(),
    'capacidad_maxima' => 50,
    'meta_asistentes' => 40,
    // Campos que el endpoint no debe aceptar.
    'total_asistentes' => 999,
    'coordinador_id' => $superAdmin->getKey(),
    'qr_code_token' => 'token-elegido-por-el-cliente',
], $cabA));
$nuevoEvento = $crearEvento->decoded()['data'] ?? [];

comprobar('crear evento responde 201', $crearEvento->status() === 201, $crearEvento->content());
comprobar('el evento nace en planificado', ($nuevoEvento['estado'] ?? null) === 'planificado');
comprobar(
    'fecha_fin vacia se guarda como nula',
    array_key_exists('fecha_fin', $nuevoEvento) && $nuevoEvento['fecha_fin'] === null,
    json_encode($nuevoEvento['fecha_fin'] ?? 'ausente')
);

// Los contadores los pone la base de datos, asi que se comprueban sobre
// la fila guardada y no sobre la respuesta de creacion.
$eventoGuardado = Evento::find((int) ($nuevoEvento['id'] ?? 0));

comprobar(
    'el cliente no puede fijar los contadores de asistencia',
    $eventoGuardado !== null && (int) $eventoGuardado->getAttribute('total_asistentes') === 0,
    json_encode($eventoGuardado?->getAttribute('total_asistentes'))
);
comprobar(
    'el cliente no puede fijar el coordinador',
    ($nuevoEvento['coordinador_id'] ?? null) === null
);
comprobar(
    'el cliente no puede elegir el token del QR',
    ($nuevoEvento['qr_code_token'] ?? null) !== 'token-elegido-por-el-cliente'
        && strlen((string) ($nuevoEvento['qr_code_token'] ?? '')) === 32
);
comprobar(
    'el evento registra quien lo creo',
    ($nuevoEvento['created_by_id'] ?? null) === (int) $usuarioA->getKey()
);

$crearMal = $app->handle(Request::create('POST', '/api/eventos', [], [
    'campana_id' => $idA,
    'nombre' => 'Tipo invalido',
    'tipo' => 'fiesta',
    'fecha_inicio' => '2027-06-10 08:00:00',
], $cabA));
comprobar('un tipo de evento fuera del catalogo da 422', $crearMal->status() === 422);

$idEvento = (int) $eventoProximo->getKey();

$verAjeno = $app->handle(Request::create('GET', '/api/eventos/' . $eventoAjeno->getKey(), [], [], $cabA));
comprobar('ver un evento de otra campana da 403', $verAjeno->status() === 403);

$verNoExiste = $app->handle(Request::create('GET', '/api/eventos/999999', [], [], $cabA));
comprobar('evento inexistente da 404', $verNoExiste->status() === 404);

$editarEvento = $app->handle(Request::create('PUT', '/api/eventos/' . $idEvento, [], [
    'estado' => 'cancelado',
    'campana_id' => $idB,
    'qr_code_token' => 'otro-token',
    'total_asistentes' => 500,
], $cabA));
comprobar('editar el evento responde 200', $editarEvento->status() === 200, $editarEvento->content());
comprobar('se guardo el estado cancelado', ($editarEvento->decoded()['data']['estado'] ?? null) === 'cancelado');
comprobar(
    'editar no mueve el evento a otra campana',
    ($editarEvento->decoded()['data']['campana_id'] ?? null) === $idA
);
comprobar(
    'editar no cambia el token del QR ni los contadores',
    ($editarEvento->decoded()['data']['qr_code_token'] ?? null) === $tokenQr
        && ($editarEvento->decoded()['data']['total_asistentes'] ?? null) === 0
);

// Se devuelve a un estado util para las asistencias.
Evento::find($idEvento)->update(['estado' => 'confirmado']);

echo "=== 5. Confirmacion de asistencia y check-in ===\n";

$confirmarAjeno = $app->handle(Request::create('POST', '/api/eventos/' . $idEvento . '/confirmar-asistencia', [], [
    'votante_id' => $votanteB1->getKey(),
], $cabA));
comprobar(
    'no se puede confirmar a un votante de otra campana',
    $confirmarAjeno->status() === 422,
    (string) $confirmarAjeno->status() . ' ' . $confirmarAjeno->content()
);

$confirmar = $app->handle(Request::create('POST', '/api/eventos/' . $idEvento . '/confirmar-asistencia', [], [
    'votante_id' => $votanteA1->getKey(),
    'medio_confirmacion' => 'llamada',
], $cabA));
comprobar('confirmar asistencia responde 201', $confirmar->status() === 201, $confirmar->content());
comprobar('la asistencia queda confirmada', ($confirmar->decoded()['data']['confirmado'] ?? null) === true);
comprobar('se guarda el medio de confirmacion', ($confirmar->decoded()['data']['medio_confirmacion'] ?? null) === 'llamada');
comprobar(
    'la respuesta incluye al votante',
    ($confirmar->decoded()['data']['votante']['primer_nombre'] ?? null) === 'Ana'
);
comprobar(
    'el contador de confirmados subio a 1',
    (int) Evento::find($idEvento)->getAttribute('total_confirmados') === 1,
    (string) Evento::find($idEvento)->getAttribute('total_confirmados')
);

$confirmarOtraVez = $app->handle(Request::create('POST', '/api/eventos/' . $idEvento . '/confirmar-asistencia', [], [
    'votante_id' => $votanteA1->getKey(),
], $cabA));
comprobar('confirmar dos veces al mismo votante da 409', $confirmarOtraVez->status() === 409, (string) $confirmarOtraVez->status());

$checkinMal = $app->handle(Request::create('POST', '/api/eventos/checkin/token-que-no-existe', [], [
    'votante_id' => $votanteA1->getKey(),
], $cabA));
comprobar('un token de QR invalido da 404', $checkinMal->status() === 404, (string) $checkinMal->status());

$checkin = $app->handle(Request::create('POST', '/api/eventos/checkin/' . $tokenQr, [], [
    'votante_id' => $votanteA1->getKey(),
    'latitud' => 4.7110,
    'longitud' => -74.0721,
], $cabA));
comprobar('el check-in por QR responde 200', $checkin->status() === 200, $checkin->content());
comprobar('la respuesta nombra al evento y al votante', ($checkin->decoded()['data']['votante'] ?? null) === 'Ana Perez', json_encode($checkin->decoded()['data'] ?? null));

$asistenciaA1 = EventoAsistencia::where('evento_id', '=', $idEvento)
    ->where('votante_id', '=', $votanteA1->getKey())
    ->first();

comprobar('la asistencia queda marcada como asistio', (bool) $asistenciaA1->getAttribute('asistio') === true);
comprobar('se guarda el metodo de check-in', $asistenciaA1->getAttribute('metodo_checkin') === 'qr');
comprobar(
    'se guarda quien registro el check-in',
    (int) $asistenciaA1->getAttribute('registrado_por_id') === (int) $usuarioA->getKey()
);
comprobar(
    'se guardan las coordenadas del check-in',
    (float) $asistenciaA1->getAttribute('checkin_latitud') === 4.711
);
comprobar(
    'el contador de asistentes subio a 1',
    (int) Evento::find($idEvento)->getAttribute('total_asistentes') === 1
);

// Check-in de un votante que nunca confirmo: crea la asistencia al vuelo.
$checkinSinConfirmar = $app->handle(Request::create('POST', '/api/eventos/checkin/' . $tokenQr, [], [
    'votante_id' => $votanteA2->getKey(),
], $cabA));
comprobar('el check-in sin confirmacion previa responde 200', $checkinSinConfirmar->status() === 200);

$eventoTrasCheckins = Evento::find($idEvento);
comprobar(
    'el check-in sin confirmar suma a asistentes',
    (int) $eventoTrasCheckins->getAttribute('total_asistentes') === 2,
    (string) $eventoTrasCheckins->getAttribute('total_asistentes')
);
comprobar(
    'comportamiento conservado: no suma a confirmados, asi que la tasa pasa de 100%',
    (int) $eventoTrasCheckins->getAttribute('total_confirmados') === 1
        && $eventoTrasCheckins->tasaAsistencia() === 200.0,
    (string) $eventoTrasCheckins->tasaAsistencia()
);

echo "=== 6. Detalle y listado de asistencias ===\n";

$detalle = $app->handle(Request::create('GET', '/api/eventos/' . $idEvento, [], [], $cabA));
$d = $detalle->decoded()['data'] ?? [];
comprobar('GET evento por id responde 200', $detalle->status() === 200, $detalle->content());
comprobar('el detalle incluye sus 2 asistencias', count($d['asistencias'] ?? []) === 2, json_encode(count($d['asistencias'] ?? [])));
comprobar('el detalle incluye el municipio y su departamento', ($d['municipio']['departamento']['nombre'] ?? null) === 'Cundinamarca');
comprobar('el detalle incluye el bloque de estadisticas', ($d['estadisticas']['total_asistentes'] ?? null) === 2, json_encode($d['estadisticas'] ?? null));
comprobar('el detalle calcula el porcentaje de la meta', ($d['estadisticas']['porcentaje_meta'] ?? null) === 0.4);

$asistencias = $app->handle(Request::create('GET', '/api/eventos/' . $idEvento . '/asistencias', [], [], $cabA));
$lista = $asistencias->decoded()['data'] ?? [];
comprobar('GET asistencias responde 200', $asistencias->status() === 200, $asistencias->content());
comprobar('devuelve las 2 asistencias', count($lista) === 2);
comprobar(
    'de cada votante solo se publican los campos de la tabla',
    isset($lista[0]['votante'])
        && array_keys($lista[0]['votante']) === ['id', 'documento', 'primer_nombre', 'primer_apellido', 'celular'],
    json_encode(array_keys($lista[0]['votante'] ?? []))
);

$asistenciasAjenas = $app->handle(Request::create('GET', '/api/eventos/' . $eventoAjeno->getKey() . '/asistencias', [], [], $cabA));
comprobar('las asistencias de un evento ajeno dan 403', $asistenciasAjenas->status() === 403);

$statsEvento = $app->handle(Request::create('GET', '/api/eventos/' . $idEvento . '/estadisticas', [], [], $cabA));
$se = $statsEvento->decoded()['data'] ?? [];
comprobar('estadisticas del evento responde 200', $statsEvento->status() === 200);
comprobar('estadisticas del evento: asistentes', ($se['asistencia']['asistentes'] ?? null) === 2);
comprobar('estadisticas del evento: meta', ($se['meta']['objetivo'] ?? null) === 500);
comprobar(
    'estadisticas del evento: diferencia de costos',
    (float) ($se['costos']['diferencia'] ?? -1) === 500000.0,
    json_encode($se['costos'] ?? null)
);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
