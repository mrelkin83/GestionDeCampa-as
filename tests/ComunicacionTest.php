<?php

declare(strict_types=1);

/**
 * Prueba del modulo de comunicaciones: plantillas, envios masivos,
 * mensajes individuales y los webhooks de los tres proveedores.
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
use App\Core\Queue;
use App\Core\Request;
use App\Models\Campana;
use App\Models\CampanaComunicacion;
use App\Models\CargoElectoral;
use App\Models\ComunicacionTemplate;
use App\Models\Departamento;
use App\Models\Mensaje;
use App\Models\Municipio;
use App\Models\Role;
use App\Models\Segmento;
use App\Models\User;
use App\Models\Votante;

$app = App::boot($base);
$db = Database::connection();

// Credenciales de prueba para los webhooks: sin ellas fallan cerrados.
Config::set('services.twilio.auth_token', 'token-de-prueba-twilio');
Config::set('services.whatsapp.app_secret', 'secreto-de-prueba-whatsapp');
Config::set('services.whatsapp.verify_token', 'token-de-verificacion');
Config::set('app.url', 'http://localhost:8000');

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
// Datos: dos campanas con votantes y un segmento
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

$idA = (int) $campanaA->getKey();
$idB = (int) $campanaB->getKey();

$rolAdmin = Role::where('name', 'admin_campana')->first();
$rolCoord = Role::where('name', 'coordinador')->first();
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
$coordA = crearUsuario($rolCoord, 'coord@plataforma.test', '4444444444');
$superAdmin = crearUsuario($rolSuper, 'super@plataforma.test', '3333333333');

$usuarioA->campanas()->attach($idA, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$usuarioB->campanas()->attach($idB, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$coordA->campanas()->attach($idA, ['role_id' => $rolCoord->getKey(), 'is_active' => 1]);

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabA = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioA, 'prueba')];
$cabB = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioB, 'prueba')];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coordA, 'prueba')];
$cabSuper = $json + ['Authorization' => 'Bearer ' . Auth::createToken($superAdmin, 'prueba')];

function crearVotante(int $campanaId, string $doc, string $nombre, array $extra = []): Votante
{
    return Votante::create($extra + [
        'acepta_comunicaciones' => 1,
        'campana_id' => $campanaId,
        'documento' => $doc,
        'tipo_documento' => 'CC',
        'primer_nombre' => $nombre,
        'primer_apellido' => 'Perez',
        'estado' => 'activo',
    ]);
}

// Tres votantes con correo, uno sin correo y uno solo con telefono.
$conCorreo1 = crearVotante($idA, '1001001001', 'Ana', [
    'email' => 'ana@ejemplo.test', 'telefono' => '6011112233', 'municipio_id' => $mpio->getKey(),
]);
$conCorreo2 = crearVotante($idA, '1001001002', 'Bruno', [
    'email' => 'bruno@ejemplo.test', 'telefono' => '6012223344', 'municipio_id' => $mpio->getKey(),
]);
$soloTelefono = crearVotante($idA, '1001001003', 'Carla', [
    'telefono' => '6013334455', 'municipio_id' => $mpio->getKey(),
]);
$sinContacto = crearVotante($idA, '1001001004', 'Diego');
$votanteB = crearVotante($idB, '2002002001', 'Elena', ['email' => 'elena@ejemplo.test']);

// Segmento estatico con dos votantes de la campana A.
$segmentoA = Segmento::create([
    'campana_id' => $idA,
    'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Lideres del centro',
    'es_dinamico' => false,
    'total_votantes' => 0,
]);
$segmentoA->votantes()->attach([$conCorreo1->getKey(), $soloTelefono->getKey()]);

$segmentoB = Segmento::create([
    'campana_id' => $idB,
    'created_by_id' => $usuarioB->getKey(),
    'nombre' => 'Segmento ajeno',
    'es_dinamico' => false,
    'total_votantes' => 0,
]);

echo "=== 1. Plantillas ===\n";

$sinCampana = $app->handle(Request::create('GET', '/api/comunicacion/templates', [], [], $cabA));
comprobar('el listado de plantillas exige campana_id', $sinCampana->status() === 400);

$ajeno = $app->handle(Request::create('GET', '/api/comunicacion/templates', ['campana_id' => $idB], [], $cabA));
comprobar('listar plantillas de una campana ajena da 403', $ajeno->status() === 403);

$correoSinAsunto = $app->handle(Request::create('POST', '/api/comunicacion/templates', [], [
    'campana_id' => $idA,
    'nombre' => 'Sin asunto',
    'canal' => 'email',
    'contenido' => 'Hola {{nombre}}',
], $cabA));
comprobar(
    'required_if exige asunto cuando el canal es email',
    $correoSinAsunto->status() === 422
        && isset($correoSinAsunto->decoded()['errors']['asunto']),
    $correoSinAsunto->content()
);

$smsSinAsunto = $app->handle(Request::create('POST', '/api/comunicacion/templates', [], [
    'campana_id' => $idA,
    'nombre' => 'Recordatorio SMS',
    'canal' => 'sms',
    'contenido' => 'Hola {{nombre}}, te esperamos el dia de la eleccion.',
], $cabA));
comprobar('una plantilla de SMS no necesita asunto', $smsSinAsunto->status() === 201, $smsSinAsunto->content());

$crearPlantilla = $app->handle(Request::create('POST', '/api/comunicacion/templates', [], [
    'campana_id' => $idA,
    'nombre' => 'Invitacion por correo',
    'canal' => 'email',
    'asunto' => 'Hola {{nombre}}, te invitamos',
    'contenido' => 'Hola {{nombre_completo}} de {{municipio}}, {{departamento}}. Documento {{documento}}.',
    'variables_disponibles' => ['nombre', 'municipio'],
    // Campos que el endpoint no debe aceptar.
    'veces_usado' => 99,
], $cabA));
$plantilla = $crearPlantilla->decoded()['data'] ?? [];

comprobar('crear plantilla responde 201', $crearPlantilla->status() === 201, $crearPlantilla->content());
comprobar('la plantilla nace activa', ($plantilla['activo'] ?? null) === true);
comprobar('guarda las variables disponibles', ($plantilla['variables_disponibles'] ?? null) === ['nombre', 'municipio']);

$plantillaGuardada = ComunicacionTemplate::find((int) ($plantilla['id'] ?? 0));
comprobar(
    'el cliente no puede fijar el contador de usos',
    $plantillaGuardada !== null && (int) $plantillaGuardada->getAttribute('veces_usado') === 0,
    json_encode($plantillaGuardada?->getAttribute('veces_usado'))
);

$idPlantilla = (int) ($plantilla['id'] ?? 0);
$idPlantillaSms = (int) ($smsSinAsunto->decoded()['data']['id'] ?? 0);

$listado = $app->handle(Request::create('GET', '/api/comunicacion/templates', ['campana_id' => $idA], [], $cabA));
comprobar('GET plantillas responde 200', $listado->status() === 200, $listado->content());
comprobar('devuelve las 2 plantillas', count($listado->decoded()['data'] ?? []) === 2);

$porCanal = $app->handle(Request::create('GET', '/api/comunicacion/templates', ['campana_id' => $idA, 'canal' => 'sms'], [], $cabA));
comprobar('filtro por canal', count($porCanal->decoded()['data'] ?? []) === 1);

$editar = $app->handle(Request::create('PUT', '/api/comunicacion/templates/' . $idPlantilla, [], [
    'nombre' => 'Invitacion por correo (v2)',
    'activo' => false,
    // Campos que el endpoint no debe tocar.
    'campana_id' => $idB,
    'canal' => 'sms',
    'veces_usado' => 50,
], $cabA));
$editada = $editar->decoded()['data'] ?? [];

comprobar('editar plantilla responde 200', $editar->status() === 200, $editar->content());
comprobar('se guardo el nombre y la desactivacion', ($editada['nombre'] ?? null) === 'Invitacion por correo (v2)' && ($editada['activo'] ?? null) === false);
comprobar('editar no cambia la campana ni el canal', ($editada['campana_id'] ?? null) === $idA && ($editada['canal'] ?? null) === 'email');

$soloActivos = $app->handle(Request::create('GET', '/api/comunicacion/templates', ['campana_id' => $idA, 'activos' => '1'], [], $cabA));
comprobar('filtro activos deja fuera la desactivada', count($soloActivos->decoded()['data'] ?? []) === 1);

// Se reactiva para el resto de la prueba.
ComunicacionTemplate::find($idPlantilla)->update(['activo' => true]);

$preview = $app->handle(Request::create(
    'GET',
    '/api/comunicacion/templates/' . $idPlantilla . '/preview/' . $conCorreo1->getKey(),
    [],
    [],
    $cabA
));
$pv = $preview->decoded()['data'] ?? [];

comprobar('la previsualizacion responde 200', $preview->status() === 200, $preview->content());
comprobar('sustituye el nombre en el asunto', ($pv['asunto'] ?? null) === 'Hola Ana, te invitamos', (string) ($pv['asunto'] ?? ''));
comprobar(
    'sustituye nombre completo, municipio, departamento y documento',
    ($pv['contenido'] ?? null) === 'Hola Ana Perez de Bogota D.C., Cundinamarca. Documento 1001001001.',
    (string) ($pv['contenido'] ?? '')
);

$previewAjena = $app->handle(Request::create(
    'GET',
    '/api/comunicacion/templates/' . $idPlantilla . '/preview/' . $votanteB->getKey(),
    [],
    [],
    $cabA
));
comprobar('previsualizar con un votante de otra campana da 403', $previewAjena->status() === 403);

echo "=== 2. Envios masivos ===\n";

$plantillaAjena = ComunicacionTemplate::create([
    'campana_id' => $idB,
    'created_by_id' => $usuarioB->getKey(),
    'nombre' => 'Plantilla ajena',
    'canal' => 'email',
    'asunto' => 'Ajena',
    'contenido' => 'Contenido de otra campana',
    'activo' => true,
]);

$conPlantillaAjena = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Intento con plantilla ajena',
    'canal' => 'email',
    'template_id' => $plantillaAjena->getKey(),
], $cabA));
comprobar(
    'no se puede usar la plantilla de otra campana',
    $conPlantillaAjena->status() === 422,
    (string) $conPlantillaAjena->status()
);

$conSegmentoAjeno = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Intento con segmento ajeno',
    'canal' => 'email',
    'contenido_personalizado' => 'Hola',
    'segmento_id' => $segmentoB->getKey(),
], $cabA));
comprobar(
    'no se puede usar el segmento de otra campana',
    $conSegmentoAjeno->status() === 422,
    (string) $conSegmentoAjeno->status()
);

$sinContenido = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Sin contenido ni plantilla',
    'canal' => 'sms',
], $cabA));
comprobar('un envio sin contenido ni plantilla da 422', $sinContenido->status() === 422);

$multiple = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Canal multiple',
    'canal' => 'multiple',
    'contenido_personalizado' => 'Hola',
], $cabA));
comprobar('el canal multiple no se admite', $multiple->status() === 422, (string) $multiple->status());

$crearEnvio = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Invitacion general',
    'canal' => 'email',
    'template_id' => $idPlantilla,
], $cabA));
$envio = $crearEnvio->decoded()['data'] ?? [];

comprobar('crear envio responde 201', $crearEnvio->status() === 201, $crearEnvio->content());
comprobar('el envio nace en borrador', ($envio['estado'] ?? null) === 'borrador');
comprobar('toma el contenido de la plantilla', str_contains((string) ($envio['contenido'] ?? ''), '{{nombre_completo}}'));
comprobar('toma el asunto de la plantilla', ($envio['asunto'] ?? null) === 'Hola {{nombre}}, te invitamos');
comprobar('sin segmento la audiencia es "todos"', ($envio['audiencia_tipo'] ?? null) === 'todos');

$idEnvio = (int) ($envio['id'] ?? 0);

$conSegmento = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Solo al segmento',
    'canal' => 'sms',
    'contenido_personalizado' => 'Hola {{nombre}}, soy tu candidato.',
    'segmento_id' => $segmentoA->getKey(),
], $cabA));
$envioSegmento = $conSegmento->decoded()['data'] ?? [];

comprobar('crear envio con segmento responde 201', $conSegmento->status() === 201, $conSegmento->content());
comprobar('la audiencia queda marcada como segmento', ($envioSegmento['audiencia_tipo'] ?? null) === 'segmento');
comprobar(
    'cuenta los destinatarios del segmento',
    ($envioSegmento['total_destinatarios'] ?? null) === 2,
    json_encode($envioSegmento['total_destinatarios'] ?? null)
);

$idEnvioSegmento = (int) ($envioSegmento['id'] ?? 0);

$programado = $app->handle(Request::create('POST', '/api/comunicacion/campanas', [], [
    'campana_id' => $idA,
    'nombre' => 'Programado',
    'canal' => 'email',
    'contenido_personalizado' => 'Hola',
    'fecha_envio_programada' => '2027-10-01 08:00:00',
], $cabA));
comprobar(
    'con fecha programada el envio nace programado',
    ($programado->decoded()['data']['estado'] ?? null) === 'programada',
    $programado->content()
);
comprobar(
    'la fecha se guarda en fecha_programada, no en el nombre del request',
    ($programado->decoded()['data']['fecha_programada'] ?? null) !== null,
    json_encode($programado->decoded()['data']['fecha_programada'] ?? null)
);

$idProgramado = (int) ($programado->decoded()['data']['id'] ?? 0);

$editarEnvio = $app->handle(Request::create('PUT', '/api/comunicacion/campanas/' . $idEnvio, [], [
    'nombre' => 'Invitacion general (v2)',
    'contenido_personalizado' => 'Hola {{nombre}}, nos vemos pronto.',
], $cabA));
$envioEditado = $editarEnvio->decoded()['data'] ?? [];

comprobar('editar un envio en borrador responde 200', $editarEnvio->status() === 200, $editarEnvio->content());
comprobar('se guardo el nombre', ($envioEditado['nombre'] ?? null) === 'Invitacion general (v2)');
comprobar(
    'el contenido personalizado se guarda en la columna contenido',
    ($envioEditado['contenido'] ?? null) === 'Hola {{nombre}}, nos vemos pronto.',
    (string) ($envioEditado['contenido'] ?? '')
);

$cancelarComoCoord = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idProgramado . '/cancelar', [], [], $cabCoord));
comprobar('cancelar esta cerrado a un coordinador', $cancelarComoCoord->status() === 403);

$cancelar = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idProgramado . '/cancelar', [], [], $cabA));
comprobar('cancelar responde 200', $cancelar->status() === 200, $cancelar->content());
comprobar('el envio queda cancelado', ($cancelar->decoded()['data']['estado'] ?? null) === 'cancelada');

$cancelarOtraVez = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idProgramado . '/cancelar', [], [], $cabA));
comprobar('no se puede cancelar dos veces', $cancelarOtraVez->status() === 409);

$programarPasado = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/programar', [], [
    'fecha_programada' => '2020-01-01 08:00:00',
], $cabA));
comprobar('programar en el pasado da 422', $programarPasado->status() === 422, (string) $programarPasado->status());

$programar = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/programar', [], [
    'fecha_programada' => '2027-09-01 09:00:00',
], $cabA));
comprobar('programar responde 200', $programar->status() === 200, $programar->content());
comprobar('el envio queda programado', ($programar->decoded()['data']['estado'] ?? null) === 'programada');

echo "=== 3. Envio: materializacion de los mensajes ===\n";

$enviarComoCoord = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/enviar', [], [], $cabCoord));
comprobar('enviar esta cerrado a un coordinador', $enviarComoCoord->status() === 403);

$enviar = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/enviar', [], [], $cabA));
comprobar('enviar responde 200', $enviar->status() === 200, $enviar->content());
comprobar('el envio pasa a enviando', ($enviar->decoded()['data']['estado'] ?? null) === 'enviando');
comprobar(
    'solo entran los votantes con correo: 2 de los 4 de la campana',
    ($enviar->decoded()['data']['total_destinatarios'] ?? null) === 2,
    json_encode($enviar->decoded()['data']['total_destinatarios'] ?? null)
);

$mensajes = Mensaje::where('mensajes.campana_comunicacion_id', '=', $idEnvio)
    ->orderBy('mensajes.id')
    ->get();

comprobar('se crearon 2 mensajes', count($mensajes) === 2, (string) count($mensajes));
comprobar('los mensajes nacen pendientes', (string) $mensajes[0]->getAttribute('estado') === 'pendiente');
comprobar(
    'el destinatario es el correo del votante',
    (string) $mensajes[0]->getAttribute('destinatario') === 'ana@ejemplo.test',
    (string) $mensajes[0]->getAttribute('destinatario')
);
comprobar(
    'las variables quedan ya sustituidas en el contenido',
    // En un correo el sistema agrega el pie con el enlace de baja (docs/CALLCENTER-Y-COMUNICACIONES.md).
    str_starts_with((string) $mensajes[0]->getAttribute('contenido'), 'Hola Ana, nos vemos pronto.'),
    (string) $mensajes[0]->getAttribute('contenido')
);
comprobar(
    'el asunto tambien se personaliza',
    (string) $mensajes[0]->getAttribute('asunto') === 'Hola Ana, te invitamos',
    (string) $mensajes[0]->getAttribute('asunto')
);
comprobar(
    'se encola un trabajo de transporte por mensaje',
    Queue::pending('mensajes') === 2,
    (string) Queue::pending('mensajes')
);

$reenviarEnvio = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/enviar', [], [], $cabA));
comprobar(
    'un envio en curso no se puede relanzar',
    $reenviarEnvio->status() === 409,
    (string) $reenviarEnvio->status()
);

$editarEnviando = $app->handle(Request::create('PUT', '/api/comunicacion/campanas/' . $idEnvio, [], ['nombre' => 'x'], $cabA));
comprobar('un envio en curso ya no se puede editar', $editarEnviando->status() === 409);

$borrarEnviando = $app->handle(Request::create('DELETE', '/api/comunicacion/campanas/' . $idEnvio, [], [], $cabA));
comprobar('un envio en curso no se puede borrar', $borrarEnviando->status() === 409);

// El envio por SMS al segmento alcanza a sus dos votantes, que ambos
// tienen telefono.
$enviarSegmento = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvioSegmento . '/enviar', [], [], $cabA));
comprobar(
    'el envio al segmento alcanza a sus 2 votantes',
    ($enviarSegmento->decoded()['data']['total_destinatarios'] ?? null) === 2,
    $enviarSegmento->content()
);

// Un envio por WhatsApp a quien no tiene telefono: audiencia vacia.
$envioVacio = CampanaComunicacion::create([
    'campana_id' => $idB,
    'created_by_id' => $usuarioB->getKey(),
    'nombre' => 'Sin audiencia',
    'canal' => 'whatsapp',
    'contenido' => 'Hola',
    'estado' => 'borrador',
]);

$enviarVacio = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $envioVacio->getKey() . '/enviar', [], [], $cabB));
comprobar('un envio sin audiencia responde 200', $enviarVacio->status() === 200, $enviarVacio->content());
comprobar(
    'un envio sin audiencia se cierra como completada',
    ($enviarVacio->decoded()['data']['estado'] ?? null) === 'completada',
    json_encode($enviarVacio->decoded()['data']['estado'] ?? null)
);

echo "=== 4. Mensajes individuales ===\n";

$individualSinCorreo = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/individual', [], [
    'campana_id' => $idA,
    'votante_id' => $sinContacto->getKey(),
    'canal' => 'email',
    'asunto' => 'Hola',
    'contenido' => 'Hola {{nombre}}',
], $cabA));
comprobar(
    'un votante sin correo no admite mensaje por email',
    $individualSinCorreo->status() === 422,
    $individualSinCorreo->content()
);

$individualAjeno = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/individual', [], [
    'campana_id' => $idA,
    'votante_id' => $votanteB->getKey(),
    'canal' => 'email',
    'asunto' => 'Hola',
    'contenido' => 'Hola',
], $cabA));
comprobar('no se puede escribir a un votante de otra campana', $individualAjeno->status() === 422);

$individual = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/individual', [], [
    'campana_id' => $idA,
    'votante_id' => $soloTelefono->getKey(),
    'canal' => 'sms',
    'contenido' => 'Hola {{nombre}}, te llamamos manana.',
], $cabA));
$mensajeIndividual = $individual->decoded()['data'] ?? [];

comprobar('el mensaje individual responde 201', $individual->status() === 201, $individual->content());
comprobar(
    'el mensaje individual no pertenece a ningun envio masivo',
    array_key_exists('campana_comunicacion_id', $mensajeIndividual)
        && $mensajeIndividual['campana_comunicacion_id'] === null,
    json_encode($mensajeIndividual['campana_comunicacion_id'] ?? 'ausente')
);
comprobar(
    'el destinatario es el telefono y el contenido va personalizado',
    ($mensajeIndividual['destinatario'] ?? null) === '6013334455'
        && ($mensajeIndividual['contenido'] ?? null) === 'Hola Carla, te llamamos manana.',
    json_encode([$mensajeIndividual['destinatario'] ?? null, $mensajeIndividual['contenido'] ?? null])
);

$idIndividual = (int) ($mensajeIndividual['id'] ?? 0);

$verIndividual = $app->handle(Request::create('GET', '/api/comunicacion/mensajes/' . $idIndividual, [], [], $cabA));
comprobar('se puede consultar un mensaje individual', $verIndividual->status() === 200, $verIndividual->content());

$verIndividualAjeno = $app->handle(Request::create('GET', '/api/comunicacion/mensajes/' . $idIndividual, [], [], $cabB));
comprobar(
    'otra campana no accede al mensaje individual, pese a no tener envio masivo',
    $verIndividualAjeno->status() === 403,
    (string) $verIndividualAjeno->status()
);

$reenviarPendiente = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/' . $idIndividual . '/reenviar', [], [], $cabA));
comprobar('solo se reenvian mensajes fallidos o rebotados', $reenviarPendiente->status() === 409);

Mensaje::find($idIndividual)->update(['estado' => 'fallido', 'error_mensaje' => 'numero invalido']);

$reenviar = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/' . $idIndividual . '/reenviar', [], [], $cabA));
$reenviado = $reenviar->decoded()['data'] ?? [];
comprobar('reenviar responde 200', $reenviar->status() === 200, $reenviar->content());
comprobar(
    'el mensaje vuelve a pendiente y se limpia el error',
    ($reenviado['estado'] ?? null) === 'pendiente'
        && array_key_exists('error_mensaje', $reenviado)
        && $reenviado['error_mensaje'] === null,
    json_encode([$reenviado['estado'] ?? null, $reenviado['error_mensaje'] ?? 'ausente'])
);

echo "=== 5. Listado de mensajes ===\n";

$sinFiltro = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', [], [], $cabA));
comprobar('el listado exige campana_id o campana_comunicacion_id', $sinFiltro->status() === 422);

$porCampana = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', ['campana_id' => $idA], [], $cabA));
$cuerpo = $porCampana->decoded()['data'] ?? [];

comprobar('el listado por campana responde 200', $porCampana->status() === 200, $porCampana->content());
comprobar(
    'incluye los 4 masivos y el individual',
    ($cuerpo['total'] ?? null) === 5,
    json_encode($cuerpo['total'] ?? null)
);
comprobar('el paginador va anidado bajo data, como espera el frontend', isset($cuerpo['data'], $cuerpo['current_page'], $cuerpo['last_page']));

$porEnvio = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', ['campana_comunicacion_id' => $idEnvio], [], $cabA));
comprobar('el listado por envio masivo trae solo sus 2 mensajes', ($porEnvio->decoded()['data']['total'] ?? null) === 2, json_encode($porEnvio->decoded()['data']['total'] ?? null));

$porCanalMensajes = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', ['campana_id' => $idA, 'canal' => 'sms'], [], $cabA));
comprobar('filtro por canal', ($porCanalMensajes->decoded()['data']['total'] ?? null) === 3, json_encode($porCanalMensajes->decoded()['data']['total'] ?? null));

$busqueda = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', ['campana_id' => $idA, 'search' => 'ana@ejemplo'], [], $cabA));
comprobar(
    'el buscador, que el original ignoraba, filtra por destinatario',
    ($busqueda->decoded()['data']['total'] ?? null) === 1,
    json_encode($busqueda->decoded()['data']['total'] ?? null)
);

$listadoAjeno = $app->handle(Request::create('GET', '/api/comunicacion/mensajes', ['campana_id' => $idA], [], $cabB));
comprobar('el listado de otra campana da 403', $listadoAjeno->status() === 403);

echo "=== 6. Webhooks ===\n";

$primerMensaje = $mensajes[0];
$primerMensaje->update(['proveedor' => 'twilio', 'mensaje_id_externo' => 'SM1234567890', 'estado' => 'enviado']);
$segundoMensaje = $mensajes[1];
$segundoMensaje->update(['proveedor' => 'ses', 'mensaje_id_externo' => 'ses-0000001', 'estado' => 'enviado']);

// --- Twilio ---
$cuerpoTwilio = ['MessageSid' => 'SM1234567890', 'MessageStatus' => 'delivered', 'Price' => '-0.0075'];

$sinFirma = $app->handle(Request::create('POST', '/api/webhooks/twilio/sms', [], $cuerpoTwilio, ['Accept' => 'application/json']));
comprobar('el webhook de Twilio rechaza una peticion sin firma', $sinFirma->status() === 403);

$firmaMala = $app->handle(Request::create('POST', '/api/webhooks/twilio/sms', [], $cuerpoTwilio, [
    'Accept' => 'application/json', 'X-Twilio-Signature' => 'firma-inventada',
]));
comprobar('el webhook de Twilio rechaza una firma incorrecta', $firmaMala->status() === 403);

// Firma correcta: HMAC-SHA1 de la URL mas los parametros ordenados.
$ordenados = $cuerpoTwilio;
ksort($ordenados);
$cadena = 'http://localhost:8000/api/webhooks/twilio/sms';
foreach ($ordenados as $k => $v) {
    $cadena .= $k . $v;
}
$firmaTwilio = base64_encode(hash_hmac('sha1', $cadena, 'token-de-prueba-twilio', true));

$twilio = $app->handle(Request::create('POST', '/api/webhooks/twilio/sms', [], $cuerpoTwilio, [
    'Accept' => 'application/json', 'X-Twilio-Signature' => $firmaTwilio,
]));
comprobar('el webhook de Twilio acepta la firma correcta', $twilio->status() === 200, $twilio->content());

$primerMensaje->refresh();
comprobar('el acuse marca el mensaje como entregado', (string) $primerMensaje->getAttribute('estado') === 'entregado');
comprobar('se sella la fecha de entrega', $primerMensaje->getAttribute('fecha_entrega') !== null);
comprobar(
    'la metadata del proveedor se guarda en metadata_proveedor',
    ($primerMensaje->getAttribute('metadata_proveedor')['price'] ?? null) === '-0.0075',
    json_encode($primerMensaje->getAttribute('metadata_proveedor'))
);

$envioTrasAcuse = CampanaComunicacion::find($idEnvio);
comprobar(
    'las cifras del envio se recalculan con el acuse',
    (int) $envioTrasAcuse->getAttribute('total_entregados') === 1
        && (int) $envioTrasAcuse->getAttribute('total_enviados') === 2,
    json_encode([$envioTrasAcuse->getAttribute('total_enviados'), $envioTrasAcuse->getAttribute('total_entregados')])
);
comprobar(
    'la tasa de entrega sale del recalculo',
    (float) $envioTrasAcuse->getAttribute('tasa_entrega') === 50.0,
    (string) $envioTrasAcuse->getAttribute('tasa_entrega')
);

$desconocido = $app->handle(Request::create('POST', '/api/webhooks/twilio/sms', [], ['MessageSid' => 'SM-no-existe', 'MessageStatus' => 'sent'], [
    'Accept' => 'application/json',
    'X-Twilio-Signature' => base64_encode(hash_hmac('sha1', 'http://localhost:8000/api/webhooks/twilio/smsMessageSidSM-no-existeMessageStatussent', 'token-de-prueba-twilio', true)),
]));
comprobar('un SID desconocido da 404', $desconocido->status() === 404, (string) $desconocido->status());

// --- SES, sin firma valida: no hay certificado que descargar ---
$ses = $app->handle(Request::create('POST', '/api/webhooks/ses/events', [], [
    'Type' => 'Notification',
    'Message' => json_encode(['eventType' => 'Open', 'mail' => ['messageId' => 'ses-0000001']]),
], ['Accept' => 'application/json']));
comprobar('el webhook de SES falla cerrado sin firma SNS', $ses->status() === 403, (string) $ses->status());

// --- WhatsApp ---
$verificacionMala = $app->handle(Request::create('GET', '/api/webhooks/whatsapp/events', [
    'hub_mode' => 'subscribe', 'hub_verify_token' => 'token-equivocado', 'hub_challenge' => '12345',
], [], []));
comprobar('la verificacion de WhatsApp rechaza un token equivocado', $verificacionMala->status() === 403);

$verificacion = $app->handle(Request::create('GET', '/api/webhooks/whatsapp/events', [
    'hub_mode' => 'subscribe', 'hub_verify_token' => 'token-de-verificacion', 'hub_challenge' => '12345',
], [], []));
comprobar('la verificacion de WhatsApp devuelve el reto en texto plano', $verificacion->status() === 200 && $verificacion->content() === '12345', $verificacion->content());

$tercerMensaje = Mensaje::find($idIndividual);
$tercerMensaje->update(['proveedor' => 'whatsapp', 'mensaje_id_externo' => 'wamid.ABC123', 'estado' => 'enviado', 'canal' => 'whatsapp']);

$cuerpoWhatsApp = [
    'entry' => [[
        'changes' => [[
            'value' => [
                'statuses' => [[
                    'id' => 'wamid.ABC123',
                    'status' => 'read',
                    'timestamp' => '1790000000',
                ]],
            ],
        ]],
    ]],
];

$waSinFirma = $app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $cuerpoWhatsApp, $json));
comprobar('el webhook de WhatsApp rechaza una peticion sin firma', $waSinFirma->status() === 403);

$firmaWa = 'sha256=' . hash_hmac('sha256', (string) json_encode($cuerpoWhatsApp), 'secreto-de-prueba-whatsapp');

$wa = $app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $cuerpoWhatsApp, $json + ['X-Hub-Signature-256' => $firmaWa]));
comprobar('el webhook de WhatsApp acepta la firma correcta', $wa->status() === 200, $wa->content());

$tercerMensaje->refresh();
comprobar(
    'la lectura en WhatsApp sella la fecha de apertura',
    $tercerMensaje->getAttribute('fecha_apertura') !== null,
    json_encode($tercerMensaje->getAttribute('fecha_apertura'))
);
comprobar(
    'la lectura NO sobrescribe el estado de entrega (el ENUM no admite "abierto")',
    (string) $tercerMensaje->getAttribute('estado') === 'enviado',
    (string) $tercerMensaje->getAttribute('estado')
);
comprobar(
    'la apertura suma al contador',
    (int) $tercerMensaje->getAttribute('numero_aperturas') === 1,
    (string) $tercerMensaje->getAttribute('numero_aperturas')
);

// Segunda lectura: sube el contador pero no mueve la fecha.
$fechaPrimeraApertura = $tercerMensaje->getAttribute('fecha_apertura');
$app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $cuerpoWhatsApp, $json + ['X-Hub-Signature-256' => $firmaWa]));
$tercerMensaje->refresh();

comprobar(
    'la segunda lectura solo suma al contador',
    (int) $tercerMensaje->getAttribute('numero_aperturas') === 2
        && $tercerMensaje->getAttribute('fecha_apertura')->format('Y-m-d H:i:s') === $fechaPrimeraApertura->format('Y-m-d H:i:s'),
    (string) $tercerMensaje->getAttribute('numero_aperturas')
);

echo "=== 7. Estadisticas y cierre del envio ===\n";

$stats = $app->handle(Request::create('GET', '/api/comunicacion/campanas/' . $idEnvio . '/estadisticas', [], [], $cabA));
$se = $stats->decoded()['data'] ?? [];

comprobar('estadisticas del envio responde 200', $stats->status() === 200, $stats->content());
comprobar('estadisticas: destinatarios y entregados', ($se['envio']['total_destinatarios'] ?? null) === 2 && ($se['envio']['total_entregados'] ?? null) === 1);
comprobar('estadisticas: tasa de entrega', (float) ($se['envio']['tasa_entrega'] ?? -1) === 50.0, json_encode($se['envio'] ?? null));
comprobar(
    'estadisticas: la tasa de clicks se calcula y no sale nula',
    array_key_exists('tasa_clicks', $se['engagement'] ?? []) && $se['engagement']['tasa_clicks'] !== null,
    json_encode($se['engagement'] ?? null)
);

// Se cierra el envio: el segundo mensaje falla.
$segundoMensaje->update(['proveedor' => 'twilio', 'mensaje_id_externo' => 'SM-fallido']);
$cuerpoFallo = ['MessageSid' => 'SM-fallido', 'MessageStatus' => 'failed', 'ErrorMessage' => 'Numero no existe'];
$ordenadosFallo = $cuerpoFallo;
ksort($ordenadosFallo);
$cadenaFallo = 'http://localhost:8000/api/webhooks/twilio/sms';
foreach ($ordenadosFallo as $k => $v) {
    $cadenaFallo .= $k . $v;
}

$fallo = $app->handle(Request::create('POST', '/api/webhooks/twilio/sms', [], $cuerpoFallo, [
    'Accept' => 'application/json',
    'X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $cadenaFallo, 'token-de-prueba-twilio', true)),
]));
comprobar('el acuse de fallo se acepta', $fallo->status() === 200, $fallo->content());

$segundoMensaje->refresh();
comprobar('el mensaje queda fallido con su motivo', (string) $segundoMensaje->getAttribute('estado') === 'fallido'
    && (string) $segundoMensaje->getAttribute('error_mensaje') === 'Numero no existe');

$envioCerrado = CampanaComunicacion::find($idEnvio);
comprobar(
    'con todos los mensajes resueltos el envio se cierra como completada',
    (string) $envioCerrado->getAttribute('estado') === 'completada',
    (string) $envioCerrado->getAttribute('estado')
);
comprobar(
    'y se sella fecha_fin_envio, la columna real (no "fecha_completada")',
    $envioCerrado->getAttribute('fecha_fin_envio') !== null,
    json_encode($envioCerrado->getAttribute('fecha_fin_envio'))
);

$relanzarCompletada = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $idEnvio . '/enviar', [], [], $cabA));
comprobar(
    'un envio ya completado no se puede relanzar',
    $relanzarCompletada->status() === 409,
    (string) $relanzarCompletada->status()
);

echo "=== 8. Borrado logico de plantillas ===\n";

$borrar = $app->handle(Request::create('DELETE', '/api/comunicacion/templates/' . $idPlantillaSms, [], [], $cabA));
comprobar('borrar plantilla responde 200', $borrar->status() === 200, $borrar->content());
comprobar('la plantilla borrada ya no se lista', count($app->handle(Request::create('GET', '/api/comunicacion/templates', ['campana_id' => $idA], [], $cabA))->decoded()['data'] ?? []) === 1);
comprobar('la plantilla borrada da 404', $app->handle(Request::create('GET', '/api/comunicacion/templates/' . $idPlantillaSms, [], [], $cabA))->status() === 404);

$envioConPlantilla = CampanaComunicacion::find($idEnvio);
comprobar(
    'el borrado es logico: los envios conservan su template_id',
    (int) $envioConPlantilla->getAttribute('template_id') === $idPlantilla,
    json_encode($envioConPlantilla->getAttribute('template_id'))
);

$verAjena = $app->handle(Request::create('GET', '/api/comunicacion/campanas/' . $idEnvio, [], [], $cabB));
comprobar('ver un envio de otra campana da 403', $verAjena->status() === 403);

$superEntra = $app->handle(Request::create('GET', '/api/comunicacion/campanas', ['campana_id' => $idA], [], $cabSuper));
comprobar('el super_admin entra a cualquier campana', $superEntra->status() === 200);

echo "=== 9. Ley 1581: solo se escribe a quien autorizo ===\n";

// Tres titulares nuevos: autorizado, con baja, y uno creado sin indicar nada
// (la columna arranca en 0: sin autorizacion previa no hay envio).
$autorizado = crearVotante($idA, '9009009001', 'Autorizada', ['telefono' => '3001230001', 'acepta_comunicaciones' => 1]);
$conBaja = crearVotante($idA, '9009009002', 'ConBaja', ['telefono' => '3001230002', 'acepta_comunicaciones' => 0]);
$sinDato = Votante::create([
    'campana_id' => $idA, 'documento' => '9009009003', 'tipo_documento' => 'CC',
    'primer_nombre' => 'SinDato', 'primer_apellido' => 'Perez', 'estado' => 'activo', 'telefono' => '3001230003',
]);
$sinDato = Votante::find((int) $sinDato->getKey());

comprobar('un votante creado sin indicar consentimiento arranca sin autorizacion', (int) $sinDato->getAttribute('acepta_comunicaciones') === 0);

$segLey = Segmento::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Prueba Ley 1581', 'es_dinamico' => false, 'total_votantes' => 0,
]);
$segLey->votantes()->attach([$autorizado->getKey(), $conBaja->getKey(), $sinDato->getKey()]);

$envioLey = CampanaComunicacion::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(), 'segmento_id' => $segLey->getKey(),
    'nombre' => 'Envio Ley 1581', 'canal' => 'sms', 'contenido' => 'Hola {{nombre}}',
    'audiencia_tipo' => 'segmento', 'estado' => 'borrador',
]);

$servicio = new \App\Services\ComunicacionService();
comprobar('la audiencia excluye a quien tiene 0', $servicio->audiencia($envioLey)->count() === 1);
comprobar('cuenta los excluidos por falta de autorizacion', $servicio->contarExcluidosPorAutorizacion($envioLey) === 2);

$enviarLey = $app->handle(Request::create('POST', '/api/comunicacion/campanas/' . $envioLey->getKey() . '/enviar', [], [], $cabA));
comprobar('el envio responde 200', $enviarLey->status() === 200, $enviarLey->content());
comprobar('solo se crea el mensaje del autorizado', Mensaje::where('mensajes.campana_comunicacion_id', '=', $envioLey->getKey())->count() === 1);
comprobar('el resultado informa cuantos se excluyeron', ($enviarLey->decoded()['data']['excluidos_sin_autorizacion'] ?? null) === 2, $enviarLey->content());
comprobar('el mensaje del resultado lo explica', str_contains((string) ($enviarLey->decoded()['message'] ?? ''), '2 votante(s) se excluyeron'));

$individualSin = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/individual', [], [
    'campana_id' => $idA, 'votante_id' => $conBaja->getKey(), 'canal' => 'sms', 'contenido' => 'Hola',
], $cabA));
comprobar('el mensaje individual a quien no autorizo da 422', $individualSin->status() === 422, (string) $individualSin->status() . ' ' . $individualSin->content());

$individualOk = $app->handle(Request::create('POST', '/api/comunicacion/mensajes/individual', [], [
    'campana_id' => $idA, 'votante_id' => $autorizado->getKey(), 'canal' => 'sms', 'contenido' => 'Hola',
], $cabA));
comprobar('el mensaje individual a quien si autorizo se encola', $individualOk->status() === 201, (string) $individualOk->status() . ' ' . $individualOk->content());

// El proceso trabajador vuelve a comprobar al salir: una baja entre el
// encolado y el envio frena el mensaje.
$pendiente = Mensaje::create([
    'campana_comunicacion_id' => null, 'votante_id' => $conBaja->getKey(), 'canal' => 'sms',
    'destinatario' => '3001230002', 'contenido' => 'Hola', 'estado' => 'pendiente',
]);
$entregado = (new \App\Services\MensajeriaService())->entregar($pendiente);
$pendiente->refresh();
comprobar(
    'el trabajador no entrega a quien dejo de estar autorizado',
    $entregado === false && (string) $pendiente->getAttribute('estado') === 'fallido'
        && str_contains((string) $pendiente->getAttribute('error_mensaje'), 'Ley 1581'),
    (string) $pendiente->getAttribute('estado')
);

// --- Baja por palabra clave (WhatsApp) ---
$servicioConsent = new \App\Services\ConsentimientoService();
comprobar(
    'reconoce STOP, baja y NO como peticion de baja',
    $servicioConsent->esPeticionDeBaja('STOP') && $servicioConsent->esPeticionDeBaja(' Baja. ') && $servicioConsent->esPeticionDeBaja('no'),
);
comprobar('no toma una frase cualquiera por una baja', !$servicioConsent->esPeticionDeBaja('no puedo ir manana') && !$servicioConsent->esPeticionDeBaja('Hola'));

$entranteWa = static function (string $de, string $texto): array {
    return ['object' => 'whatsapp_business_account', 'entry' => [[
        'changes' => [['value' => ['messages' => [['id' => 'wamid.IN' . $de, 'from' => $de, 'text' => ['body' => $texto]]]]]],
    ]]];
};

$otro = crearVotante($idA, '9009009004', 'Otro', ['telefono' => '3001230004', 'acepta_comunicaciones' => 1]);

$holaWa = $entranteWa('573001230004', 'Hola, gracias');
$app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $holaWa, $json + [
    'X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', (string) json_encode($holaWa), 'secreto-de-prueba-whatsapp'),
]));
comprobar('un mensaje normal no revoca la autorizacion', (int) Votante::find($otro->getKey())->getAttribute('acepta_comunicaciones') === 1);

$stopWa = $entranteWa('573001230004', 'STOP');
$bajaWa = $app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $stopWa, $json + [
    'X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', (string) json_encode($stopWa), 'secreto-de-prueba-whatsapp'),
]));
$otro = Votante::find($otro->getKey());
comprobar('STOP por WhatsApp responde 200', $bajaWa->status() === 200, $bajaWa->content());
comprobar('STOP por WhatsApp deja acepta_comunicaciones en 0', (int) $otro->getAttribute('acepta_comunicaciones') === 0);
comprobar('la baja registra fecha y medio', $otro->getAttribute('consentimiento_revocado_fecha') !== null
    && (string) $otro->getAttribute('consentimiento_revocado_medio') === 'whatsapp');

// --- Baja por SMS entrante (Twilio) ---
$otroSms = crearVotante($idA, '9009009005', 'OtroSms', ['celular' => '3001230005', 'acepta_comunicaciones' => 1]);
$cuerpoSms = ['From' => '+573001230005', 'Body' => 'Baja'];
$ordSms = $cuerpoSms;
ksort($ordSms);
$cadSms = 'http://localhost:8000/api/webhooks/twilio/entrante';
foreach ($ordSms as $k => $v) {
    $cadSms .= $k . $v;
}
$smsBaja = $app->handle(Request::create('POST', '/api/webhooks/twilio/entrante', [], $cuerpoSms, [
    'Accept' => 'application/json',
    'X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $cadSms, 'token-de-prueba-twilio', true)),
]));
$otroSms = Votante::find($otroSms->getKey());
comprobar('BAJA por SMS entrante responde 200', $smsBaja->status() === 200, $smsBaja->content());
comprobar('BAJA por SMS revoca con medio sms', (int) $otroSms->getAttribute('acepta_comunicaciones') === 0
    && (string) $otroSms->getAttribute('consentimiento_revocado_medio') === 'sms');

$smsSinFirma = $app->handle(Request::create('POST', '/api/webhooks/twilio/entrante', [], $cuerpoSms, ['Accept' => 'application/json']));
comprobar('el SMS entrante sin firma se rechaza', $smsSinFirma->status() === 403);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
