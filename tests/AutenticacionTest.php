<?php

declare(strict_types=1);

/**
 * Prueba de extremo a extremo del nucleo migrado: modelo, consultas,
 * relaciones, hashing, tokens, middleware y enrutador.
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
use App\Models\Campana;
use App\Models\CargoElectoral;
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

echo "=== 1. Modelos y consultas ===\n";

$roles = Role::query()->orderBy('id')->get();
comprobar('8 roles cargados desde la semilla (los 6 originales, juridico y brigadista)', count($roles) === 8, 'contados: ' . count($roles));

$superAdmin = Role::where('name', 'super_admin')->first();
comprobar('Role::where()->first() encuentra super_admin', $superAdmin instanceof Role);
comprobar('cast array sobre columna JSON permissions', $superAdmin->permissionList() === ['*']);

$adminCampana = Role::where('name', 'admin_campana')->first();
comprobar(
    'permisos con comodin leidos del JSON',
    in_array('donaciones.*', $adminCampana->permissionList(), true)
);

echo "=== 2. Escritura, hashing y serializacion ===\n";

// Limpieza de una corrida anterior.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['reportes', 'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records', 'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion', 'donaciones', 'donantes', 'gastos', 'topes_legales', 'eventos_asistencia', 'eventos', 'divipol_importaciones', 'personal_access_tokens', 'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'users'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$usuario = User::create([
    'email' => 'admin@plataforma.test',
    'password' => Hash::make('ClaveSegura123'),
    'first_name' => 'Elkin',
    'last_name' => 'Rodriguez',
    'document_type' => 'CC',
    'document_number' => '1234567890',
    'role_id' => $superAdmin->getKey(),
    'is_active' => true,
]);

comprobar('usuario creado con id asignado', is_int($usuario->getKey()) && $usuario->getKey() > 0);
comprobar('bcrypt verifica la contrasena', Hash::check('ClaveSegura123', $usuario->getAttribute('password')));
comprobar('bcrypt rechaza una contrasena incorrecta', !Hash::check('otraClave', $usuario->getAttribute('password')));
comprobar('accesor full_name', $usuario->full_name === 'Elkin Rodriguez');
comprobar('la contrasena no aparece al serializar', !array_key_exists('password', $usuario->toArray()));
comprobar('full_name se agrega al serializar', ($usuario->toArray()['full_name'] ?? null) === 'Elkin Rodriguez');

echo "=== 3. Relaciones ===\n";

$usuario->load('role');
comprobar('belongsTo role cargada', $usuario->getRelation('role') instanceof Role);
comprobar('hasRole(super_admin)', $usuario->hasRole('super_admin'));
comprobar('hasRole(testigo) es falso', !$usuario->hasRole('testigo'));
comprobar('hasPermission con comodin total', $usuario->hasPermission('cualquiera.cosa'));

$cargo = CargoElectoral::create([
    'nombre' => 'Alcalde',
    'tipo_eleccion' => 'territorial',
    'nivel' => 'municipal',
    'periodo_anos' => 4,
]);

$campana = Campana::create([
    'nombre' => 'Campana de prueba 2027',
    'slug' => 'campana-prueba-2027-' . bin2hex(random_bytes(3)),
    'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata de prueba',
    'estado' => 'activa',
]);

comprobar('campana creada', is_int($campana->getKey()));

$usuario->campanas()->attach($campana->getKey(), [
    'role_id' => $superAdmin->getKey(),
    'is_active' => 1,
]);

$idsCampanas = $usuario->campanaIds();
comprobar('belongsToMany attach + pluck por la pivote', $idsCampanas === [$campana->getKey()], json_encode($idsCampanas));
comprobar('hasAccessToCampana con vinculo activo', $usuario->hasAccessToCampana((int) $campana->getKey()));

$rolTestigo = Role::where('name', 'testigo')->first();
$testigo = User::create([
    'email' => 'testigo@plataforma.test',
    'password' => Hash::make('ClaveTestigo123'),
    'first_name' => 'Ana',
    'last_name' => 'Gomez',
    'document_type' => 'CC',
    'document_number' => '9876543210',
    'role_id' => $rolTestigo->getKey(),
    'is_active' => true,
]);

comprobar('testigo sin vinculo NO accede a la campana', !$testigo->hasAccessToCampana((int) $campana->getKey()));
comprobar('testigo no tiene permiso de donaciones', !$testigo->hasPermission('donaciones.confirmar'));
comprobar('testigo si tiene permiso de actas', $testigo->hasPermission('diad.actas.create'));

$todos = User::with('role')->get();
comprobar('eager load devuelve los 2 usuarios', count($todos) === 2);
comprobar('eager load resuelve el rol', $todos[0]->getRelation('role') instanceof Role);

echo "=== 4. API: login y rutas protegidas ===\n";

// El limitador de intentos guarda contadores en disco y persiste entre
// corridas: se limpian para que la prueba sea reproducible.
foreach (glob($base . '/storage/cache/throttle/*.json') ?: [] as $archivo) {
    @unlink($archivo);
}

$login = $app->handle(Request::create('POST', '/api/auth/login', [], [
    'email' => 'admin@plataforma.test',
    'password' => 'ClaveSegura123',
], ['Accept' => 'application/json', 'Content-Type' => 'application/json']));

$cuerpo = $login->decoded();
comprobar('login responde 200', $login->status() === 200, 'estado: ' . $login->status() . ' ' . $login->content());
comprobar('login devuelve token', is_string($cuerpo['data']['token'] ?? null));
comprobar('login devuelve el rol', ($cuerpo['data']['user']['role'] ?? null) === 'super_admin');
comprobar('login lista las campanas del usuario', count($cuerpo['data']['user']['campanas'] ?? []) === 1);

$token = $cuerpo['data']['token'] ?? '';

$malLogin = $app->handle(Request::create('POST', '/api/auth/login', [], [
    'email' => 'admin@plataforma.test',
    'password' => 'claveIncorrecta',
], ['Accept' => 'application/json', 'Content-Type' => 'application/json']));
comprobar('contrasena incorrecta responde 401', $malLogin->status() === 401);

$sinValidar = $app->handle(Request::create('POST', '/api/auth/login', [], [
    'email' => 'no-es-un-correo',
], ['Accept' => 'application/json', 'Content-Type' => 'application/json']));
comprobar('validacion responde 422', $sinValidar->status() === 422);
comprobar(
    'el 422 trae errores por campo',
    isset($sinValidar->decoded()['errors']['email'], $sinValidar->decoded()['errors']['password'])
);

$yo = $app->handle(Request::create('GET', '/api/auth/me', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $token,
]));
comprobar('/auth/me con token responde 200', $yo->status() === 200, 'estado: ' . $yo->status());
comprobar('/auth/me devuelve el correo', ($yo->decoded()['data']['email'] ?? null) === 'admin@plataforma.test');
comprobar('/auth/me incluye permisos del rol', ($yo->decoded()['data']['role']['permissions'] ?? null) === ['*']);

$sinToken = $app->handle(Request::create('GET', '/api/auth/me', [], [], ['Accept' => 'application/json']));
comprobar('/auth/me sin token responde 401', $sinToken->status() === 401);

$tokenFalso = $app->handle(Request::create('GET', '/api/auth/me', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer 1|tokenInventado',
]));
comprobar('/auth/me con token falso responde 401', $tokenFalso->status() === 401);

echo "=== 5. Autorizacion por rol ===\n";

$respRoles = $app->handle(Request::create('GET', '/api/roles', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $token,
]));
comprobar('super_admin accede a /api/roles', $respRoles->status() === 200, 'estado: ' . $respRoles->status());

$tokenTestigo = \App\Core\Auth::createToken($testigo, 'prueba');
$rolesTestigo = $app->handle(Request::create('GET', '/api/roles', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $tokenTestigo,
]));
comprobar('testigo recibe 403 en /api/roles', $rolesTestigo->status() === 403, 'estado: ' . $rolesTestigo->status());

echo "=== 6. Usuario inactivo y cierre de sesion ===\n";

$testigo->update(['is_active' => false]);
$inactivo = $app->handle(Request::create('GET', '/api/auth/me', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $tokenTestigo,
]));
comprobar('usuario desactivado recibe 403 aun con token valido', $inactivo->status() === 403, 'estado: ' . $inactivo->status());

$logout = $app->handle(Request::create('POST', '/api/auth/logout', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $token,
]));
comprobar('logout responde 200', $logout->status() === 200);

$despues = $app->handle(Request::create('GET', '/api/auth/me', [], [], [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer ' . $token,
]));
comprobar('el token revocado ya no sirve', $despues->status() === 401, 'estado: ' . $despues->status());

echo "=== 7. Limitador de intentos de login (fuerza bruta) ===\n";

foreach (glob($base . '/storage/cache/throttle/*.json') ?: [] as $archivo) {
    @unlink($archivo);
}

$estados = [];

// El limite configurado es de 5 intentos por minuto: el sexto debe cortarse.
for ($i = 1; $i <= 6; ++$i) {
    $intento = $app->handle(Request::create('POST', '/api/auth/login', [], [
        'email' => 'admin@plataforma.test',
        'password' => 'claveIncorrecta',
    ], ['Accept' => 'application/json', 'Content-Type' => 'application/json']));

    $estados[] = $intento->status();
}

comprobar(
    'los primeros 5 intentos fallidos devuelven 401',
    array_slice($estados, 0, 5) === [401, 401, 401, 401, 401],
    json_encode($estados)
);
comprobar('el sexto intento se bloquea con 429', $estados[5] === 429, json_encode($estados));

echo "=== 7b. Limite por identidad + IP (CGNAT del dia D) ===\n";

$limpiarThrottle = static function () use ($base): void {
    foreach (glob($base . '/storage/cache/throttle/*.json') ?: [] as $archivo) {
        @unlink($archivo);
    }
};
$loginDesde = static function (string $ip, string $correo, string $clave) use ($app): int {
    $_SERVER['REMOTE_ADDR'] = $ip;

    return $app->handle(Request::create('POST', '/api/auth/login', [], [
        'email' => $correo,
        'password' => $clave,
    ], ['Accept' => 'application/json', 'Content-Type' => 'application/json']))->status();
};
$ipOriginal = $_SERVER['REMOTE_ADDR'] ?? null;

// (a) Correos distintos desde la misma IP no se bloquean entre si.
$limpiarThrottle();
$estadosA = [];
for ($i = 1; $i <= 6; ++$i) {
    $estadosA[] = $loginDesde('10.1.1.1', "nadie{$i}@plataforma.test", 'claveIncorrecta');
}
comprobar(
    '6 fallos con correos distintos desde la misma IP no dan 429',
    !in_array(429, $estadosA, true),
    json_encode($estadosA)
);

// (b) Tras agotar un correo, otro correo desde la misma IP sigue entrando.
$limpiarThrottle();
$estadosB = [];
for ($i = 1; $i <= 6; ++$i) {
    $estadosB[] = $loginDesde('10.1.1.2', 'admin@plataforma.test', 'claveIncorrecta');
}
comprobar('el correo atacado queda bloqueado (429)', $estadosB[5] === 429, json_encode($estadosB));
comprobar(
    'otro correo desde la misma IP puede entrar (200)',
    $loginDesde('10.1.1.2', 'testigo@plataforma.test', 'ClaveTestigo123') !== 429
);
$testigo->update(['is_active' => true]);
comprobar(
    'otro correo valido desde la misma IP inicia sesion',
    $loginDesde('10.1.1.2', 'testigo@plataforma.test', 'ClaveTestigo123') === 200
);
comprobar(
    'el mismo correo desde otra IP no esta bloqueado',
    $loginDesde('10.1.1.3', 'admin@plataforma.test', 'ClaveSegura123') === 200
);

// (c) El techo por IP sola corta cuando se supera.
$limpiarThrottle();
$techoOriginal = \App\Core\Config::get('auth.login_throttle.max_por_ip');
\App\Core\Config::set('auth.login_throttle.max_por_ip', 4);
$estadosC = [];
for ($i = 1; $i <= 5; ++$i) {
    $estadosC[] = $loginDesde('10.1.1.4', "otro{$i}@plataforma.test", 'claveIncorrecta');
}
\App\Core\Config::set('auth.login_throttle.max_por_ip', $techoOriginal);
comprobar(
    'superar el techo por IP da 429',
    array_slice($estadosC, 0, 4) === [401, 401, 401, 401] && $estadosC[4] === 429,
    json_encode($estadosC)
);

// (d) Un login exitoso reinicia el contador de la identidad.
$limpiarThrottle();
for ($i = 1; $i <= 4; ++$i) {
    $loginDesde('10.1.1.5', 'admin@plataforma.test', 'claveIncorrecta');
}
$okD = $loginDesde('10.1.1.5', 'admin@plataforma.test', 'ClaveSegura123');
$estadosD = [];
for ($i = 1; $i <= 5; ++$i) {
    $estadosD[] = $loginDesde('10.1.1.5', 'admin@plataforma.test', 'claveIncorrecta');
}
comprobar('login correcto tras 4 fallos responde 200', $okD === 200, (string) $okD);
comprobar(
    'el login correcto limpia el contador: 5 fallos mas siguen siendo 401',
    $estadosD === [401, 401, 401, 401, 401],
    json_encode($estadosD)
);

// La identidad se normaliza: mayusculas y espacios cuentan como el mismo correo.
$limpiarThrottle();
$estadosE = [];
foreach (['admin@plataforma.test', 'ADMIN@plataforma.test', ' admin@plataforma.test', 'Admin@Plataforma.test', 'admin@PLATAFORMA.test', 'admin@plataforma.TEST'] as $variante) {
    $estadosE[] = $loginDesde('10.1.1.6', $variante, 'claveIncorrecta');
}
comprobar('variantes de mayusculas del mismo correo comparten contador', $estadosE[5] === 429, json_encode($estadosE));

if ($ipOriginal === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $ipOriginal;
}
$limpiarThrottle();

// Detras de Apache (mod_php o proxy_fcgi) el Bearer no llega como
// HTTP_AUTHORIZATION sino como REDIRECT_HTTP_AUTHORIZATION (regla del
// .htaccess). Sin este respaldo toda la API respondia 401 en Apache.
$servidorOriginal = $_SERVER;
unset($_SERVER['HTTP_AUTHORIZATION']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/auth/me';
$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer token-de-apache';
comprobar(
    'capture() toma el Bearer de REDIRECT_HTTP_AUTHORIZATION (Apache)',
    Request::capture()->bearerToken() === 'token-de-apache'
);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token-directo';
comprobar(
    'capture() prefiere HTTP_AUTHORIZATION cuando existe',
    Request::capture()->bearerToken() === 'token-directo'
);
$_SERVER = $servidorOriginal;

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
