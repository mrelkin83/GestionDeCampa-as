<?php

declare(strict_types=1);

/**
 * Prueba de la interfaz web: entrada por sesion, token de formulario,
 * navegacion de las paginas y los formularios que escriben.
 *
 * La sesion de PHP no existe en consola, asi que se sustituye por el
 * arreglo global $_SESSION, que es exactamente lo que Session usa.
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
use App\Core\Hash;
use App\Core\Request;
use App\Core\Session;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Donante;
use App\Models\Evento;
use App\Models\Municipio;
use App\Models\Role;
use App\Models\Segmento;
use App\Models\TopeLegal;
use App\Models\User;
use App\Models\Votante;

$app = App::boot($base);
$db = Database::connection();

$_SESSION = [];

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
// Datos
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

$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);

$campana = Campana::create([
    'nombre' => 'Campana A', 'slug' => 'campana-a', 'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata Uno', 'estado' => 'activa',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $mpio->getKey(),
    'tope_gastos' => 100000000,
]);
$campanaAjena = Campana::create([
    'nombre' => 'Campana B', 'slug' => 'campana-b', 'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidato Dos', 'estado' => 'activa',
]);

TopeLegal::create([
    'campana_id' => $campana->getKey(), 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal',
    'ano_eleccion' => 2027, 'tope_gastos' => 100000000, 'tope_donaciones_individuales' => 20000000,
]);

$rolAdmin = Role::where('name', 'admin_campana')->first();
$rolCoord = Role::where('name', 'coordinador')->first();

function crearUsuario(Role $rol, string $correo, string $doc, bool $activo = true): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre', 'last_name' => 'Apellido',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => $rol->getKey(), 'is_active' => $activo,
    ]);
}

$admin = crearUsuario($rolAdmin, 'admin@plataforma.test', '1111111111');
$coord = crearUsuario($rolCoord, 'coord@plataforma.test', '2222222222');
$inactivo = crearUsuario($rolAdmin, 'inactivo@plataforma.test', '3333333333', false);

$admin->campanas()->attach($campana->getKey(), ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$coord->campanas()->attach($campana->getKey(), ['role_id' => $rolCoord->getKey(), 'is_active' => 1]);
$inactivo->campanas()->attach($campana->getKey(), ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);

$votanteAjeno = Votante::create([
    'campana_id' => $campanaAjena->getKey(), 'documento' => '9009009009', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Ajeno', 'primer_apellido' => 'Perez', 'estado' => 'activo',
]);

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];

/** Entra como el usuario dado, dejando la sesion lista. */
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};

echo "=== 1. Entrada y sesion ===\n";

$_SESSION = [];
$protegida = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('sin sesion el tablero redirige a la entrada', $protegida->status() === 302
    && ($protegida->headers()['Location'] ?? '') === '/login', (string) $protegida->status());

$loginVista = $app->handle(Request::create('GET', '/login', [], [], $html));
comprobar('la pantalla de entrada responde 200', $loginVista->status() === 200, (string) $loginVista->status());
comprobar('trae el formulario con su token', str_contains($loginVista->content(), 'name="_token"'));
comprobar('la pagina viene en HTML', str_contains($loginVista->headers()['Content-Type'] ?? '', 'text/html'));

$token = Session::token();

$sinToken = $app->handle(Request::create('POST', '/login', [], [
    'email' => 'admin@plataforma.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('un formulario sin token no pasa', $sinToken->status() === 302 && Session::usuarioId() === null,
    json_encode(Session::usuarioId()));

$claveMala = $app->handle(Request::create('POST', '/login', [], [
    '_token' => $token, 'email' => 'admin@plataforma.test', 'password' => 'ClaveEquivocada1',
], $form));
comprobar('una clave incorrecta no abre sesion', Session::usuarioId() === null, json_encode(Session::usuarioId()));

$correoQueNoExiste = $app->handle(Request::create('POST', '/login', [], [
    '_token' => Session::token(), 'email' => 'nadie@plataforma.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('un correo inexistente tampoco', Session::usuarioId() === null);

$desactivado = $app->handle(Request::create('POST', '/login', [], [
    '_token' => Session::token(), 'email' => 'inactivo@plataforma.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('un usuario desactivado no entra', Session::usuarioId() === null);

// El limite de la puerta de entrada: cinco intentos por minuto.
$bloqueado = null;

for ($intento = 0; $intento < 6; ++$intento) {
    $bloqueado = $app->handle(Request::create('POST', '/login', [], [
        '_token' => Session::token(),
        'email' => 'admin@plataforma.test',
        'password' => 'ClaveEquivocada1',
    ], $form));
}

comprobar(
    'pasados cinco intentos en un minuto la entrada se bloquea',
    $bloqueado->status() === 429,
    (string) $bloqueado->status()
);

// Se limpia el contador para seguir probando el resto de la interfaz.
foreach (glob($base . '/storage/cache/throttle/*') ?: [] as $archivo) {
    @unlink($archivo);
}

$entrada = $app->handle(Request::create('POST', '/login', [], [
    '_token' => Session::token(), 'email' => 'admin@plataforma.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('con las credenciales correctas se abre sesion', Session::usuarioId() === (int) $admin->getKey(),
    json_encode(Session::usuarioId()));
comprobar('y redirige al tablero', ($entrada->headers()['Location'] ?? '') === '/dashboard');

$admin->refresh();
comprobar('se registra la ultima entrada', $admin->getAttribute('last_login_at') !== null);

echo "=== 2. Tablero y navegacion ===\n";

$entrar($admin);

$tablero = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('el tablero responde 200', $tablero->status() === 200, (string) $tablero->status());
comprobar('trae la barra lateral con el menu', str_contains($tablero->content(), 'Plataforma Electoral')
    && str_contains($tablero->content(), 'href="/votantes"'));
comprobar('nombra la campana activa', str_contains($tablero->content(), 'Campana A'));
comprobar('enlaza la hoja de estilos compilada', str_contains($tablero->content(), '/assets/css/app.css'));

$paginas = [
    '/votantes' => 'Votantes',
    '/votantes/nuevo' => 'Nuevo votante',
    '/segmentos' => 'Segmentos',
    '/segmentos/nuevo' => 'Nuevo segmento',
    '/eventos' => 'Eventos',
    '/eventos/nuevo' => 'Nuevo evento',
    '/comunicacion/templates' => 'Plantillas',
    '/comunicacion/campanas' => 'Envios',
    '/comunicacion/mensajes' => 'Mensajes',
    '/donantes' => 'Donantes',
    '/donaciones' => 'Donaciones',
    '/gastos' => 'Gastos',
    '/analytics' => 'Analitica',
    '/analytics/votantes' => 'Analitica',
    '/analytics/financiero' => 'Analitica',
    '/analytics/reportes' => 'Reportes',
    '/dia-d' => 'Dia D',
    '/perfil' => 'Mi perfil',
    '/configuracion' => 'Configuracion',
];

$fallos = [];

foreach ($paginas as $ruta => $esperado) {
    $respuesta = $app->handle(Request::create('GET', $ruta, [], [], $html));

    if ($respuesta->status() !== 200 || !str_contains($respuesta->content(), $esperado)) {
        $fallos[] = $ruta . ' (' . $respuesta->status() . ')';
    }
}

comprobar(
    'las 19 paginas de la aplicacion responden 200 con su titulo',
    $fallos === [],
    implode(', ', $fallos)
);

$inexistente = $app->handle(Request::create('GET', '/no-existe-esta-pagina', [], [], $html));
comprobar('una direccion desconocida da 404 con su pagina', $inexistente->status() === 404
    && str_contains($inexistente->content(), 'Esa pagina no existe'), (string) $inexistente->status());

echo "=== 3. Votantes ===\n";

$crear = $app->handle(Request::create('POST', '/votantes', [], [
    '_token' => Session::token(),
    'documento' => '1001001001', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Ana', 'primer_apellido' => 'Gomez',
    'celular' => '3001112233', 'municipio_id' => $mpio->getKey(),
    'intencion_voto' => 'a_favor',
    'consentimiento_sensibles' => '1',
], $form));

$votante = Votante::where('votantes.documento', '=', '1001001001')->first();

comprobar('crear votante redirige a su ficha', $crear->status() === 302
    && str_starts_with((string) ($crear->headers()['Location'] ?? ''), '/votantes/'), (string) $crear->status());
comprobar('el votante queda en la campana activa', $votante !== null
    && (int) $votante->getAttribute('campana_id') === (int) $campana->getKey());

$idVotante = (int) $votante->getKey();

// Ley 1581: sin autorizacion de datos sensibles no se guarda la intencion de voto.
$sinSens = $app->handle(Request::create('POST', '/votantes', [], [
    '_token' => Session::token(),
    'documento' => '1001001099', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Sin', 'primer_apellido' => 'Permiso', 'intencion_voto' => 'a_favor',
], $form));
comprobar('la web no guarda intencion_voto sin consentimiento sensible', Votante::where('votantes.documento', '=', '1001001099')->first() === null
    && $sinSens->status() === 302);

$ficha = $app->handle(Request::create('GET', '/votantes/' . $idVotante, [], [], $html));
comprobar('la ficha del votante responde 200', $ficha->status() === 200);
comprobar('muestra su nombre completo', str_contains($ficha->content(), 'Ana Gomez'));

$sinNombre = $app->handle(Request::create('POST', '/votantes', [], [
    '_token' => Session::token(), 'documento' => '1001001002', 'tipo_documento' => 'CC',
], $form));
comprobar('un formulario incompleto vuelve al formulario', $sinNombre->status() === 302
    && ($sinNombre->headers()['Location'] ?? '') === '/votantes/nuevo');

$formConErrores = $app->handle(Request::create('GET', '/votantes/nuevo', [], [], $html));
comprobar(
    'el formulario repuebla lo escrito y muestra el error',
    str_contains($formConErrores->content(), '1001001002')
        && str_contains($formConErrores->content(), 'obligatorio'),
    'no se repoblo'
);

$repetido = $app->handle(Request::create('POST', '/votantes', [], [
    '_token' => Session::token(), 'documento' => '1001001001', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Otra', 'primer_apellido' => 'Persona',
], $form));
comprobar('un documento repetido en la campana se rechaza', Votante::where('votantes.documento', '=', '1001001001')->count() === 1);

$editar = $app->handle(Request::create('POST', '/votantes/' . $idVotante, [], [
    '_token' => Session::token(),
    'primer_nombre' => 'Ana Maria', 'primer_apellido' => 'Gomez',
    'documento' => '0000000000',
], $form));
$votante->refresh();
comprobar('editar guarda el nombre nuevo', (string) $votante->getAttribute('primer_nombre') === 'Ana Maria');
comprobar('editar no cambia el documento', (string) $votante->getAttribute('documento') === '1001001001');

$contacto = $app->handle(Request::create('POST', '/votantes/' . $idVotante . '/contacto', [], [
    '_token' => Session::token(), 'tipo' => 'llamada', 'resultado' => 'exitoso', 'notas' => 'Acepta visita',
], $form));
$votante->refresh();
comprobar('registrar contacto sube el contador', (int) $votante->getAttribute('numero_contactos') === 1,
    (string) $votante->getAttribute('numero_contactos'));
comprobar('y sella la fecha del ultimo contacto', $votante->getAttribute('ultimo_contacto') !== null);

$ajeno = $app->handle(Request::create('GET', '/votantes/' . $votanteAjeno->getKey(), [], [], $html));
comprobar('un votante de otra campana no es accesible', $ajeno->status() === 302
    && ($ajeno->headers()['Location'] ?? '') === '/votantes', (string) $ajeno->status());

echo "=== 4. Segmentos, eventos y comunicacion ===\n";

$app->handle(Request::create('POST', '/segmentos', [], [
    '_token' => Session::token(), 'nombre' => 'A favor', 'tipo' => 'dinamico', 'intencion_voto' => 'a_favor',
], $form));

$segmento = Segmento::where('segmentos.nombre', '=', 'A favor')->first();
comprobar('el segmento dinamico se crea', $segmento !== null);
comprobar('y se calcula con su criterio', $segmento !== null
    && (int) $segmento->getAttribute('total_votantes') === 1, (string) $segmento?->getAttribute('total_votantes'));

$sinCriterio = $app->handle(Request::create('POST', '/segmentos', [], [
    '_token' => Session::token(), 'nombre' => 'Vacio', 'tipo' => 'dinamico',
], $form));
comprobar('un dinamico sin criterios se rechaza', Segmento::where('segmentos.nombre', '=', 'Vacio')->count() === 0);

$app->handle(Request::create('POST', '/eventos', [], [
    '_token' => Session::token(), 'nombre' => 'Mitin de barrio', 'tipo' => 'mitin',
    'fecha_inicio' => '2027-09-01 18:00:00', 'meta_asistentes' => '100',
], $form));

$evento = Evento::where('eventos.nombre', '=', 'Mitin de barrio')->first();
comprobar('el evento se crea en planificado', $evento !== null
    && (string) $evento->getAttribute('estado') === 'planificado');
comprobar('con su token de QR ya generado', $evento !== null
    && strlen((string) $evento->getAttribute('qr_code_token')) === 32);

$app->handle(Request::create('POST', '/eventos/' . $evento->getKey() . '/confirmar', [], [
    '_token' => Session::token(), 'votante_id' => (string) $idVotante, 'medio_confirmacion' => 'llamada',
], $form));
$evento->refresh();
comprobar('confirmar asistencia sube el contador del evento',
    (int) $evento->getAttribute('total_confirmados') === 1, (string) $evento->getAttribute('total_confirmados'));

$app->handle(Request::create('POST', '/eventos/' . $evento->getKey() . '/confirmar', [], [
    '_token' => Session::token(), 'votante_id' => (string) $votanteAjeno->getKey(),
], $form));
$evento->refresh();
comprobar('no se confirma a un votante de otra campana',
    (int) $evento->getAttribute('total_confirmados') === 1);

$app->handle(Request::create('POST', '/comunicacion/templates', [], [
    '_token' => Session::token(), 'nombre' => 'Invitacion', 'canal' => 'sms',
    'contenido' => 'Hola {{nombre}}, te esperamos.',
], $form));
comprobar('la plantilla se crea activa',
    \App\Models\ComunicacionTemplate::where('templates_comunicacion.nombre', '=', 'Invitacion')->count() === 1);

$correoSinAsunto = $app->handle(Request::create('POST', '/comunicacion/templates', [], [
    '_token' => Session::token(), 'nombre' => 'Sin asunto', 'canal' => 'email', 'contenido' => 'Hola',
], $form));
comprobar('una plantilla de correo sin asunto se rechaza',
    \App\Models\ComunicacionTemplate::where('templates_comunicacion.nombre', '=', 'Sin asunto')->count() === 0);

echo "=== 5. Finanzas y permisos de direccion ===\n";

$app->handle(Request::create('POST', '/donantes', [], [
    '_token' => Session::token(), 'tipo' => 'persona_natural', 'documento' => '9001001001',
    'tipo_documento' => 'CC', 'nombres' => 'Marta', 'apellidos' => 'Ruiz',
], $form));

$donante = Donante::where('donantes.documento', '=', '9001001001')->first();
comprobar('el donante se crea valido', $donante !== null && (bool) $donante->getAttribute('es_valido') === true);

$app->handle(Request::create('POST', '/donaciones', [], [
    '_token' => Session::token(), 'donante_id' => (string) $donante->getKey(),
    'monto' => '5000000', 'tipo' => 'transferencia', 'fecha_donacion' => '2027-02-01',
], $form));

$donacion = \App\Models\Donacion::where('donaciones.donante_id', '=', $donante->getKey())->first();
comprobar('la donacion nace pendiente', $donacion !== null && (string) $donacion->getAttribute('estado') === 'pendiente');

$app->handle(Request::create('POST', '/donaciones/' . $donacion->getKey() . '/resolver', [], [
    '_token' => Session::token(), 'accion' => 'confirmar', 'numero_comprobante' => 'TRF-001',
], $form));
$donacion->refresh();
comprobar('la direccion puede confirmarla', (string) $donacion->getAttribute('estado') === 'confirmada');

$tope = TopeLegal::deCampana((int) $campana->getKey());
comprobar('al confirmar se recalcula el tope legal',
    (float) $tope->getAttribute('total_donaciones_actual') === 5000000.0,
    (string) $tope->getAttribute('total_donaciones_actual'));

$app->handle(Request::create('POST', '/gastos', [], [
    '_token' => Session::token(), 'categoria' => 'publicidad', 'descripcion' => 'Vallas',
    'monto' => '2000000', 'fecha_gasto' => '2027-02-10',
], $form));

$gasto = \App\Models\Gasto::where('gastos.descripcion', '=', 'Vallas')->first();
comprobar('el gasto nace pendiente', $gasto !== null && (string) $gasto->getAttribute('estado') === 'pendiente');

// El coordinador no es direccion de campana.
$entrar($coord);

$app->handle(Request::create('POST', '/gastos/' . $gasto->getKey() . '/resolver', [], [
    '_token' => Session::token(), 'accion' => 'aprobar',
], $form));
$gasto->refresh();
comprobar('un coordinador no puede aprobar gastos',
    (string) $gasto->getAttribute('estado') === 'pendiente', (string) $gasto->getAttribute('estado'));

$entrar($admin);

$app->handle(Request::create('POST', '/gastos/' . $gasto->getKey() . '/resolver', [], [
    '_token' => Session::token(), 'accion' => 'aprobar',
], $form));
$gasto->refresh();
comprobar('la direccion si puede', (string) $gasto->getAttribute('estado') === 'aprobado');
comprobar('y queda registrado quien aprobo',
    (int) $gasto->getAttribute('aprobado_por_id') === (int) $admin->getKey());

echo "=== 6. Reportes y salida ===\n";

$app->handle(Request::create('POST', '/analytics/reportes', [], [
    '_token' => Session::token(), 'nombre' => 'Informe de prueba', 'tipo' => 'general', 'formato' => 'csv',
], $form));

$reporte = \App\Models\Reporte::where('reportes.nombre', '=', 'Informe de prueba')->first();
comprobar('el reporte se genera en el momento', $reporte !== null
    && (string) $reporte->getAttribute('estado') === 'completado',
    (string) $reporte?->getAttribute('mensaje_error'));

$descarga = $app->handle(Request::create('GET', '/analytics/reportes/' . $reporte->getKey() . '/descargar', [], [], $html));
comprobar('y se descarga desde la interfaz', $descarga->status() === 200
    && str_contains($descarga->content(), 'Informe de prueba'), (string) $descarga->status());

$salir = $app->handle(Request::create('POST', '/logout', [], ['_token' => Session::token()], $form));
comprobar('salir cierra la sesion', Session::usuarioId() === null, json_encode(Session::usuarioId()));
comprobar('y devuelve a la entrada', ($salir->headers()['Location'] ?? '') === '/login');

echo "=== 7. PWA de testigos ===\n";

$_SESSION = [];

$pantallas = ['/testigos', '/testigos/acta', '/testigos/pendientes', '/testigos/perfil'];
$fallosPwa = [];

foreach ($pantallas as $ruta) {
    $respuesta = $app->handle(Request::create('GET', $ruta, [], [], $html));

    if ($respuesta->status() !== 200 || !str_contains($respuesta->content(), 'testigos.js')) {
        $fallosPwa[] = $ruta . ' (' . $respuesta->status() . ')';
    }
}

comprobar('las cuatro pantallas de la PWA responden sin sesion de navegador', $fallosPwa === [],
    implode(', ', $fallosPwa));

$manifiesto = $app->handle(Request::create('GET', '/testigos/manifest.webmanifest', [], [], $html));
$m = $manifiesto->decoded();

comprobar('el manifiesto se sirve con su tipo propio',
    str_contains($manifiesto->headers()['Content-Type'] ?? '', 'application/manifest+json'));
comprobar('declara alcance e inicio en /testigos/', ($m['scope'] ?? null) === '/testigos/'
    && ($m['start_url'] ?? null) === '/testigos/', json_encode($m['scope'] ?? null));
comprobar('es instalable: display standalone y ocho iconos', ($m['display'] ?? null) === 'standalone'
    && count($m['icons'] ?? []) === 8, json_encode(count($m['icons'] ?? [])));

$iconosEnDisco = glob($base . '/assets/icons/icon-*.png') ?: [];
comprobar('los iconos existen en disco', count($iconosEnDisco) === 8, (string) count($iconosEnDisco));

$sw = $app->handle(Request::create('GET', '/testigos/sw.js', [], [], $html));
comprobar('el trabajador de servicio se sirve como JavaScript',
    str_contains($sw->headers()['Content-Type'] ?? '', 'javascript'));
comprobar('con alcance /testigos/ y sin cache',
    ($sw->headers()['Service-Worker-Allowed'] ?? '') === '/testigos/'
    && str_contains($sw->headers()['Cache-Control'] ?? '', 'no-store'));
comprobar('la version del cache se sustituye en el script',
    !str_contains($sw->content(), '__VERSION__') && str_contains($sw->content(), 'testigos-'));
comprobar('la API nunca se cachea en el trabajador de servicio',
    str_contains($sw->content(), "indexOf('/api/')"));

$mesasSinToken = $app->handle(Request::create('GET', '/testigos/mis-mesas', [], [], $html));
comprobar('mis-mesas exige token portador', $mesasSinToken->status() === 401,
    (string) $mesasSinToken->status());

// El testigo ve solo las mesas que tiene asignadas: una mesa concreta de un
// puesto y todas las de otro puesto (mesa_id NULL). No ve el resto de su
// zona ni lo asignado en una campana donde su vinculo esta inactivo.
$zona = \App\Models\ZonaElectoral::create([
    'codigo' => '25001001', 'municipio_id' => $mpio->getKey(),
    'tipo' => 'comuna', 'nombre' => 'Comuna 1', 'numero' => 1,
]);
$puesto = \App\Models\PuestoVotacion::create([
    'codigo' => 'PV-001', 'municipio_id' => $mpio->getKey(),
    'zona_electoral_id' => $zona->getKey(), 'nombre' => 'Colegio Nacional',
    'direccion' => 'Calle 1', 'numero_mesas' => 2,
]);
$puestoCompleto = \App\Models\PuestoVotacion::create([
    'codigo' => 'PV-002', 'municipio_id' => $mpio->getKey(),
    'zona_electoral_id' => $zona->getKey(), 'nombre' => 'Universidad Central',
    'direccion' => 'Calle 2', 'numero_mesas' => 2,
]);
$puestoOtraCampana = \App\Models\PuestoVotacion::create([
    'codigo' => 'PV-003', 'municipio_id' => $mpio->getKey(),
    'zona_electoral_id' => $zona->getKey(), 'nombre' => 'Coliseo',
    'direccion' => 'Calle 3', 'numero_mesas' => 1,
]);
$mesaAsignada = \App\Models\Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
\App\Models\Mesa::create(['numero' => '002', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
\App\Models\Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoCompleto->getKey(), 'votantes_habilitados' => 350]);
\App\Models\Mesa::create(['numero' => '002', 'puesto_votacion_id' => $puestoCompleto->getKey(), 'votantes_habilitados' => 350]);
$mesaOtraCampana = \App\Models\Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoOtraCampana->getKey(), 'votantes_habilitados' => 350]);

$rolTestigo = Role::where('name', 'testigo')->first();
$testigo = crearUsuario($rolTestigo, 'testigo@plataforma.test', '4444444444');
$testigo->campanas()->attach($campana->getKey(), [
    'role_id' => $rolTestigo->getKey(), 'is_active' => 1, 'zona_electoral_id' => $zona->getKey(),
]);
$testigo->campanas()->attach($campanaAjena->getKey(), [
    'role_id' => $rolTestigo->getKey(), 'is_active' => 0,
]);

\App\Models\TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => $mesaAsignada->getKey(),
]);
\App\Models\TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puestoCompleto->getKey(), 'mesa_id' => null,
]);
// Asignacion desactivada en la misma campana: no debe aparecer.
$mesaDesactivada = \App\Models\Mesa::create(['numero' => '003', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
\App\Models\TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => $mesaDesactivada->getKey(), 'is_active' => false,
]);
// Asignacion de otra campana en la que el vinculo del testigo esta inactivo.
\App\Models\TestigoAsignacion::asignar([
    'campana_id' => $campanaAjena->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puestoOtraCampana->getKey(), 'mesa_id' => $mesaOtraCampana->getKey(),
]);

$tokenTestigo = \App\Core\Auth::createToken($testigo, 'pwa');
$misMesas = $app->handle(Request::create('GET', '/testigos/mis-mesas', [], [], [
    'Accept' => 'application/json', 'Authorization' => 'Bearer ' . $tokenTestigo,
]));
$datosMesas = $misMesas->decoded()['data'] ?? [];

comprobar('con token, mis-mesas responde 200', $misMesas->status() === 200, $misMesas->content());
comprobar('trae la mesa concreta mas las dos del puesto completo, y ninguna mas',
    count($datosMesas) === 3, json_encode(count($datosMesas)));
comprobar('de un puesto asignado a una sola mesa no trae la otra',
    count(array_filter($datosMesas, static fn (array $m): bool => $m['puesto'] === 'Colegio Nacional')) === 1);
comprobar('no trae mesas de una asignacion desactivada',
    count(array_filter($datosMesas, static fn (array $m): bool => $m['numero'] === '003')) === 0);
comprobar('no trae mesas de una campana con vinculo inactivo',
    count(array_filter($datosMesas, static fn (array $m): bool => $m['puesto'] === 'Coliseo')) === 0);
comprobar('cada mesa viene con su puesto y municipio',
    ($datosMesas[0]['puesto'] ?? null) === 'Colegio Nacional' && ($datosMesas[0]['municipio'] ?? null) === 'Bogota D.C.');
comprobar('conserva las claves del JSON que consume la PWA y suma las de la llegada',
    array_keys($datosMesas[0] ?? []) === ['id', 'numero', 'puesto', 'puesto_id', 'direccion', 'municipio', 'cargos']
    || (array_diff(['id', 'numero', 'puesto', 'direccion', 'municipio', 'cargos'], array_keys($datosMesas[0] ?? [])) === []
        && isset($datosMesas[0]['puesto_id'])));

// Un testigo sin asignaciones no ve nada, aunque tenga zona.
$testigoLibre = crearUsuario($rolTestigo, 'libre@plataforma.test', '7777777777');
$testigoLibre->campanas()->attach($campana->getKey(), [
    'role_id' => $rolTestigo->getKey(), 'is_active' => 1, 'zona_electoral_id' => $zona->getKey(),
]);
$libre = $app->handle(Request::create('GET', '/testigos/mis-mesas', [], [], [
    'Accept' => 'application/json', 'Authorization' => 'Bearer ' . \App\Core\Auth::createToken($testigoLibre, 'pwa'),
]));
comprobar('un testigo sin asignaciones no ve mesas', ($libre->decoded()['data'] ?? null) === [],
    json_encode($libre->decoded()['data'] ?? null));
echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
