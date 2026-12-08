<?php

declare(strict_types=1);

/**
 * Entrega 4, parte A y B: administracion web de usuarios (/ajustes/usuarios), roles y permisos (solo lectura),
 * datos de la campana (/ajustes/campana) y la salida de la PWA de testigos.
 *
 *  - alta, edicion, desactivacion y reactivacion (baja logica, nunca DELETE);
 *  - sin escalamiento: un admin_campana no crea ni edita super_admin, no toca campanas ajenas, no se da mas permisos;
 *  - nadie se desactiva a si mismo; la instalacion conserva al menos un super_admin activo;
 *  - restablecer contrasena: temporal fuerte mostrada una vez, sin rastro en auditoria ni logs, obliga a cambiarla;
 *  - cierre de sesiones (web y tokens), CSRF y permisos por rol (403);
 *  - "Salir" de la PWA de testigos cierra tambien la sesion web.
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
use App\Models\Departamento;
use App\Models\Municipio;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UsuarioAdminService;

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
// Datos
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes_cne', 'donaciones', 'donantes', 'gastos', 'topes_legales', 'reportes',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones',
    'campana_user', 'campanas', 'cargos_electorales', 'personal_access_tokens', 'users',
    'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('TRUNCATE TABLE auditoria');
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$rol = static fn (string $nombre): Role => Role::where('name', $nombre)->first();
$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$deptoOtro = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$mpio = Municipio::create(['codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001', 'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio']);
$mpioOtro = Municipio::create(['codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001', 'nombre' => 'Agua de Dios', 'departamento_id' => $deptoOtro->getKey(), 'tipo' => 'municipio']);

$nuevaCampana = static fn (string $nombre, string $slug): Campana => Campana::create([
    'nombre' => $nombre, 'slug' => $slug, 'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'Candidato ' . $nombre,
    'estado' => 'activa', 'configuracion' => ['otra_clave' => 'se conserva'],
]);
$campanaA = $nuevaCampana('Campana A', 'campana-a');
$campanaB = $nuevaCampana('Campana B', 'campana-b');

$secuencia = 0;
$crear = static function (string $nombreRol, string $correo, array $campanas = [], bool $activo = true) use ($rol, &$secuencia): User {
    $r = $rol($nombreRol);
    $u = User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'Nombre', 'last_name' => ucfirst($nombreRol),
        'document_type' => 'CC', 'document_number' => (string) (5000000000 + (++$secuencia)),
        'role_id' => $r->getKey(), 'is_active' => $activo,
    ]);

    foreach ($campanas as $c) {
        $u->campanas()->attach($c->getKey(), ['role_id' => $r->getKey(), 'is_active' => 1]);
    }

    return $u;
};

$superA = $crear('super_admin', 'super@u.test');
$adminA = $crear('admin_campana', 'admin-a@u.test', [$campanaA]);
$adminB = $crear('admin_campana', 'admin-b@u.test', [$campanaB]);
$coordA = $crear('coordinador', 'coord-a@u.test', [$campanaA]);
$otroA = $crear('coordinador', 'otro-a@u.test', [$campanaA]);
$usuarioB = $crear('coordinador', 'usuario-b@u.test', [$campanaB]);
$usuarioAB = $crear('coordinador', 'usuario-ab@u.test', [$campanaA, $campanaB]);
$testigo = $crear('testigo', 'testigo@u.test', [$campanaA]);

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];

/** Abre sesion web como el usuario (con su version de sesion actual). */
$entrar = static function (User $u): void {
    $_SESSION = [];
    $actual = User::find($u->getKey());
    Session::login((int) $u->getKey(), (int) $actual->getAttribute('sesion_version'));
};

/** GET como el usuario. */
$ver = static function (User $u, string $ruta) use ($app, $entrar, $html): Response {
    $entrar($u);

    return $app->handle(Request::create('GET', $ruta, [], [], $html));
};

/** POST (formulario) como el usuario, con token CSRF valido salvo $sinToken. */
$enviar = static function (User $u, string $ruta, array $campos = [], bool $sinToken = false) use ($app, $entrar, $form): Response {
    $entrar($u);

    if (!$sinToken) {
        $campos['_token'] = Session::token();
    }

    return $app->handle(Request::create('POST', $ruta, [], $campos, $form));
};

$ubicacion = static fn (Response $r): string => (string) ($r->headers()['Location'] ?? '');
$fila = static fn (int $id): ?array => $db->selectOne('SELECT * FROM `users` WHERE `id` = ?', [$id]);
$cuantos = static fn (): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM `users`')['n'];
$auditoria = static fn (string $accion): array => $db->select('SELECT * FROM `auditoria` WHERE `accion` = ? ORDER BY `id`', [$accion]);
$temporalDe = static function (Response $r): string {
    return preg_match('/data-clave-temporal>([^<]+)</', $r->content(), $m) === 1 ? html_entity_decode(trim($m[1]), ENT_QUOTES) : '';
};
$todoElLog = static function () use ($base): string {
    $texto = '';

    foreach (glob($base . '/storage/logs/*.log') ?: [] as $archivo) {
        $texto .= (string) file_get_contents($archivo);
    }

    return $texto;
};
$todaLaAuditoria = static fn (): string => implode("\n", array_map(
    static fn (array $f): string => (string) $f['datos'],
    $db->select('SELECT `datos` FROM `auditoria`')
));

echo "=== 1. Permisos por rol y CSRF ===\n";

foreach (['/ajustes/usuarios', '/ajustes/usuarios/nuevo', '/ajustes/roles', '/ajustes/campana'] as $ruta) {
    $r = $ver($coordA, $ruta);
    comprobar("coordinador: GET {$ruta} -> 403", $r->status() === 403, (string) $r->status());
    comprobar("admin_campana: GET {$ruta} -> 200", $ver($adminA, $ruta)->status() === 200);
    comprobar("super_admin: GET {$ruta} -> 200", $ver($superA, $ruta)->status() === 200);
    comprobar("testigo: GET {$ruta} no entra al panel", redirigeATestigos($ver($testigo, $ruta)));
}

$antes = $cuantos();
$sinToken = $enviar($adminA, '/ajustes/usuarios', [
    'first_name' => 'Sin', 'last_name' => 'Token', 'email' => 'sin-token@u.test', 'document_type' => 'CC',
    'document_number' => '123', 'role_id' => $rol('coordinador')->getKey(), 'campanas' => [$campanaA->getKey()],
], true);
comprobar('POST sin token CSRF no crea nada', $cuantos() === $antes && $sinToken->status() === 302);

$r = $enviar($coordA, '/ajustes/usuarios', ['first_name' => 'X']);
comprobar('un coordinador no puede crear usuarios (403)', $r->status() === 403 && $cuantos() === $antes);

echo "=== 2. Alta ===\n";

$altaCampos = static fn (array $extra = []): array => $extra + [
    'first_name' => 'Laura', 'last_name' => 'Perez', 'email' => 'laura@u.test', 'phone' => '3001112233',
    'document_type' => 'CC', 'document_number' => '1098765432', 'role_id' => $rol('coordinador')->getKey(),
    'campanas' => [$campanaA->getKey()],
];

$alta = $enviar($adminA, '/ajustes/usuarios', $altaCampos());
$laura = User::where('email', 'laura@u.test')->first();
comprobar('el admin da de alta a un coordinador de su campana', $alta->status() === 200 && $laura !== null, (string) $alta->status());
$clave1 = $temporalDe($alta);
comprobar('se muestra una contrasena temporal de 16 caracteres con mayuscula, minuscula, digito y simbolo',
    strlen($clave1) === 16 && preg_match('/[A-Z]/', $clave1) && preg_match('/[a-z]/', $clave1) && preg_match('/\d/', $clave1) && preg_match('/[^A-Za-z0-9]/', $clave1) === 1,
    strlen($clave1) . ' caracteres');
comprobar('la contrasena temporal sirve y esta cifrada (no se guarda en claro)', Hash::check($clave1, (string) $laura->getAttribute('password')) && $fila((int) $laura->getKey())['password'] !== $clave1);
comprobar('queda marcada para cambiarla en el siguiente ingreso', (bool) $fila((int) $laura->getKey())['debe_cambiar_password']);
comprobar('la respuesta no se guarda en caches (no-store)', str_contains((string) ($alta->headers()['Cache-Control'] ?? ''), 'no-store'));
comprobar('queda vinculada a la campana A y no a la B', $laura->campanaIds() === [(int) $campanaA->getKey()], json_encode($laura->campanaIds()));
comprobar('queda auditada (usuario.creado)', count($auditoria('usuario.creado')) === 1);
comprobar('la auditoria NO contiene la contrasena', !str_contains($todaLaAuditoria(), $clave1));
comprobar('el log NO contiene la contrasena', !str_contains($todoElLog(), $clave1));

$despues = $ver($adminA, '/ajustes/usuarios');
comprobar('la contrasena no aparece en el listado ni se puede volver a consultar', !str_contains($despues->content(), $clave1) && str_contains($despues->content(), 'laura@u.test'));

$antes = $cuantos();
$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'super-falso@u.test', 'document_number' => '1', 'role_id' => $rol('super_admin')->getKey()]));
comprobar('un admin_campana NO crea un super_admin', $cuantos() === $antes && User::where('email', 'super-falso@u.test')->first() === null);

$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'testigo-falso@u.test', 'document_number' => '2', 'role_id' => $rol('testigo')->getKey()]));
comprobar('tampoco crea testigos desde aqui (tienen su propia gestion)', $cuantos() === $antes);

$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'ajena@u.test', 'document_number' => '3', 'campanas' => [$campanaB->getKey()]]));
comprobar('no puede asignar una campana a la que no tiene acceso', $cuantos() === $antes && User::where('email', 'ajena@u.test')->first() === null);

$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'mezcla@u.test', 'document_number' => '4', 'campanas' => [$campanaA->getKey(), $campanaB->getKey()]]));
comprobar('ni siquiera mezclando una campana propia con una ajena', $cuantos() === $antes);

$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'sinc@u.test', 'document_number' => '5', 'campanas' => []]));
comprobar('un rol que no es super_admin necesita al menos una campana', $cuantos() === $antes);

$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['document_number' => '6']));
comprobar('correo repetido: rechazado', $cuantos() === $antes);
$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'otro-correo@u.test']));
comprobar('documento repetido: rechazado', $cuantos() === $antes);

// Un usuario dado de baja logica sigue ocupando su correo (la base lo tiene unico).
$baja = $crear('coordinador', 'dado-de-baja@u.test', [$campanaA]);
$baja->delete();
$antes = $cuantos();
$r = $enviar($adminA, '/ajustes/usuarios', $altaCampos(['email' => 'dado-de-baja@u.test', 'document_number' => '7']));
comprobar('el correo de un usuario dado de baja tampoco se reutiliza (aviso claro, sin error de base)', $r->status() === 302 && $cuantos() === $antes);

$altaSuper = $enviar($superA, '/ajustes/usuarios', $altaCampos(['email' => 'super-2@u.test', 'document_number' => '8', 'role_id' => $rol('super_admin')->getKey(), 'campanas' => []]));
$super2 = User::where('email', 'super-2@u.test')->first();
comprobar('un super_admin SI puede crear otro super_admin (sin campanas)', $altaSuper->status() === 200 && $super2 !== null);

echo "=== 3. Listado, busqueda y alcance ===\n";

$lista = $ver($adminA, '/ajustes/usuarios');
comprobar('el admin A ve a los usuarios de su campana', str_contains($lista->content(), 'coord-a@u.test') && str_contains($lista->content(), 'otro-a@u.test'));
comprobar('no ve usuarios de la campana B, ni mixtos, ni super_admin, ni testigos',
    !str_contains($lista->content(), 'usuario-b@u.test') && !str_contains($lista->content(), 'usuario-ab@u.test')
    && !str_contains($lista->content(), 'super@u.test') && !str_contains($lista->content(), 'testigo@u.test') && !str_contains($lista->content(), 'admin-b@u.test'));
$lista = $ver($superA, '/ajustes/usuarios');
comprobar('el super_admin ve todas las campanas (salvo testigos)', str_contains($lista->content(), 'usuario-b@u.test') && str_contains($lista->content(), 'super@u.test') && !str_contains($lista->content(), 'testigo@u.test'));
$busca = $app->handle(Request::create('GET', '/ajustes/usuarios', ['q' => 'otro-a@'], [], $html));
comprobar('la busqueda por correo filtra', str_contains($busca->content(), 'otro-a@u.test') && !str_contains($busca->content(), 'coord-a@u.test'));
$entrar($adminA);
$porRol = $app->handle(Request::create('GET', '/ajustes/usuarios', ['rol_id' => (string) $rol('coordinador')->getKey(), 'estado' => 'activo'], [], $html));
comprobar('el filtro por rol y estado funciona', $porRol->status() === 200 && str_contains($porRol->content(), 'coord-a@u.test') && !str_contains($porRol->content(), 'admin-a@u.test'));

echo "=== 4. Edicion y anti-escalamiento ===\n";

$r = $enviar($adminA, '/ajustes/usuarios/' . $otroA->getKey(), [
    'first_name' => 'Renombrado', 'last_name' => 'Apellido', 'email' => 'otro-a@u.test', 'phone' => '3110000000',
    'document_type' => 'CC', 'document_number' => (string) $fila((int) $otroA->getKey())['document_number'],
    'role_id' => $rol('operador_call_center')->getKey(), 'campanas' => [$campanaA->getKey()],
]);
$otroFila = $fila((int) $otroA->getKey());
comprobar('el admin edita nombre, telefono y rol de un usuario de su campana', $r->status() === 302 && $otroFila['first_name'] === 'Renombrado' && (int) $otroFila['role_id'] === (int) $rol('operador_call_center')->getKey());
comprobar('queda auditado (usuario.editado)', count($auditoria('usuario.editado')) === 1);

$r = $enviar($adminA, '/ajustes/usuarios/' . $otroA->getKey(), [
    'first_name' => 'Renombrado', 'last_name' => 'Apellido', 'email' => 'admin-a@u.test', 'document_type' => 'CC',
    'document_number' => (string) $otroFila['document_number'], 'role_id' => $rol('operador_call_center')->getKey(), 'campanas' => [$campanaA->getKey()],
]);
comprobar('editar con el correo de otro usuario: rechazado', $fila((int) $otroA->getKey())['email'] === 'otro-a@u.test');

foreach (['usuario de la campana B' => $usuarioB, 'usuario de A y B a la vez' => $usuarioAB, 'super_admin' => $superA, 'admin de otra campana' => $adminB] as $nombre => $objetivo) {
    $antes = $fila((int) $objetivo->getKey());
    $get = $ver($adminA, '/ajustes/usuarios/' . $objetivo->getKey() . '/editar');
    $post = $enviar($adminA, '/ajustes/usuarios/' . $objetivo->getKey(), [
        'first_name' => 'Hackeado', 'last_name' => 'X', 'email' => $antes['email'], 'document_type' => 'CC',
        'document_number' => $antes['document_number'], 'role_id' => $rol('coordinador')->getKey(), 'campanas' => [$campanaA->getKey()],
    ]);
    $estado = $enviar($adminA, '/ajustes/usuarios/' . $objetivo->getKey() . '/estado', ['accion' => 'desactivar']);
    $clave = $enviar($adminA, '/ajustes/usuarios/' . $objetivo->getKey() . '/clave');
    $sesiones = $enviar($adminA, '/ajustes/usuarios/' . $objetivo->getKey() . '/sesiones');
    $despues = $fila((int) $objetivo->getKey());
    comprobar("admin A NO puede editar/desactivar/restablecer/cerrar sesiones de: {$nombre} (403 y sin cambios)",
        $get->status() === 403 && $post->status() === 403 && $estado->status() === 403 && $clave->status() === 403 && $sesiones->status() === 403
        && $despues['first_name'] === $antes['first_name'] && (int) $despues['is_active'] === 1 && $despues['password'] === $antes['password']
        && (int) $despues['sesion_version'] === (int) $antes['sesion_version'],
        implode(',', [$get->status(), $post->status(), $estado->status(), $clave->status(), $sesiones->status()]));
}

comprobar('el usuario de A y B sigue vinculado a las dos campanas', $usuarioAB->campanaIds() === [(int) $campanaA->getKey(), (int) $campanaB->getKey()] || count($usuarioAB->campanaIds()) === 2);

// Escalar rol de un usuario propio a super_admin
$antes = $fila((int) $otroA->getKey());
$r = $enviar($adminA, '/ajustes/usuarios/' . $otroA->getKey(), [
    'first_name' => 'Renombrado', 'last_name' => 'Apellido', 'email' => 'otro-a@u.test', 'document_type' => 'CC',
    'document_number' => $antes['document_number'], 'role_id' => $rol('super_admin')->getKey(), 'campanas' => [$campanaA->getKey()],
]);
comprobar('un admin no puede subir a un usuario a super_admin', (int) $fila((int) $otroA->getKey())['role_id'] === (int) $antes['role_id']);

// Un admin no se da mas permisos: su propio rol no cambia aunque envie otro.
$antes = $fila((int) $adminA->getKey());
$r = $enviar($adminA, '/ajustes/usuarios/' . $adminA->getKey(), [
    'first_name' => 'Admin', 'last_name' => 'Propio', 'email' => 'admin-a@u.test', 'document_type' => 'CC',
    'document_number' => $antes['document_number'], 'role_id' => $rol('super_admin')->getKey(), 'campanas' => [$campanaA->getKey(), $campanaB->getKey()],
]);
$despues = $fila((int) $adminA->getKey());
comprobar('un admin NO cambia su propio rol ni sus campanas (autoescalamiento ignorado)',
    (int) $despues['role_id'] === (int) $antes['role_id'] && count(User::find($adminA->getKey())->campanaIds()) === 1 && $despues['last_name'] === 'Propio');

$rolesDeAdmin = array_map(static fn (Role $x): string => (string) $x->getAttribute('name'), (new UsuarioAdminService())->rolesAsignables(User::with('role')->find($adminA->getKey())));
comprobar('los roles asignables por un admin_campana excluyen super_admin y testigo y son de permisos cubiertos',
    !in_array('super_admin', $rolesDeAdmin, true) && !in_array('testigo', $rolesDeAdmin, true) && in_array('coordinador', $rolesDeAdmin, true) && in_array('analista', $rolesDeAdmin, true),
    implode(',', $rolesDeAdmin));
comprobar('Role::cubre: un rol con comodin no se entrega a quien solo tiene permisos sueltos',
    !Role::cubre(['logistica.view'], ['logistica.*']) && Role::cubre(['logistica.*'], ['logistica.view']) && Role::cubre(['*'], ['*']) && !Role::cubre(['campana.*'], ['*']));

echo "=== 5. Desactivar, reactivar y ultimo super_admin ===\n";

$tokenCoord = Auth::createToken($coordA, 'prueba');
$r = $enviar($adminA, '/ajustes/usuarios/' . $coordA->getKey() . '/estado', ['accion' => 'desactivar']);
$f = $fila((int) $coordA->getKey());
comprobar('desactivar es baja logica: la fila sigue y is_active = 0', $f !== null && (int) $f['is_active'] === 0 && $f['deleted_at'] === null);
comprobar('desactivar revoca sus tokens de API', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `personal_access_tokens` WHERE `tokenable_id` = ?', [$coordA->getKey()])['n'] === 0);
$_SESSION = [];
$app->handle(Request::create('GET', '/login', [], [], $html));
$login = $app->handle(Request::create('POST', '/login', [], ['_token' => Session::token(), 'email' => 'coord-a@u.test', 'password' => 'ClaveSegura123'], $form));
comprobar('el usuario desactivado ya no puede entrar', Session::usuarioId() === null);
comprobar('queda auditado (usuario.desactivado)', count($auditoria('usuario.desactivado')) === 1);
$r = $enviar($adminA, '/ajustes/usuarios/' . $coordA->getKey() . '/estado', ['accion' => 'activar']);
comprobar('reactivar lo deja activo otra vez', (int) $fila((int) $coordA->getKey())['is_active'] === 1 && count($auditoria('usuario.activado')) === 1);

$r = $enviar($adminA, '/ajustes/usuarios/' . $adminA->getKey() . '/estado', ['accion' => 'desactivar']);
comprobar('nadie puede desactivarse a si mismo', (int) $fila((int) $adminA->getKey())['is_active'] === 1);
$r = $enviar($superA, '/ajustes/usuarios/' . $superA->getKey() . '/estado', ['accion' => 'desactivar']);
comprobar('ni siquiera un super_admin', (int) $fila((int) $superA->getKey())['is_active'] === 1);

// Dos super_admin: uno puede desactivar al otro; el que queda no puede ser desactivado (defensa del servicio).
$r = $enviar($superA, '/ajustes/usuarios/' . $super2->getKey() . '/estado', ['accion' => 'desactivar']);
comprobar('con dos super_admin, uno puede desactivar al otro', (int) $fila((int) $super2->getKey())['is_active'] === 0);

$servicio = new UsuarioAdminService();
$superA = User::with('role')->find($superA->getKey());
$lanzo = null;

try {
    $servicio->cambiarEstado($superA, false, $adminA);
} catch (RuntimeException $e) {
    $lanzo = $e->getMessage();
}

comprobar('el ultimo super_admin activo NO se puede desactivar (aunque lo pida otro)', $lanzo !== null && (int) $fila((int) $superA->getKey())['is_active'] === 1, (string) $lanzo);

$lanzo = null;

try {
    $servicio->actualizar($superA, [
        'email' => 'super@u.test', 'first_name' => 'Nombre', 'last_name' => 'Super_admin', 'phone' => null,
        'document_type' => 'CC', 'document_number' => (string) $fila((int) $superA->getKey())['document_number'], 'role_id' => $rol('admin_campana')->getKey(),
    ], null);
} catch (RuntimeException $e) {
    $lanzo = $e->getMessage();
}

comprobar('al ultimo super_admin tampoco se le baja el rol', $lanzo !== null && (int) $fila((int) $superA->getKey())['role_id'] === (int) $rol('super_admin')->getKey(), (string) $lanzo);
comprobar('reactivar al segundo super_admin vuelve a dar margen', (function () use ($servicio, $super2, $adminA): bool {
    $servicio->cambiarEstado(User::with('role')->find($super2->getKey()), true, $adminA);

    return $servicio->superAdminsActivos() === 2;
})());

echo "=== 6. Restablecer contrasena y forzar el cambio ===\n";

$viejo = $fila((int) $otroA->getKey());
$tokenOtro = Auth::createToken($otroA, 'prueba');
$restablecer = $enviar($adminA, '/ajustes/usuarios/' . $otroA->getKey() . '/clave');
$clave2 = $temporalDe($restablecer);
$f = $fila((int) $otroA->getKey());
comprobar('restablecer muestra una contrasena temporal fuerte UNA vez', $restablecer->status() === 200 && strlen($clave2) === 16 && $clave2 !== $clave1);
comprobar('la nueva funciona y la anterior dejo de servir', Hash::check($clave2, (string) $f['password']) && !Hash::check('ClaveSegura123', (string) $f['password']));
comprobar('obliga el cambio en el siguiente ingreso', (int) $f['debe_cambiar_password'] === 1);
comprobar('cierra las sesiones: version de sesion incrementada y tokens revocados',
    (int) $f['sesion_version'] > (int) $viejo['sesion_version'] && (int) $db->selectOne('SELECT COUNT(*) AS n FROM `personal_access_tokens` WHERE `tokenable_id` = ?', [$otroA->getKey()])['n'] === 0);
comprobar('la auditoria registra el restablecimiento sin la contrasena', count($auditoria('usuario.clave_restablecida')) === 1 && !str_contains($todaLaAuditoria(), $clave2));
comprobar('el log tampoco contiene la contrasena', !str_contains($todoElLog(), $clave2));
$repetida = $ver($adminA, '/ajustes/usuarios/' . $otroA->getKey() . '/editar');
comprobar('no se puede volver a ver la contrasena (la pantalla de edicion no la trae)', !str_contains($repetida->content(), $clave2));
$r = $enviar($adminA, '/ajustes/usuarios/' . $adminA->getKey() . '/clave');
comprobar('un admin no restablece su propia clave desde aqui', $r->status() === 302 && !str_contains($r->content(), 'data-clave-temporal'));

// El usuario entra con la temporal: se le lleva a cambiarla y no puede usar nada mas.
$_SESSION = [];
$app->handle(Request::create('GET', '/login', [], [], $html));
$entrada = $app->handle(Request::create('POST', '/login', [], ['_token' => Session::token(), 'email' => 'otro-a@u.test', 'password' => $clave2], $form));
comprobar('al entrar con la temporal lo mandan a /perfil', $ubicacion($entrada) === '/perfil', $ubicacion($entrada));
$dash = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('mientras no la cambie, el resto del panel lo devuelve a /perfil', $dash->status() === 302 && $ubicacion($dash) === '/perfil');
$perfil = $app->handle(Request::create('GET', '/perfil', [], [], $html));
comprobar('el perfil si se puede abrir', $perfil->status() === 200);
$misma = $app->handle(Request::create('POST', '/perfil/clave', [], ['_token' => Session::token(), 'password_actual' => $clave2, 'password' => $clave2, 'password_confirmation' => $clave2], $form));
comprobar('no se acepta la misma contrasena temporal como nueva', (int) $fila((int) $otroA->getKey())['debe_cambiar_password'] === 1);
$corta = $app->handle(Request::create('POST', '/perfil/clave', [], ['_token' => Session::token(), 'password_actual' => $clave2, 'password' => 'corta', 'password_confirmation' => 'corta'], $form));
comprobar('la politica de contrasenas (minimo 8) sigue vigente', (int) $fila((int) $otroA->getKey())['debe_cambiar_password'] === 1);
$nueva = 'NuevaClave#2027';
$cambio = $app->handle(Request::create('POST', '/perfil/clave', [], ['_token' => Session::token(), 'password_actual' => $clave2, 'password' => $nueva, 'password_confirmation' => $nueva], $form));
comprobar('al cambiarla se levanta la obligacion', (int) $fila((int) $otroA->getKey())['debe_cambiar_password'] === 0 && Hash::check($nueva, (string) $fila((int) $otroA->getKey())['password']));
$dash = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('y ya puede usar el panel', $dash->status() === 200);

// API: con clave temporal solo se puede cambiar la clave.
$otroA->update(['debe_cambiar_password' => true]);
$cabTemp = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($otroA, 'prueba')];
$r = $app->handle(Request::create('GET', '/api/crm/votantes', [], [], $cabTemp));
comprobar('API: con clave temporal pendiente se bloquea el uso (403 password_change_required)', $r->status() === 403 && str_contains($r->content(), 'password_change_required'), $r->status() . ' ' . $r->content());
$r = $app->handle(Request::create('GET', '/api/auth/me', [], [], $cabTemp));
comprobar('API: /auth/me sigue disponible', $r->status() === 200);
$r = $app->handle(Request::create('PUT', '/api/auth/password', [], ['current_password' => $nueva, 'new_password' => 'OtraClave#2028', 'new_password_confirmation' => 'OtraClave#2028'], $cabTemp));
comprobar('API: cambiar la clave levanta la obligacion', $r->status() === 200 && (int) $fila((int) $otroA->getKey())['debe_cambiar_password'] === 0, $r->content());

echo "=== 7. Cerrar sesiones activas ===\n";

$entrar($coordA);
$sesionVieja = $_SESSION;
$tokenCoord = Auth::createToken($coordA, 'prueba');
$r = $enviar($adminA, '/ajustes/usuarios/' . $coordA->getKey() . '/sesiones');
$_SESSION = $sesionVieja;
$dash = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('la sesion web abierta del usuario deja de servir (lo mandan a /login)', $dash->status() === 302 && $ubicacion($dash) === '/login', $dash->status() . ' ' . $ubicacion($dash));
comprobar('sus tokens de API se revocan', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `personal_access_tokens` WHERE `tokenable_id` = ?', [$coordA->getKey()])['n'] === 0);
comprobar('queda auditado (usuario.sesiones_cerradas)', count($auditoria('usuario.sesiones_cerradas')) === 1);
$r = $enviar($adminA, '/ajustes/usuarios/' . $coordA->getKey() . '/sesiones', [], true);
comprobar('cerrar sesiones sin token CSRF no hace nada', count($auditoria('usuario.sesiones_cerradas')) === 1);
$entrar($coordA);
$dash = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('al volver a entrar (version nueva) funciona', $dash->status() === 200);

echo "=== 8. Roles y permisos (solo lectura) ===\n";

$roles = $ver($adminA, '/ajustes/roles');
comprobar('la matriz muestra roles y permisos reales', str_contains($roles->content(), 'super_admin') && str_contains($roles->content(), 'logistica.*') && str_contains($roles->content(), 'usuarios.manage'));
$escribe = $enviar($superA, '/ajustes/roles', ['x' => '1']);
comprobar('no hay editor: no existe ninguna ruta de escritura en /ajustes/roles', $escribe->status() === 404 || $escribe->status() === 405);

echo "=== 9. Campana (/ajustes/campana) ===\n";

$campos = [
    'nombre' => 'Campana A renombrada', 'candidato_nombre' => 'Candidata Nueva', 'candidato_documento' => '12345678',
    'partido_politico' => 'Movimiento X', 'coalicion' => '', 'slogan' => 'Un lema', 'cargo_electoral_id' => $cargo->getKey(),
    'tipo_eleccion' => 'primera_vuelta', 'departamento_id' => $depto->getKey(), 'municipio_id' => $mpio->getKey(),
    'fecha_eleccion' => '2027-10-31', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2027-11-30', 'estado' => 'activa',
    'contacto_email' => 'contacto@campana.test', 'contacto_telefono' => '3000000000', 'contacto_direccion' => 'Calle 1', 'contacto_web' => 'https://campana.test',
];
$entrar($adminA);
$pagina = $app->handle(Request::create('GET', '/ajustes/campana', [], [], $html));
comprobar('la pantalla muestra los datos actuales', $pagina->status() === 200 && str_contains($pagina->content(), 'Campana A') && str_contains($pagina->content(), 'name="candidato_nombre"'));
$r = $enviar($adminA, '/ajustes/campana', $campos);
$c = Campana::find($campanaA->getKey());
comprobar('el admin edita nombre, candidato, partido, fechas y lugar', $r->status() === 302 && $c->getAttribute('nombre') === 'Campana A renombrada' && $c->getAttribute('partido_politico') === 'Movimiento X'
    && (int) $c->getAttribute('municipio_id') === (int) $mpio->getKey() && $c->getAttribute('fecha_eleccion')->format('Y-m-d') === '2027-10-31', $r->content());
$config = $c->getAttribute('configuracion');
comprobar('guarda el contacto sin pisar el resto de la configuracion', ($config['contacto']['email'] ?? '') === 'contacto@campana.test' && ($config['otra_clave'] ?? '') === 'se conserva', json_encode($config));
comprobar('queda auditado (campana.editada) sin exponer el documento del candidato',
    count($auditoria('campana.editada')) === 1 && !str_contains($todaLaAuditoria(), '12345678'));

$r = $enviar($adminA, '/ajustes/campana', ['municipio_id' => $mpioOtro->getKey(), 'nombre' => 'Mal municipio'] + $campos);
comprobar('un municipio de otro departamento se rechaza', Campana::find($campanaA->getKey())->getAttribute('nombre') === 'Campana A renombrada');
$r = $enviar($adminA, '/ajustes/campana', ['tipo_eleccion' => 'segunda_vuelta', 'nombre' => 'Mal segunda vuelta'] + $campos);
comprobar('segunda vuelta en una alcaldia que no es Bogota se rechaza', Campana::find($campanaA->getKey())->getAttribute('nombre') === 'Campana A renombrada' && Campana::find($campanaA->getKey())->getAttribute('tipo_eleccion') === 'primera_vuelta');
$servicioCampana = new \App\Services\Admin\CampanaAdminService();
$mpioBogota = Municipio::create(['codigo' => '11001', 'codigo_departamento' => '11', 'codigo_municipio' => '001', 'nombre' => 'Bogota, D.C.', 'departamento_id' => $deptoOtro->getKey(), 'tipo' => 'distrito']);
comprobar('validarRelaciones rechaza segunda vuelta fuera de Bogota', isset($servicioCampana->validarRelaciones(['tipo_eleccion' => 'segunda_vuelta', 'cargo_electoral_id' => $cargo->getKey(), 'departamento_id' => $depto->getKey(), 'municipio_id' => $mpio->getKey()])['tipo_eleccion']));
comprobar('validarRelaciones admite segunda vuelta con Alcalde y municipio 11001', !isset($servicioCampana->validarRelaciones(['tipo_eleccion' => 'segunda_vuelta', 'cargo_electoral_id' => $cargo->getKey(), 'departamento_id' => $deptoOtro->getKey(), 'municipio_id' => $mpioBogota->getKey()])['tipo_eleccion']));
comprobar('validarRelaciones no se queja de primera vuelta', !isset($servicioCampana->validarRelaciones(['tipo_eleccion' => 'primera_vuelta', 'cargo_electoral_id' => $cargo->getKey(), 'departamento_id' => $depto->getKey(), 'municipio_id' => $mpio->getKey()])['tipo_eleccion']));
$r = $enviar($adminA, '/ajustes/campana', ['fecha_fin' => '2025-01-01', 'nombre' => 'Mal fecha'] + $campos);
comprobar('una fecha final anterior a la inicial se rechaza', Campana::find($campanaA->getKey())->getAttribute('nombre') === 'Campana A renombrada');
$r = $enviar($coordA, '/ajustes/campana', ['nombre' => 'Hackeada'] + $campos);
comprobar('un coordinador no edita la campana (403)', $r->status() === 403 && Campana::find($campanaA->getKey())->getAttribute('nombre') === 'Campana A renombrada');
$r = $enviar($adminA, '/ajustes/campana', $campos, true);
comprobar('sin token CSRF no se guarda', count($auditoria('campana.editada')) === 1);
$r = $enviar($adminB, '/ajustes/campana', ['nombre' => 'B propia'] + $campos);
comprobar('el admin B solo edita SU campana, no la A', Campana::find($campanaB->getKey())->getAttribute('nombre') === 'B propia' && Campana::find($campanaA->getKey())->getAttribute('nombre') === 'Campana A renombrada');

echo "=== 10. Salir de la PWA de testigos cierra tambien la sesion web ===\n";

$testigoUsuario = User::with('role')->find($testigo->getKey());
$tokenTestigo = Auth::createToken($testigoUsuario, 'pwa');
$cabTestigo = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $tokenTestigo];

$entrar($testigoUsuario);
$login = $app->handle(Request::create('GET', '/login', [], [], $html));
comprobar('antes de salir, ir a /login redirige a /testigos (sesion web abierta)', $login->status() === 302 && $ubicacion($login) === '/dashboard');
comprobar('(el panel lo devuelve a /testigos)', $ubicacion($app->handle(Request::create('GET', '/dashboard', [], [], $html))) === '/testigos');

$salir = $app->handle(Request::create('POST', '/api/auth/logout', [], [], $cabTestigo));
comprobar('POST /api/auth/logout responde 200', $salir->status() === 200, $salir->content());
comprobar('la sesion web del testigo quedo cerrada', Session::usuarioId() === null);
comprobar('su token de API quedo revocado', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `personal_access_tokens` WHERE `tokenable_id` = ?', [$testigo->getKey()])['n'] === 0);
$login = $app->handle(Request::create('GET', '/login', [], [], $html));
comprobar('despues de salir, /login muestra el formulario (ya no redirige)', $login->status() === 200);

// La sesion web de OTRA persona no se toca.
$entrar($adminA);
$tokenTestigo2 = Auth::createToken($testigoUsuario, 'pwa');
$app->handle(Request::create('POST', '/api/auth/logout', [], [], ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $tokenTestigo2]));
comprobar('salir con el token de un testigo no cierra la sesion web de otra persona', Session::usuarioId() === (int) $adminA->getKey());

$js = (string) file_get_contents($base . '/assets/js/testigos.js');
comprobar('el boton "Salir" de la PWA llama a /api/auth/logout (que cierra la sesion web)', str_contains($js, "api.pedir('POST', '/api/auth/logout')"));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla === 0 ? 0 : 1);
