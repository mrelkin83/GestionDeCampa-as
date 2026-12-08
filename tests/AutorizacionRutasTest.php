<?php

declare(strict_types=1);

/**
 * Autorizacion por permiso en TODAS las rutas autenticadas (auditoria de seguridad C-1)
 * y las correcciones de datos del testigo (M-1).
 *
 *  1. El router se analiza: toda ruta autenticada tiene middleware permission/role o
 *     esta en una lista blanca explicita y justificada; las rutas publicas tambien.
 *  2. Matriz rol x endpoint: para cada ruta con permiso se llama con cada rol y se
 *     comprueba 403 / no 403 segun los permisos reales del rol.
 *  3. Intencion de negocio (tabla escrita a mano): el testigo no toca nada de gestion.
 *  4. Web: un testigo no entra al panel (302 a /testigos) y su login lo lleva a /testigos.
 *  5. Campanas: index/show no exponen configuracion sensible a quien no puede editar.
 *  6. M-1: un testigo solo ve sus propias actas, sin GPS ni dispositivo de otros.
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
use App\Core\Response;
use App\Core\Session;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\PrecountMetadata;
use App\Models\PrecountRecord;
use App\Models\Role;
use App\Models\User;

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
// Datos: una campana y un usuario por rol
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'llamadas', 'campanas_llamadas', 'guiones_llamada', 'bajas_comunicacion',
    'reportes', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'eventos_asistencia', 'eventos', 'donaciones', 'donantes', 'gastos', 'topes_legales',
    'segmento_votante', 'segmentos', 'contactos', 'votantes',
    'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana Auth', 'slug' => 'campana-auth', 'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'Candidato',
    'candidato_documento' => '123456789', 'tope_gastos' => 5000000, 'estado' => 'activa',
]);
$campanaId = (int) $campana->getKey();

$roles = ['super_admin', 'admin_campana', 'coordinador', 'operador_call_center', 'analista', 'testigo', 'juridico'];
$usuarios = [];
$cabeceras = [];
$n = 0;

foreach ($roles as $nombre) {
    $rol = Role::where('name', $nombre)->first();
    $usuario = User::create([
        'email' => $nombre . '@auth.test', 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'U', 'last_name' => $nombre, 'document_type' => 'CC',
        'document_number' => (string) (7000000000 + (++$n)), 'role_id' => $rol->getKey(), 'is_active' => true,
    ]);
    $usuario->campanas()->attach($campanaId, ['role_id' => $rol->getKey(), 'is_active' => 1]);
    $usuarios[$nombre] = User::with('role')->find($usuario->getKey());
    $cabeceras[$nombre] = ['Accept' => 'application/json', 'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . Auth::createToken($usuario, 'prueba')];
}

/** Respuesta de un usuario a una ruta de la API. */
$llamar = static function (string $rol, string $metodo, string $ruta, array $cuerpo = []) use ($app, &$cabeceras): Response {
    $esGet = $metodo === 'GET';

    return $app->handle(Request::create($metodo, $ruta, $esGet ? $cuerpo : [], $esGet ? [] : $cuerpo, $cabeceras[$rol]));
};

/** True si es el rechazo por falta de permiso (403 propio de la autorizacion). */
$esDenegada = static fn (Response $r): bool => $r->status() === 403
    && str_contains($r->content(), 'No tienes permiso para realizar esta accion');

$tiene = static function (User $u, array $permisos): bool {
    if ($u->hasRole('super_admin')) {
        return true;
    }

    foreach ($permisos as $p) {
        if ($u->hasPermission($p)) {
            return true;
        }
    }

    return false;
};

// ---------------------------------------------------------------------
echo "=== 1. Analisis del router: nada autenticado sin permiso ni lista blanca ===\n";
// ---------------------------------------------------------------------

/**
 * Rutas autenticadas SIN permission/role, cada una con su justificacion. Lo que no
 * este aqui y no lleve permission: o role: hace fallar la prueba.
 */
$listaBlancaAuth = [
    'GET /api/auth/me' => 'datos del propio usuario',
    'POST /api/auth/logout' => 'cierra la propia sesion',
    'PUT /api/auth/profile' => 'edita el propio perfil',
    'PUT /api/auth/password' => 'cambia la propia clave',
    'GET /api/electoral/departamentos' => 'referencia geografica DANE, dato publico (la PWA lo usa)',
    'GET /api/electoral/departamentos/{id}' => 'referencia geografica DANE',
    'GET /api/electoral/departamentos/{id}/municipios' => 'referencia geografica DANE',
    'GET /api/electoral/departamentos/{id}/estadisticas' => 'conteos de la division politica, sin datos de campana',
    'GET /api/electoral/municipios' => 'referencia geografica DANE',
    'GET /api/electoral/municipios/{id}' => 'referencia geografica DANE',
    'GET /api/electoral/municipios/{id}/puestos' => 'puestos de votacion (DIVIPOL), dato publico',
    'GET /api/electoral/municipios/{id}/estadisticas' => 'conteos de la division politica',
    'GET /api/electoral/puestos' => 'puestos de votacion (DIVIPOL), dato publico',
    'GET /api/electoral/puestos/cercanos' => 'el testigo busca su puesto por GPS',
    'GET /api/electoral/puestos/{id}' => 'puestos de votacion (DIVIPOL)',
    'GET /api/electoral/puestos/{id}/estadisticas' => 'conteos de mesas del puesto',
    'GET /api/internal/preconteo/evidencia/{id}/imagen' => 'el permiso (validar) o la autoria se comprueban dentro',
    'GET /api/internal/novedades/evidencias/{id}' => 'el permiso .view o la autoria se comprueban dentro',
    'GET /api/testigos/mis-mesas' => 'las mesas del propio testigo',
    'GET /testigos/mis-mesas' => 'las mesas del propio testigo (PWA)',
    'POST /logout' => 'cierra la propia sesion web',
    'GET /dashboard' => 'portada del panel: cada bloque se filtra por permiso dentro',
    'GET /perfil' => 'perfil propio',
    'POST /perfil' => 'perfil propio',
    'POST /perfil/clave' => 'clave propia',
    'GET /configuracion' => 'preferencias propias',
    'GET /dia-d/evidencia/{id}/imagen' => 'foto: el permiso (validar) o la autoria se comprueban dentro',
    'GET /dia-d/novedades/evidencia/{id}' => 'foto: el permiso o la autoria se comprueban dentro',
    'GET /dia-d/novedades/evidencia/{id}' => 'foto: el permiso o la autoria se comprueban dentro',
];

/** Rutas SIN autenticacion permitidas (publicas por diseno). */
$listaBlancaPublica = [
    'GET /api/health' => 'sonda de salud',
    'POST /api/auth/login' => 'entrada (con throttle)',
    'GET /api/preconteo/elecciones' => 'transparencia electoral publica',
    'GET /api/preconteo/elecciones/{id}/cargos' => 'transparencia electoral publica',
    'GET /api/preconteo/candidatos' => 'transparencia electoral publica',
    'GET /api/preconteo/resultados' => 'transparencia electoral publica',
    'GET /api/preconteo/progreso' => 'transparencia electoral publica',
    'GET /api/preconteo/alertas' => 'transparencia electoral publica',
    'GET /api/preconteo/stream' => 'resultados en vivo (SSE) publicos; acotado por cupos',
    'POST /api/webhooks/twilio/sms' => 'webhook, firmado',
    'POST /api/webhooks/twilio/entrante' => 'webhook, firmado',
    'POST /api/webhooks/ses/events' => 'webhook, firma SNS + tema autorizado',
    'GET /api/webhooks/whatsapp/events' => 'webhook, token de verificacion',
    'POST /api/webhooks/whatsapp/events' => 'webhook, firma HMAC',
    'GET /login' => 'pantalla de entrada',
    'POST /login' => 'entrada (csrf + throttle)',
    'GET /' => 'redirige a /dashboard',
    'GET /baja/{token}' => 'baja del titular desde el correo (enlace firmado; confirma antes de aplicar)',
    'POST /baja/{token}' => 'baja del titular desde el correo (enlace firmado, throttle)',
    'GET /testigos/manifest.webmanifest' => 'PWA',
    'GET /testigos/sw.js' => 'PWA',
    'GET /testigos' => 'PWA (se autentica con token contra la API)',
    'GET /testigos/{vista?}' => 'PWA',
    'GET /{ruta}' => 'pagina 404',
];

$rutas = $app->router()->routes();
$sinProteger = [];
$publicasNoListadas = [];
$total = 0;
$matrizApi = [];
$matrizWeb = [];

foreach ($rutas as $ruta) {
    $mw = $ruta->middlewareList();
    $uri = $ruta->uri();

    foreach ($ruta->methods() as $metodo) {
        if ($metodo === 'HEAD') {
            continue;
        }

        ++$total;
        $clave = $metodo . ' ' . $uri;
        $autenticada = in_array('auth', $mw, true) || in_array('web.auth', $mw, true);
        $permisos = [];
        $rolesExigidos = [];

        foreach ($mw as $m) {
            if (str_starts_with($m, 'permission:')) {
                $permisos = array_merge($permisos, explode(',', substr($m, 11)));
            } elseif (str_starts_with($m, 'role:')) {
                $rolesExigidos = array_merge($rolesExigidos, explode(',', substr($m, 5)));
            }
        }

        if ($autenticada) {
            if ($permisos === [] && $rolesExigidos === [] && !isset($listaBlancaAuth[$clave])) {
                $sinProteger[] = $clave;
            }

            if ($permisos !== [] || $rolesExigidos !== []) {
                $entrada = ['metodo' => $metodo, 'uri' => $uri, 'permisos' => $permisos, 'roles' => $rolesExigidos];
                in_array('web.auth', $mw, true) ? $matrizWeb[] = $entrada : $matrizApi[] = $entrada;
            }
        } elseif (!isset($listaBlancaPublica[$clave])) {
            $publicasNoListadas[] = $clave;
        }
    }
}

comprobar("se analizaron {$total} rutas", $total > 200, (string) $total);
comprobar('toda ruta autenticada tiene permission/role o esta en la lista blanca justificada', $sinProteger === [], implode(' | ', $sinProteger));
comprobar('toda ruta publica esta en la lista blanca explicita', $publicasNoListadas === [], implode(' | ', $publicasNoListadas));
comprobar('las rutas web autenticadas pasan por web.panel (cierra el panel al testigo)', (static function () use ($rutas): bool {
    foreach ($rutas as $r) {
        $mw = $r->middlewareList();

        if (in_array('web.auth', $mw, true) && !in_array('web.panel', $mw, true)) {
            return false;
        }
    }

    return true;
})());

// ---------------------------------------------------------------------
echo "=== 2. Matriz rol x endpoint (API): 403 exactamente cuando el rol no tiene el permiso ===\n";
// ---------------------------------------------------------------------

$sustituir = static fn (string $uri): string => (string) preg_replace(
    ['/\{qrToken\}/', '/\{[a-zA-Z]+\??\}/'],
    ['zzz', '999999'],
    $uri
);

$errores = [];
$celdas = 0;

foreach ($matrizApi as $e) {
    foreach ($roles as $nombreRol) {
        $u = $usuarios[$nombreRol];
        $permiteRol = $e['roles'] === [] || $nombreRol === 'super_admin' || in_array($nombreRol, $e['roles'], true);
        $esperadaPermitida = ($e['permisos'] === [] || $tiene($u, $e['permisos'])) && $permiteRol;

        $r = $llamar($nombreRol, $e['metodo'], $sustituir($e['uri']));
        ++$celdas;
        $denegada = $esDenegada($r) || ($r->status() === 403 && !$esperadaPermitida);

        if ($esperadaPermitida && $esDenegada($r)) {
            $errores[] = "{$nombreRol} deberia pasar {$e['metodo']} {$e['uri']} y recibio 403";
        } elseif (!$esperadaPermitida && !$denegada) {
            $errores[] = "{$nombreRol} NO deberia pasar {$e['metodo']} {$e['uri']} y recibio {$r->status()}";
        }
    }
}

comprobar("matriz API: {$celdas} combinaciones rol x ruta coinciden con los permisos", $errores === [], implode(' | ', array_slice($errores, 0, 6)));

// ---------------------------------------------------------------------
echo "=== 3. Intencion de negocio: el testigo no toca la gestion ===\n";
// ---------------------------------------------------------------------

$sensibles = [
    ['GET', '/api/crm/votantes'], ['GET', '/api/crm/votantes/estadisticas'], ['GET', '/api/crm/votantes/1'],
    ['POST', '/api/crm/votantes'], ['PUT', '/api/crm/votantes/1'], ['GET', '/api/crm/segmentos'],
    ['PUT', '/api/campanas/' . $campanaId], ['GET', '/api/campanas'], ['GET', '/api/campanas/' . $campanaId],
    ['GET', '/api/campanas/' . $campanaId . '/estadisticas'],
    ['GET', '/api/gastos'], ['POST', '/api/gastos'], ['GET', '/api/donaciones'], ['POST', '/api/donaciones'],
    ['GET', '/api/donantes'], ['POST', '/api/donantes'],
    ['GET', '/api/comunicacion/campanas'], ['POST', '/api/comunicacion/mensajes/individual'],
    ['POST', '/api/comunicacion/campanas/1/enviar'], ['GET', '/api/comunicacion/mensajes'],
    ['GET', '/api/reportes'], ['POST', '/api/reportes/generar'],
    ['GET', '/api/analytics/general'], ['GET', '/api/analytics/votantes'], ['GET', '/api/analytics/financiero'],
    ['GET', '/api/analytics/comunicacion'], ['GET', '/api/analytics/eventos'],
    ['GET', '/api/eventos'], ['POST', '/api/eventos'],
];
$fallosTestigo = [];

foreach ($sensibles as [$metodo, $ruta]) {
    $r = $llamar('testigo', $metodo, $ruta, $metodo === 'GET' ? [] : ['campana_id' => $campanaId]);

    if ($r->status() !== 403) {
        $fallosTestigo[] = "{$metodo} {$ruta} -> {$r->status()}";
    }
}

comprobar('el testigo recibe 403 en CRM, campanas, finanzas, comunicacion, reportes, analytics y eventos (' . count($sensibles) . ' endpoints)', $fallosTestigo === [], implode(' | ', $fallosTestigo));

$r = $llamar('testigo', 'PUT', '/api/campanas/' . $campanaId, ['nombre' => 'Hackeada']);
comprobar('el testigo NO puede editar la campana (PUT /api/campanas/{id})', $r->status() === 403 && Campana::find($campanaId)->getAttribute('nombre') === 'Campana Auth', (string) $r->status());

// Roles legitimos siguen funcionando.
$permitidos = [
    ['operador_call_center', 'GET', '/api/crm/votantes'], ['operador_call_center', 'POST', '/api/crm/votantes'],
    ['coordinador', 'GET', '/api/crm/votantes'], ['coordinador', 'POST', '/api/eventos'],
    ['analista', 'GET', '/api/analytics/general'], ['analista', 'GET', '/api/reportes'], ['analista', 'GET', '/api/crm/votantes'],
    ['admin_campana', 'GET', '/api/crm/votantes'], ['admin_campana', 'GET', '/api/gastos'], ['admin_campana', 'GET', '/api/donaciones'],
    ['admin_campana', 'GET', '/api/comunicacion/campanas'], ['admin_campana', 'PUT', '/api/campanas/' . $campanaId],
    ['admin_campana', 'GET', '/api/analytics/financiero'],
];
$fallosPermitidos = [];

foreach ($permitidos as [$rol, $metodo, $ruta]) {
    $r = $llamar($rol, $metodo, $ruta, $metodo === 'GET' ? [] : ['campana_id' => $campanaId, 'nombre' => 'Campana Auth']);

    if ($esDenegada($r) || $r->status() === 401) {
        $fallosPermitidos[] = "{$rol} {$metodo} {$ruta} -> {$r->status()}";
    }
}

comprobar('los roles con permiso conservan su acceso legitimo', $fallosPermitidos === [], implode(' | ', $fallosPermitidos));

$negados = [
    ['operador_call_center', 'POST', '/api/comunicacion/mensajes/individual'], ['operador_call_center', 'GET', '/api/gastos'],
    ['operador_call_center', 'PUT', '/api/campanas/' . $campanaId], ['operador_call_center', 'POST', '/api/reportes/generar'],
    ['coordinador', 'GET', '/api/gastos'], ['coordinador', 'POST', '/api/comunicacion/campanas/1/enviar'],
    ['coordinador', 'PUT', '/api/campanas/' . $campanaId], ['coordinador', 'GET', '/api/donaciones'],
    ['analista', 'POST', '/api/crm/votantes'], ['analista', 'PUT', '/api/crm/votantes/1'], ['analista', 'POST', '/api/gastos'],
    ['analista', 'POST', '/api/comunicacion/mensajes/individual'], ['analista', 'PUT', '/api/campanas/' . $campanaId],
    ['juridico', 'GET', '/api/crm/votantes'], ['juridico', 'GET', '/api/campanas'], ['juridico', 'GET', '/api/analytics/general'],
    ['juridico', 'GET', '/api/reportes'],
];
$fallosNegados = [];

foreach ($negados as [$rol, $metodo, $ruta]) {
    $r = $llamar($rol, $metodo, $ruta, $metodo === 'GET' ? [] : ['campana_id' => $campanaId]);

    if ($r->status() !== 403) {
        $fallosNegados[] = "{$rol} {$metodo} {$ruta} -> {$r->status()}";
    }
}

comprobar('operador, coordinador, analista y juridico no pasan de su funcion (' . count($negados) . ' casos)', $fallosNegados === [], implode(' | ', $fallosNegados));

// Defensa en profundidad: el controlador tambien comprueba el permiso (sin pasar por la ruta).
$controlador = new \App\Controllers\Api\VotanteController();
$peticion = Request::create('GET', '/api/crm/votantes', [], [], $cabeceras['testigo']);
$peticion->setUser($usuarios['testigo']);
$lanzo = null;

try {
    $controlador->index($peticion);
} catch (\App\Core\HttpException $e) {
    $lanzo = $e->statusCode();
}

comprobar('autorizar() del controlador rechaza al testigo aunque la ruta no lo hiciera (403)', $lanzo === 403, json_encode($lanzo));

// ---------------------------------------------------------------------
echo "=== 4. Campanas: configuracion sensible solo para quien puede editar ===\n";
// ---------------------------------------------------------------------

$verAdmin = json_decode($llamar('admin_campana', 'GET', '/api/campanas/' . $campanaId)->content(), true)['data'] ?? [];
$verCoord = json_decode($llamar('coordinador', 'GET', '/api/campanas/' . $campanaId)->content(), true)['data'] ?? [];
comprobar('quien puede editar ve topes, documento del candidato y usuarios', isset($verAdmin['tope_gastos']) && isset($verAdmin['candidato_documento']) && array_key_exists('users', $verAdmin));
comprobar('quien solo ve (coordinador) no recibe topes, documento ni la lista de usuarios',
    $verCoord !== [] && !array_key_exists('tope_gastos', $verCoord) && !array_key_exists('candidato_documento', $verCoord) && !array_key_exists('users', $verCoord),
    json_encode(array_keys($verCoord)));
$listaCoord = json_decode($llamar('coordinador', 'GET', '/api/campanas')->content(), true)['data'][0] ?? [];
comprobar('el listado tampoco expone la configuracion sensible al coordinador', $listaCoord !== [] && !array_key_exists('tope_gastos', $listaCoord) && !array_key_exists('candidato_documento', $listaCoord));
$listaAdmin = json_decode($llamar('admin_campana', 'GET', '/api/campanas')->content(), true)['data'][0] ?? [];
comprobar('el listado del admin conserva el detalle completo', array_key_exists('tope_gastos', $listaAdmin));

// ---------------------------------------------------------------------
echo "=== 5. Web: el testigo no entra al panel ===\n";
// ---------------------------------------------------------------------

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $campos = []): Response => $app->handle(
    Request::create($metodo, $ruta, [], $campos, $metodo === 'GET' ? $html : $form)
);

$_SESSION = [];
$app->handle(Request::create('GET', '/login', [], [], $html));
$login = $app->handle(Request::create('POST', '/login', [], [
    '_token' => Session::token(), 'email' => 'testigo@auth.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('tras el login web, el testigo va a /testigos', $login->status() === 302 && ($login->headers()['Location'] ?? '') === '/testigos', $login->status() . ' ' . ($login->headers()['Location'] ?? ''));

$_SESSION = [];
$app->handle(Request::create('GET', '/login', [], [], $html));
$login = $app->handle(Request::create('POST', '/login', [], [
    '_token' => Session::token(), 'email' => 'coordinador@auth.test', 'password' => 'ClaveSegura123',
], $form));
comprobar('el coordinador sigue entrando a /dashboard', $login->status() === 302 && ($login->headers()['Location'] ?? '') === '/dashboard', $login->headers()['Location'] ?? '');

$entrar($usuarios['testigo']);
$panel = ['/dashboard', '/votantes', '/segmentos', '/eventos', '/donantes', '/donaciones', '/gastos', '/comunicacion/campanas', '/analytics', '/analytics/reportes',
    '/perfil', '/configuracion', '/gestion/testigos', '/dia-d', '/auditoria', '/electoral/elecciones', '/ajustes/ia', '/votantes/nuevo'];
$fallosPanel = [];

foreach ($panel as $ruta) {
    $r = $web('GET', $ruta);

    if (!($r->status() === 302 && ($r->headers()['Location'] ?? '') === '/testigos')) {
        $fallosPanel[] = $ruta . ' -> ' . $r->status();
    }
}

comprobar('cualquier pagina del panel redirige al testigo a /testigos (' . count($panel) . ' paginas)', $fallosPanel === [], implode(' | ', $fallosPanel));

$post = $web('POST', '/votantes', ['_token' => Session::token(), 'nombres' => 'X']);
comprobar('un POST del panel con sesion de testigo da 403', $post->status() === 403, (string) $post->status());

$salir = $web('POST', '/logout', ['_token' => Session::token()]);
comprobar('el testigo si puede cerrar sesion', $salir->status() === 302 && ($salir->headers()['Location'] ?? '') === '/login', $salir->status() . ' ' . ($salir->headers()['Location'] ?? ''));

$testigosPwa = $app->handle(Request::create('GET', '/testigos', [], [], $html));
comprobar('la PWA /testigos sigue abierta', $testigosPwa->status() === 200, (string) $testigosPwa->status());

// Matriz web: GET de cada pagina protegida con cada rol.
$erroresWeb = [];
$celdasWeb = 0;

foreach ($matrizWeb as $e) {
    if ($e['metodo'] !== 'GET') {
        continue;
    }

    foreach ($roles as $nombreRol) {
        $u = $usuarios[$nombreRol];
        $permiteRol = $e['roles'] === [] || $nombreRol === 'super_admin' || in_array($nombreRol, $e['roles'], true);
        $esperadaPermitida = ($e['permisos'] === [] || $tiene($u, $e['permisos'])) && $permiteRol;

        // Exportaciones y PDF pesados: la comprobacion de permiso ocurre antes y es la misma.
        $entrar($u);
        $r = $web('GET', $sustituir($e['uri']));
        ++$celdasWeb;

        if ($nombreRol === 'testigo') {
            $ok = $r->status() === 302 && ($r->headers()['Location'] ?? '') === '/testigos';
        } elseif ($esperadaPermitida) {
            $ok = !($r->status() === 403 && str_contains($r->content(), 'No tienes permiso'));
        } else {
            $ok = $r->status() === 403;
        }

        if (!$ok) {
            $erroresWeb[] = "{$nombreRol} GET {$e['uri']} -> {$r->status()} (esperada " . ($esperadaPermitida ? 'permitida' : 'denegada') . ')';
        }
    }
}

comprobar("matriz web: {$celdasWeb} combinaciones rol x pagina coinciden", $erroresWeb === [], implode(' | ', array_slice($erroresWeb, 0, 6)));

// ---------------------------------------------------------------------
echo "=== 6. M-1: un testigo solo ve sus propias actas ===\n";
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
$ids = [];

foreach (['propia' => ['testigo', 4.7111111, -74.1111111, 'Dispositivo-propio'], 'ajena' => ['coordinador', 6.2222222, -75.2222222, 'Dispositivo-ajeno']] as $nombre => [$autor, $lat, $lng, $disp]) {
    $registro = PrecountRecord::create([
        'polling_table_id' => 990001, 'election_position_id' => 990001 + ($nombre === 'ajena' ? 1 : 0), 'version' => 1,
        'total_sufragantes' => 10, 'votos_nulos' => 0, 'votos_blanco' => 0, 'votos_no_marcados' => 0, 'estado' => 'REPORTADA',
    ]);
    PrecountMetadata::create([
        'precount_record_id' => $registro->getKey(), 'reportado_por_usuario_id' => $usuarios[$autor]->getKey(),
        'rol' => $autor, 'gps_lat' => $lat, 'gps_lng' => $lng, 'dispositivo' => $disp, 'offline' => false,
        'sincronizado_at' => '2026-12-07 10:00:00',
    ]);
    $ids[$nombre] = (int) $registro->getKey();
}

// Un tercer testigo con su propia acta.
$otroRol = Role::where('name', 'testigo')->first();
$otroTestigo = User::create([
    'email' => 'testigo2@auth.test', 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'T', 'last_name' => 'Dos',
    'document_type' => 'CC', 'document_number' => '7000000099', 'role_id' => $otroRol->getKey(), 'is_active' => true,
]);
$otroTestigo->campanas()->attach($campanaId, ['role_id' => $otroRol->getKey(), 'is_active' => 1]);
$cabeceras['testigo2'] = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($otroTestigo, 'prueba')];
$registro = PrecountRecord::create([
    'polling_table_id' => 990001, 'election_position_id' => 990003, 'version' => 1,
    'total_sufragantes' => 5, 'votos_nulos' => 0, 'votos_blanco' => 0, 'votos_no_marcados' => 0, 'estado' => 'REPORTADA',
]);
PrecountMetadata::create([
    'precount_record_id' => $registro->getKey(), 'reportado_por_usuario_id' => $otroTestigo->getKey(),
    'rol' => 'testigo', 'gps_lat' => 7.3333333, 'gps_lng' => -76.3333333, 'dispositivo' => 'Dispositivo-otro-testigo', 'offline' => false,
    'sincronizado_at' => '2026-12-07 10:00:00',
]);
$ids['otro_testigo'] = (int) $registro->getKey();
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$listaT = $llamar('testigo', 'GET', '/api/internal/preconteo/actas');
$cuerpoT = json_decode($listaT->content(), true);
$idsT = array_map(static fn (array $f): int => (int) $f['id'], $cuerpoT['data']['data'] ?? []);
comprobar('el testigo lista solo su acta', $listaT->status() === 200 && $idsT === [$ids['propia']], $listaT->status() . ' ' . json_encode($idsT));
comprobar('y no ve el GPS, el dispositivo ni el usuario de otros', !str_contains($listaT->content(), 'Dispositivo-ajeno')
    && !str_contains($listaT->content(), 'Dispositivo-otro-testigo') && !str_contains($listaT->content(), '6.2222222')
    && !str_contains($listaT->content(), '7.3333333') && !str_contains($listaT->content(), '-76.3333333'));

$listaT2 = $llamar('testigo2', 'GET', '/api/internal/preconteo/actas');
$idsT2 = array_map(static fn (array $f): int => (int) $f['id'], json_decode($listaT2->content(), true)['data']['data'] ?? []);
comprobar('el otro testigo solo ve la suya', $idsT2 === [$ids['otro_testigo']], json_encode($idsT2));

$listaC = $llamar('coordinador', 'GET', '/api/internal/preconteo/actas');
$idsC = array_map(static fn (array $f): int => (int) $f['id'], json_decode($listaC->content(), true)['data']['data'] ?? []);
sort($idsC);
$esperados = array_values($ids);
sort($esperados);
comprobar('quien valida (coordinador) sigue viendo todas', $idsC === $esperados, json_encode($idsC));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
