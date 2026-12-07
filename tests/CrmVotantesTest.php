<?php

declare(strict_types=1);

/**
 * Prueba del CRM de votantes y segmentos, con enfasis en el aislamiento
 * entre campanas y en las protecciones de asignacion masiva.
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
use App\Models\Municipio;
use App\Models\Role;
use App\Models\Segmento;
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
// Datos: dos campanas con un usuario cada una
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes',
    'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'eventos_asistencia', 'eventos', 'donaciones', 'donantes', 'gastos', 'topes_legales',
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

function crearCampana(CargoElectoral $cargo, string $nombre, string $slug): Campana
{
    return Campana::create([
        'nombre' => $nombre,
        'slug' => $slug,
        'cargo_electoral_id' => $cargo->getKey(),
        'fecha_eleccion' => '2027-10-25',
        'tipo_eleccion' => 'primera_vuelta',
        'candidato_nombre' => 'Candidato ' . $nombre,
        'estado' => 'activa',
    ]);
}

$campanaA = crearCampana($cargo, 'Campana A', 'campana-a');
$campanaB = crearCampana($cargo, 'Campana B', 'campana-b');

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

echo "=== 1. Crear votantes ===\n";

$crear = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $idA,
    'documento' => '1001001001',
    'tipo_documento' => 'CC',
    'primer_nombre' => 'Maria',
    'primer_apellido' => 'Gomez',
    'celular' => '3001112233',
    'municipio_id' => $mpio->getKey(),
    'intencion_voto' => 'a_favor',
    'consentimiento_sensibles' => true,
], $cabA));

comprobar('POST votante responde 201', $crear->status() === 201, 'estado: ' . $crear->status() . ' ' . $crear->content());
$votanteId = (int) ($crear->decoded()['data']['id'] ?? 0);
comprobar('devuelve el id del votante', $votanteId > 0);
comprobar(
    'accesor nombre_completo',
    ($crear->decoded()['data']['nombre_completo'] ?? null) === 'Maria Gomez',
    json_encode($crear->decoded()['data']['nombre_completo'] ?? null)
);
comprobar('arranca con estado activo', ($crear->decoded()['data']['estado'] ?? null) === 'activo');
comprobar('arranca con 0 contactos', (int) ($crear->decoded()['data']['numero_contactos'] ?? -1) === 0);

$duplicado = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $idA,
    'documento' => '1001001001',
    'tipo_documento' => 'CC',
    'primer_nombre' => 'Otra',
    'primer_apellido' => 'Persona',
], $cabA));
comprobar('documento duplicado en la misma campana da 409', $duplicado->status() === 409, 'estado: ' . $duplicado->status());

$mismoDocOtraCampana = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $idB,
    'documento' => '1001001001',
    'tipo_documento' => 'CC',
    'primer_nombre' => 'Maria',
    'primer_apellido' => 'Gomez',
], $cabB));
comprobar(
    'el mismo documento si se admite en otra campana',
    $mismoDocOtraCampana->status() === 201,
    'estado: ' . $mismoDocOtraCampana->status()
);

echo "=== 2. Proteccion de asignacion masiva ===\n";

$intento = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $idA,
    'documento' => '1002002002',
    'tipo_documento' => 'CC',
    'primer_nombre' => 'Pedro',
    'primer_apellido' => 'Lopez',
    // Campos no validados: no deben entrar.
    'scoring' => 99,
    'es_lider' => true,
    'es_verificado' => true,
    'alcance_estimado' => 5000,
], $cabA));

// Se comprueba contra la fila guardada: la respuesta de creacion solo
// contiene los campos que se escribieron, no los valores por omision de
// la base (asi se comportaba tambien el backend anterior).
$pedro = Votante::query()->where('votantes.documento', '=', '1002002002')->first();
comprobar('crear persiste scoring por omision, no el 99 del cliente', (int) $pedro->getAttribute('scoring') === 50, (string) $pedro->getAttribute('scoring'));
comprobar('crear no marca es_lider pedido por el cliente', (bool) $pedro->getAttribute('es_lider') === false);
comprobar('crear no marca es_verificado pedido por el cliente', (bool) $pedro->getAttribute('es_verificado') === false);
comprobar('crear ignora alcance_estimado del cliente', $pedro->getAttribute('alcance_estimado') === null);

$intentoUpdate = $app->handle(Request::create('PUT', '/api/crm/votantes/' . $votanteId, [], [
    'celular' => '3009998877',
    // Campos fuera de la lista validada: no deben cambiar.
    'documento' => '9999999999',
    'primer_nombre' => 'Identidad',
    'campana_id' => $idB,
    'es_verificado' => true,
], $cabA));

$du = $intentoUpdate->decoded()['data'] ?? [];
comprobar('actualizar aplica el campo permitido', ($du['celular'] ?? null) === '3009998877');
comprobar('actualizar no cambia el documento', ($du['documento'] ?? null) === '1001001001', json_encode($du['documento'] ?? null));
comprobar('actualizar no cambia el nombre', ($du['primer_nombre'] ?? null) === 'Maria');
comprobar('actualizar no cambia la campana', (int) ($du['campana_id'] ?? 0) === $idA);
comprobar('actualizar no marca como verificado', ($du['es_verificado'] ?? null) === false);

echo "=== 3. Aislamiento entre campanas ===\n";

$ajeno = $app->handle(Request::create('GET', '/api/crm/votantes/' . $votanteId, [], [], $cabB));
comprobar('usuario de B no puede leer un votante de A', $ajeno->status() === 403, 'estado: ' . $ajeno->status());

$editaAjeno = $app->handle(Request::create('PUT', '/api/crm/votantes/' . $votanteId, [], ['celular' => '3000000000'], $cabB));
comprobar('usuario de B no puede editar un votante de A', $editaAjeno->status() === 403);

$creaEnAjena = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $idA,
    'documento' => '1003003003',
    'tipo_documento' => 'CC',
    'primer_nombre' => 'Intruso',
    'primer_apellido' => 'Externo',
], $cabB));
comprobar('usuario de B no puede crear votantes en A', $creaEnAjena->status() === 403);

$listaAjena = $app->handle(Request::create('GET', '/api/crm/votantes', ['campana_id' => (string) $idA], [], $cabB));
comprobar('usuario de B no puede listar votantes de A', $listaAjena->status() === 403);

// La regresion de seguridad: estadisticas tambien debe verificar acceso.
$statsAjenas = $app->handle(Request::create('GET', '/api/crm/votantes/estadisticas', ['campana_id' => (string) $idA], [], $cabB));
comprobar('usuario de B no puede ver estadisticas de A', $statsAjenas->status() === 403, 'estado: ' . $statsAjenas->status());

$contactosAjenos = $app->handle(Request::create('GET', '/api/crm/votantes/' . $votanteId . '/contactos', [], [], $cabB));
comprobar('usuario de B no puede ver contactos de un votante de A', $contactosAjenos->status() === 403);

$superLee = $app->handle(Request::create('GET', '/api/crm/votantes/' . $votanteId, [], [], $cabSuper));
comprobar('super_admin si puede leer cualquier votante', $superLee->status() === 200, 'estado: ' . $superLee->status());

$sinCampana = $app->handle(Request::create('GET', '/api/crm/votantes', [], [], $cabA));
comprobar('listar sin campana_id da 400', $sinCampana->status() === 400, 'estado: ' . $sinCampana->status());

echo "=== 4. Listado, filtros y busqueda ===\n";

$lista = $app->handle(Request::create('GET', '/api/crm/votantes', ['campana_id' => (string) $idA], [], $cabA));
$pl = $lista->decoded();
comprobar('listado responde 200', $lista->status() === 200);
comprobar('la campana A tiene 2 votantes', ($pl['pagination']['total'] ?? null) === 2, json_encode($pl['pagination'] ?? null));

$busca = $app->handle(Request::create('GET', '/api/crm/votantes', [
    'campana_id' => (string) $idA, 'search' => 'gomez',
], [], $cabA));
comprobar('busqueda por apellido, insensible a mayusculas', ($busca->decoded()['pagination']['total'] ?? null) === 1);

$filtraIntencion = $app->handle(Request::create('GET', '/api/crm/votantes', [
    'campana_id' => (string) $idA, 'intencion_voto' => 'a_favor',
], [], $cabA));
comprobar('filtro por intencion_voto', ($filtraIntencion->decoded()['pagination']['total'] ?? null) === 1);

$ordenInvalido = $app->handle(Request::create('GET', '/api/crm/votantes', [
    'campana_id' => (string) $idA, 'sort_by' => 'password',
], [], $cabA));
comprobar('sort_by no permitido no rompe', $ordenInvalido->status() === 200, 'estado: ' . $ordenInvalido->status());

echo "=== 5. Contactos ===\n";

$contacto = $app->handle(Request::create('POST', '/api/crm/votantes/' . $votanteId . '/contacto', [], [
    'tipo' => 'llamada',
    'resultado' => 'exitoso',
    'notas' => 'Acepto recibir informacion',
    'intencion_voto_despues' => 'a_favor',
], $cabA));

comprobar('registrar contacto responde 201', $contacto->status() === 201, 'estado: ' . $contacto->status() . ' ' . $contacto->content());
comprobar('guarda la intencion previa', ($contacto->decoded()['data']['intencion_voto_antes'] ?? null) === 'a_favor');

$votanteTrasContacto = Votante::find($votanteId);
comprobar('incrementa el contador de contactos', (int) $votanteTrasContacto->getAttribute('numero_contactos') === 1);
comprobar('registra la fecha del ultimo contacto', $votanteTrasContacto->getAttribute('ultimo_contacto') !== null);

$cambio = $app->handle(Request::create('POST', '/api/crm/votantes/' . $votanteId . '/contacto', [], [
    'tipo' => 'visita',
    'resultado' => 'exitoso',
    'intencion_voto_despues' => 'indeciso',
], $cabA));
comprobar('segundo contacto responde 201', $cambio->status() === 201);
comprobar(
    'el contacto actualiza la intencion del votante',
    Votante::find($votanteId)->getAttribute('intencion_voto') === 'indeciso'
);

$historial = $app->handle(Request::create('GET', '/api/crm/votantes/' . $votanteId . '/contactos', [], [], $cabA));
$hc = $historial->decoded()['data'] ?? [];
comprobar('el historial trae los 2 contactos', count($hc) === 2, json_encode(count($hc)));
comprobar('el historial viene del mas reciente al mas antiguo', ($hc[0]['tipo'] ?? null) === 'visita');
comprobar(
    'del autor solo se expone el nombre',
    array_keys($hc[0]['user'] ?? []) === ['id', 'first_name', 'last_name'],
    json_encode(array_keys($hc[0]['user'] ?? []))
);

$stats = $app->handle(Request::create('GET', '/api/crm/votantes/estadisticas', ['campana_id' => (string) $idA], [], $cabA));
$sd = $stats->decoded()['data'] ?? [];
comprobar('estadisticas: total de votantes activos', ($sd['total_votantes'] ?? null) === 2, json_encode($sd));
comprobar('estadisticas: desglose por intencion', ($sd['por_intencion_voto']['indeciso'] ?? null) === 1);
comprobar('estadisticas: contactos del ultimo mes', ($sd['contactos_ultimo_mes'] ?? null) === 2);

echo "=== 6. Segmentos estaticos ===\n";

$estatico = $app->handle(Request::create('POST', '/api/crm/segmentos', [], [
    'campana_id' => $idA,
    'nombre' => 'Lideres del centro',
    'tipo' => 'estatico',
], $cabA));
comprobar('crear segmento estatico responde 201', $estatico->status() === 201, 'estado: ' . $estatico->status() . ' ' . $estatico->content());
comprobar('expone tipo=estatico', ($estatico->decoded()['data']['tipo'] ?? null) === 'estatico');
$segEstaticoId = (int) ($estatico->decoded()['data']['id'] ?? 0);

$votantesA = array_map('intval', Votante::query()->where('votantes.campana_id', '=', $idA)->pluck('votantes.id'));

$agrega = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segEstaticoId . '/agregar-votantes', [], [
    'votantes_ids' => $votantesA,
], $cabA));
comprobar('agregar votantes responde 200', $agrega->status() === 200, 'estado: ' . $agrega->status() . ' ' . $agrega->content());
comprobar('el total refleja los 2 votantes', ($agrega->decoded()['data']['total_votantes'] ?? null) === 2);

$reagrega = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segEstaticoId . '/agregar-votantes', [], [
    'votantes_ids' => $votantesA,
], $cabA));
comprobar('agregar los mismos no duplica', ($reagrega->decoded()['data']['total_votantes'] ?? null) === 2);

$votanteB = Votante::query()->where('votantes.campana_id', '=', $idB)->first();
$intentoCruce = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segEstaticoId . '/agregar-votantes', [], [
    'votantes_ids' => [(int) $votanteB->getKey()],
], $cabA));
comprobar(
    'no se puede meter un votante de otra campana en el segmento',
    $intentoCruce->status() === 422,
    'estado: ' . $intentoCruce->status() . ' ' . $intentoCruce->content()
);
comprobar(
    'el segmento sigue con 2 votantes tras el intento',
    Segmento::find($segEstaticoId)->votantes()->count() === 2
);

$paginado = $app->handle(Request::create('GET', '/api/crm/segmentos/' . $segEstaticoId . '/votantes', ['per_page' => '1'], [], $cabA));
$pp = $paginado->decoded();
comprobar('votantes del segmento responde 200', $paginado->status() === 200);
comprobar('el paginador es plano, sin sobre success', !array_key_exists('success', $pp), json_encode(array_keys($pp)));
comprobar('el paginador trae data/total/per_page/current_page/last_page', count(array_intersect(
    ['data', 'total', 'per_page', 'current_page', 'last_page'],
    array_keys($pp)
)) === 5, json_encode(array_keys($pp)));
comprobar('respeta per_page=1', count($pp['data'] ?? []) === 1 && ($pp['total'] ?? null) === 2);

$remueve = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segEstaticoId . '/remover-votantes', [], [
    'votantes_ids' => [$votantesA[0]],
], $cabA));
comprobar('remover votantes deja 1', ($remueve->decoded()['data']['total_votantes'] ?? null) === 1);

$recalcEstatico = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segEstaticoId . '/recalcular', [], [], $cabA));
comprobar('no se puede recalcular un segmento estatico', $recalcEstatico->status() === 400);

echo "=== 7. Segmentos dinamicos ===\n";

Votante::create([
    'campana_id' => $idA, 'documento' => '2001', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'genero' => 'F',
    'intencion_voto' => 'a_favor', 'scoring' => 90, 'estado' => 'activo',
    'fecha_nacimiento' => '1990-01-01',
]);
Votante::create([
    'campana_id' => $idA, 'documento' => '2002', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Jorge', 'primer_apellido' => 'Diaz', 'genero' => 'M',
    'intencion_voto' => 'a_favor', 'scoring' => 85, 'estado' => 'activo',
    'fecha_nacimiento' => '1960-01-01',
]);
Votante::create([
    'campana_id' => $idA, 'documento' => '2003', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Sofia', 'primer_apellido' => 'Mora', 'genero' => 'F',
    'intencion_voto' => 'en_contra', 'scoring' => 20, 'estado' => 'activo',
    'fecha_nacimiento' => '1995-01-01',
]);

$dinamico = $app->handle(Request::create('POST', '/api/crm/segmentos', [], [
    'campana_id' => $idA,
    'nombre' => 'Simpatizantes de alto scoring',
    'tipo' => 'dinamico',
    'criterios' => ['intencion_voto' => 'a_favor', 'scoring_minimo' => 80],
], $cabA));

comprobar('crear segmento dinamico responde 201', $dinamico->status() === 201, 'estado: ' . $dinamico->status() . ' ' . $dinamico->content());
comprobar('expone tipo=dinamico', ($dinamico->decoded()['data']['tipo'] ?? null) === 'dinamico');
comprobar(
    'al crearse calcula sus 2 votantes',
    ($dinamico->decoded()['data']['total_votantes'] ?? null) === 2,
    json_encode($dinamico->decoded()['data']['total_votantes'] ?? null)
);
$segDinamicoId = (int) ($dinamico->decoded()['data']['id'] ?? 0);

$sinCriterios = $app->handle(Request::create('POST', '/api/crm/segmentos', [], [
    'campana_id' => $idA,
    'nombre' => 'Dinamico sin criterios',
    'tipo' => 'dinamico',
], $cabA));
comprobar('un segmento dinamico sin criterios da 422', $sinCriterios->status() === 422);

$agregaADinamico = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segDinamicoId . '/agregar-votantes', [], [
    'votantes_ids' => $votantesA,
], $cabA));
comprobar('no se agregan votantes a mano a un segmento dinamico', $agregaADinamico->status() === 400);

$porGenero = $app->handle(Request::create('PUT', '/api/crm/segmentos/' . $segDinamicoId, [], [
    'criterios' => ['genero' => 'F'],
], $cabA));
comprobar('actualizar criterios responde 200', $porGenero->status() === 200, 'estado: ' . $porGenero->status());
comprobar(
    'recalcula por genero: 2 mujeres',
    (Segmento::find($segDinamicoId))->votantes()->count() === 2,
    (string) (Segmento::find($segDinamicoId))->votantes()->count()
);

$porEdad = $app->handle(Request::create('PUT', '/api/crm/segmentos/' . $segDinamicoId, [], [
    'criterios' => ['rango_edad' => '60-80'],
], $cabA));
comprobar('actualizar a criterio de edad responde 200', $porEdad->status() === 200);
comprobar(
    'rango_edad 60-80 encuentra solo al nacido en 1960',
    (Segmento::find($segDinamicoId))->votantes()->count() === 1,
    (string) (Segmento::find($segDinamicoId))->votantes()->count()
);

$recalc = $app->handle(Request::create('POST', '/api/crm/segmentos/' . $segDinamicoId . '/recalcular', [], [], $cabA));
comprobar('recalcular un dinamico responde 200', $recalc->status() === 200);
comprobar('recalcular informa el total', ($recalc->decoded()['data']['total_votantes'] ?? null) === 1);

echo "=== 8. Segmentos: listado, acceso y borrado ===\n";

$listaSeg = $app->handle(Request::create('GET', '/api/crm/segmentos', ['campana_id' => (string) $idA], [], $cabA));
comprobar('listar segmentos responde 200', $listaSeg->status() === 200);
comprobar('la campana A tiene 2 segmentos', count($listaSeg->decoded()['data'] ?? []) === 2, json_encode(count($listaSeg->decoded()['data'] ?? [])));
comprobar('el listado incluye votantes_count', isset($listaSeg->decoded()['data'][0]['votantes_count']));

$filtroTipo = $app->handle(Request::create('GET', '/api/crm/segmentos', [
    'campana_id' => (string) $idA, 'tipo' => 'dinamico',
], [], $cabA));
comprobar('filtro por tipo dinamico', count($filtroTipo->decoded()['data'] ?? []) === 1);

$segAjeno = $app->handle(Request::create('GET', '/api/crm/segmentos/' . $segEstaticoId, [], [], $cabB));
comprobar('usuario de B no puede ver un segmento de A', $segAjeno->status() === 403);

$borraAjeno = $app->handle(Request::create('DELETE', '/api/crm/segmentos/' . $segEstaticoId, [], [], $cabB));
comprobar('usuario de B no puede borrar un segmento de A', $borraAjeno->status() === 403);

$detalle = $app->handle(Request::create('GET', '/api/crm/segmentos/' . $segEstaticoId, [], [], $cabA));
comprobar('detalle del segmento responde 200', $detalle->status() === 200);
comprobar('el detalle incluye la muestra de votantes', isset($detalle->decoded()['data']['votantes']));

$borra = $app->handle(Request::create('DELETE', '/api/crm/segmentos/' . $segEstaticoId, [], [], $cabA));
comprobar('borrar segmento responde 200', $borra->status() === 200);
comprobar('el segmento ya no existe', Segmento::find($segEstaticoId) === null);

echo "=== 9. Ley 1581: consentimiento y datos sensibles ===\n";

$baseLey = [
    'campana_id' => $idA, 'tipo_documento' => 'CC', 'primer_nombre' => 'Laura', 'primer_apellido' => 'Rios',
];

// Autorizar comunicaciones exige el medio.
$sinMedio = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + [
    'documento' => '7001', 'acepta_comunicaciones' => true,
], $cabA));
comprobar('autorizar comunicaciones sin medio da 422', $sinMedio->status() === 422, $sinMedio->status() . ' ' . $sinMedio->content());
comprobar('el error senala consentimiento_medio', isset($sinMedio->decoded()['errors']['consentimiento_medio']));
comprobar('no se crea el votante si falla', Votante::where('votantes.documento', '=', '7001')->first() === null);

$medioMalo = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + [
    'documento' => '7001', 'acepta_comunicaciones' => true, 'consentimiento_medio' => 'telepatia',
], $cabA));
comprobar('un medio fuera del catalogo da 422', $medioMalo->status() === 422);

$conMedio = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + [
    'documento' => '7002', 'acepta_comunicaciones' => true, 'consentimiento_medio' => 'verbal_registrado',
], $cabA));
comprobar('con medio se crea (201)', $conMedio->status() === 201, $conMedio->status() . ' ' . $conMedio->content());
$conMedioV = Votante::find((int) ($conMedio->decoded()['data']['id'] ?? 0));
comprobar('guarda fecha y medio del consentimiento', $conMedioV !== null
    && $conMedioV->getAttribute('consentimiento_fecha') !== null
    && (string) $conMedioV->getAttribute('consentimiento_medio') === 'verbal_registrado'
    && (int) $conMedioV->getAttribute('acepta_comunicaciones') === 1);

// Sin indicar nada: no autorizado.
$sinIndicar = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + ['documento' => '7003'], $cabA));
$sinIndicarV = Votante::find((int) ($sinIndicar->decoded()['data']['id'] ?? 0));
comprobar('un alta sin consentimiento queda sin autorizacion', $sinIndicarV !== null
    && (int) $sinIndicarV->getAttribute('acepta_comunicaciones') === 0
    && $sinIndicarV->getAttribute('consentimiento_fecha') === null);

// Revocar desde la edicion deja fecha y medio de la revocacion.
$revoca = $app->handle(Request::create('PUT', '/api/crm/votantes/' . $conMedioV->getKey(), [], [
    'acepta_comunicaciones' => false, 'consentimiento_medio' => 'llamada',
], $cabA));
$conMedioV = Votante::find($conMedioV->getKey());
comprobar('revocar por la API responde 200', $revoca->status() === 200, $revoca->content());
comprobar('la revocacion guarda fecha y medio', (int) $conMedioV->getAttribute('acepta_comunicaciones') === 0
    && $conMedioV->getAttribute('consentimiento_revocado_fecha') !== null
    && (string) $conMedioV->getAttribute('consentimiento_revocado_medio') === 'llamada');

// Intencion de voto: dato sensible.
$sinSensibles = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + [
    'documento' => '7004', 'intencion_voto' => 'a_favor',
], $cabA));
comprobar('intencion_voto sin consentimiento sensible da 422', $sinSensibles->status() === 422, $sinSensibles->status() . ' ' . $sinSensibles->content());
comprobar('el mensaje explica el motivo', str_contains((string) ($sinSensibles->decoded()['errors']['intencion_voto'][0] ?? ''), 'sensible'));

$sinDefinir = $app->handle(Request::create('POST', '/api/crm/votantes', [], $baseLey + [
    'documento' => '7004', 'intencion_voto' => 'sin_definir',
], $cabA));
comprobar('sin_definir no es un dato sensible y pasa', $sinDefinir->status() === 201, $sinDefinir->status() . ' ' . $sinDefinir->content());
$sinDefinirId = (int) ($sinDefinir->decoded()['data']['id'] ?? 0);

$editaSin = $app->handle(Request::create('PUT', '/api/crm/votantes/' . $sinDefinirId, [], ['intencion_voto' => 'en_contra'], $cabA));
comprobar('editar intencion_voto sin consentimiento sensible da 422', $editaSin->status() === 422);

$contactoSin = $app->handle(Request::create('POST', '/api/crm/votantes/' . $sinDefinirId . '/contacto', [], [
    'tipo' => 'llamada', 'resultado' => 'exitoso', 'intencion_voto_despues' => 'a_favor',
], $cabA));
comprobar('registrar una intencion en un contacto exige el mismo consentimiento', $contactoSin->status() === 422, $contactoSin->status() . ' ' . $contactoSin->content());
comprobar('y no cambia la intencion guardada', (string) Votante::find($sinDefinirId)->getAttribute('intencion_voto') === 'sin_definir');

$editaCon = $app->handle(Request::create('PUT', '/api/crm/votantes/' . $sinDefinirId, [], [
    'intencion_voto' => 'en_contra', 'consentimiento_sensibles' => true,
], $cabA));
$sensV = Votante::find($sinDefinirId);
comprobar('con consentimiento sensible en la misma peticion se guarda', $editaCon->status() === 200
    && (string) $sensV->getAttribute('intencion_voto') === 'en_contra'
    && (int) $sensV->getAttribute('consentimiento_sensibles') === 1
    && $sensV->getAttribute('consentimiento_sensibles_fecha') !== null, $editaCon->status() . ' ' . $editaCon->content());

// ---------------------------------------------------------------------
// Exportacion de votantes: permiso y auditoria
// ---------------------------------------------------------------------
$rolAnalista = Role::where('name', 'analista')->first();

if ($rolAnalista !== null) {
    $analista = crearUsuario($rolAnalista, 'analista@plataforma.test', '5555555555');
    $analista->campanas()->attach($idA, ['role_id' => $rolAnalista->getKey(), 'is_active' => 1]);
    $cabAnalista = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($analista, 'prueba')];

    $sinPermiso = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
        'campana_id' => $idA, 'nombre' => 'Prohibido', 'tipo' => 'votantes', 'formato' => 'csv',
    ], $cabAnalista));
    comprobar('exportar votantes sin crm.votantes.export da 403', $sinPermiso->status() === 403, (string) $sinPermiso->status());
}

$antes = (int) ($db->selectOne("SELECT COUNT(*) AS n FROM `auditoria` WHERE `accion` = 'votantes.exportar'")['n'] ?? 0);

$exporta = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
    'campana_id' => $idA, 'nombre' => 'Votantes para auditar', 'tipo' => 'votantes', 'formato' => 'csv',
    'filtros' => ['fecha_inicio' => '2020-01-01'],
], $cabA));
comprobar('un admin con permiso exporta votantes', $exporta->status() === 201, $exporta->status() . ' ' . $exporta->content());

$fila = $db->selectOne("SELECT `datos`, `user_id`, `entidad` FROM `auditoria` WHERE `accion` = 'votantes.exportar' ORDER BY `id` DESC LIMIT 1");
$datosAud = json_decode((string) ($fila['datos'] ?? ''), true) ?: [];
$despues = (int) ($db->selectOne("SELECT COUNT(*) AS n FROM `auditoria` WHERE `accion` = 'votantes.exportar'")['n'] ?? 0);
comprobar('la exportacion deja una entrada en la auditoria', $despues === $antes + 1, "{$antes} -> {$despues}");
comprobar('la auditoria registra quien exporto', (int) ($fila['user_id'] ?? 0) === (int) $usuarioA->getKey());
comprobar('la auditoria guarda filtros y cantidad, sin datos personales', ($datosAud['filtros']['fecha_inicio'] ?? null) === '2020-01-01'
    && is_int($datosAud['cantidad'] ?? null) && $datosAud['cantidad'] > 0
    && !str_contains((string) $fila['datos'], 'Laura') && !str_contains((string) $fila['datos'], '7002'), (string) ($fila['datos'] ?? ''));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
