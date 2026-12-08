<?php

declare(strict_types=1);

/**
 * Prueba de la Fase C: modulo de testigos.
 *
 * Cubre el registro (CRUD transaccional y login por cedula), la asignacion
 * (duplicados, mesa ajena), la cobertura con cifras exactas sobre un
 * fixture conocido, la importacion masiva (ida y vuelta, idempotencia,
 * errores por fila, simulacion, cola y XLSX), la llegada del dia D (dentro y
 * fuera de rango, sin GPS, sin conexion), Geo::distanciaMetros contra valores
 * conocidos, las credenciales en PDF, los Excel, los permisos y las
 * pantallas web.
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
use App\Core\Response;
use App\Core\Session;
use App\Core\Worker;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoImportacion;
use App\Models\TestigoPerfil;
use App\Models\User;
use App\Services\TestigoService;
use App\Support\Geo;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$app = App::boot($base);
$db = Database::connection();

// Los archivos subidos y los temporales van a un directorio aparte, no a storage/.
$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'testigos-test-' . bin2hex(random_bytes(4));
mkdir($temporal . DIRECTORY_SEPARATOR . 'subidos', 0775, true);
Config::set('testigos.directorio', $temporal . DIRECTORY_SEPARATOR . 'subidos');

register_shutdown_function(static function () use ($temporal): void {
    foreach (glob($temporal . '/{,subidos/}*', GLOB_BRACE) ?: [] as $archivo) {
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }

    @rmdir($temporal . '/subidos');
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

function cuenta(string $tabla, string $donde = '1 = 1', array $bind = []): int
{
    global $db;

    return (int) ($db->selectOne("SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}", $bind)['n'] ?? 0);
}

// ---------------------------------------------------------------------
// Datos de partida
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

$antioquia = Departamento::create(['codigo' => '05', 'nombre' => 'Antioquia', 'region' => 'Andina']);
$cundinamarca = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);

function municipio(string $codigo, string $nombre, Departamento $depto): Municipio
{
    return Municipio::create([
        'codigo' => $codigo, 'codigo_departamento' => substr($codigo, 0, 2), 'codigo_municipio' => substr($codigo, 2, 3),
        'nombre' => $nombre, 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
    ]);
}

$medellin = municipio('05001', 'Medellin', $antioquia);
$abejorral = municipio('05002', 'Abejorral', $antioquia);
$bogota = municipio('25001', 'Bogota D.C.', $cundinamarca);

// Puesto A (4 mesas) y B (3 mesas) en Medellin, C (2) en Abejorral, D (1) en Bogota.
const PUESTO_A_LAT = 6.2518;
const PUESTO_A_LNG = -75.5636;
const PUESTO_B_LAT = 6.2600;
const PUESTO_B_LNG = -75.5700;

function puesto(string $codigo, string $nombre, Municipio $muni, int $mesas, ?float $lat, ?float $lng): array
{
    $puesto = PuestoVotacion::create([
        'codigo' => $codigo, 'municipio_id' => $muni->getKey(), 'nombre' => $nombre,
        'direccion' => 'Calle ' . $nombre, 'numero_mesas' => $mesas, 'latitud' => $lat, 'longitud' => $lng,
    ]);
    $ids = [];

    for ($i = 1; $i <= $mesas; ++$i) {
        $mesa = Mesa::create(['numero' => str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 300]);
        $ids[$i] = (int) $mesa->getKey();
    }

    return [$puesto, $ids];
}

[$puestoA, $mesasA] = puesto('050010101', 'Colegio A', $medellin, 4, PUESTO_A_LAT, PUESTO_A_LNG);
[$puestoB, $mesasB] = puesto('050010102', 'Colegio B', $medellin, 3, PUESTO_B_LAT, PUESTO_B_LNG);
[$puestoC, $mesasC] = puesto('050020101', 'Colegio C', $abejorral, 2, 6.1500, -75.4300);
[$puestoD, $mesasD] = puesto('250010101', 'Colegio D', $bogota, 1, null, null);

$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$nuevaCampana = static fn (string $nombre, string $slug): Campana => Campana::create([
    'nombre' => $nombre, 'slug' => $slug, 'cargo_electoral_id' => $cargo->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata', 'estado' => 'activa',
]);
$campana = $nuevaCampana('Campana Uno', 'campana-uno');
$campanaAjena = $nuevaCampana('Campana Ajena', 'campana-ajena');
$campanaImp = $nuevaCampana('Campana Importada', 'campana-importada');

$rol = static fn (string $nombre): Role => Role::where('name', $nombre)->first();

function crearUsuario(Role $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC',
        'document_number' => $doc, 'role_id' => $rol->getKey(), 'is_active' => true,
    ]);
}

$admin = crearUsuario($rol('admin_campana'), 'admin@plataforma.test', '1000000001');
$coord = crearUsuario($rol('coordinador'), 'coord@plataforma.test', '1000000002');
$coordAjeno = crearUsuario($rol('coordinador'), 'coordajeno@plataforma.test', '1000000003');
$analista = crearUsuario($rol('analista'), 'analista@plataforma.test', '1000000004');
$testigoViejo = crearUsuario($rol('testigo'), 'viejo@plataforma.test', '1000000005');

foreach ([[$admin, $campana], [$admin, $campanaImp], [$coord, $campana], [$coord, $campanaImp], [$coordAjeno, $campanaAjena], [$analista, $campana], [$testigoViejo, $campana]] as [$u, $c]) {
    $u->campanas()->attach($c->getKey(), ['role_id' => $u->getAttribute('role_id'), 'is_active' => 1]);
}

$cab = static fn (User $u): array => ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$llamar = static function (string $metodo, string $ruta, ?User $u = null, array $campos = [], array $archivos = [], array $query = []) use ($app, $cab): Response {
    $cabeceras = $u === null ? ['Accept' => 'application/json'] : $cab($u);

    return $app->handle(Request::create($metodo, $ruta, $query, $campos, $cabeceras, $archivos));
};
$json = static fn (Response $r): array => json_decode($r->content(), true) ?? [];

/** Entra al login sin que el limite de 5 intentos por minuto estorbe a la prueba. */
$login = static function (array $campos) use ($app, $base): Response {
    foreach (glob($base . '/storage/cache/throttle/*') ?: [] as $archivo) {
        @unlink($archivo);
    }

    return $app->handle(Request::create('POST', '/api/auth/login', [], $campos, ['Accept' => 'application/json']));
};

// =====================================================================
echo "=== 1. Permisos ===\n";
// =====================================================================

$testigoPrueba = (new TestigoService())->crear((int) $campana->getKey(), [
    'cedula' => '8000000000', 'nombres' => 'Prueba', 'apellidos' => 'Permisos',
]);
$usuarioTestigo = $testigoPrueba['user'];

foreach ([['GET', '/api/testigos'], ['POST', '/api/testigos'], ['GET', '/api/testigos/cobertura'], ['GET', '/api/testigos/credenciales'],
    ['POST', '/api/testigos/importar'], ['GET', '/api/testigos/importar/plantilla'], ['GET', '/api/testigos/exportar/registraduria']] as [$m, $ruta]) {
    $r = $llamar($m, $ruta, $usuarioTestigo);
    comprobar("el testigo recibe 403 en {$m} {$ruta}", $r->status() === 403, (string) $r->status());
}

comprobar('sin token: 401', $llamar('GET', '/api/testigos')->status() === 401);
comprobar('el analista no ve testigos: 403', $llamar('GET', '/api/testigos', $analista)->status() === 403);
comprobar('el coordinador lista testigos: 200', $llamar('GET', '/api/testigos', $coord)->status() === 200);
comprobar('el admin de campana lista testigos: 200', $llamar('GET', '/api/testigos', $admin)->status() === 200);
comprobar('el coordinador ve la cobertura: 200', $llamar('GET', '/api/testigos/cobertura', $coord)->status() === 200);

$coordPermisos = $rol('coordinador')->permissionList();
comprobar('coordinador y admin tienen testigos.view y testigos.manage', in_array('testigos.view', $coordPermisos, true)
    && in_array('testigos.manage', $coordPermisos, true) && in_array('testigos.manage', $rol('admin_campana')->permissionList(), true));
comprobar('el testigo no tiene esos permisos', !in_array('testigos.view', $rol('testigo')->permissionList(), true));

$idxCobertura = $db->selectOne(
    "SELECT COUNT(*) AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()"
    . " AND TABLE_NAME = 'testigo_asignaciones' AND INDEX_NAME = 'testigo_asignaciones_cobertura_index'"
);
comprobar('existe el indice de cobertura de asignaciones', (int) $idxCobertura['n'] > 0);

// Se retira al testigo de prueba para no contaminar las cifras de cobertura.
$db->affectingStatement('DELETE FROM testigo_perfiles WHERE cedula = ?', ['8000000000']);
$db->affectingStatement('DELETE FROM campana_user WHERE user_id = ?', [$usuarioTestigo->getKey()]);
$db->affectingStatement('DELETE FROM users WHERE id = ?', [$usuarioTestigo->getKey()]);

// =====================================================================
echo "=== 2. CRUD de testigos ===\n";
// =====================================================================

$nuevo = static function (string $cedula, string $nombres, string $apellidos, array $extra = []) use ($llamar, $coord): Response {
    return $llamar('POST', '/api/testigos', $coord, ['cedula' => $cedula, 'nombres' => $nombres, 'apellidos' => $apellidos] + $extra);
};

$usuariosAntes = cuenta('users');
$r = $nuevo('9000000001', 'Teresa', 'Uno');
$t1 = $json($r)['data'] ?? [];
comprobar('crear testigo: 201', $r->status() === 201, $r->status() . ' ' . $r->content());
comprobar('devuelve una clave inicial aleatoria de 8 caracteres', strlen((string) ($t1['clave_inicial'] ?? '')) === 8);
comprobar('crea el usuario con rol testigo', cuenta('users u JOIN roles r ON r.id = u.role_id', "u.document_number = '9000000001' AND r.name = 'testigo'") === 1);
comprobar('crea el vinculo activo con la campana', cuenta('campana_user', 'user_id = ? AND campana_id = ? AND is_active = 1', [$t1['user_id'] ?? 0, $campana->getKey()]) === 1);
comprobar('crea el perfil en estado reclutado', cuenta('testigo_perfiles', "cedula = '9000000001' AND estado = 'reclutado' AND campana_id = ?", [$campana->getKey()]) === 1);
comprobar('sin correo se genera un correo tecnico', ($t1['email_acceso'] ?? '') === '9000000001@testigos.invalid' && ($t1['sin_correo'] ?? false) === true);

$r = $nuevo('9000000002', 'Tomas', 'Dos', ['email' => 'Tomas@Correo.Test', 'telefono' => '3001112222']);
$t2 = $json($r)['data'] ?? [];
comprobar('con correo se usa para el acceso (en minusculas)', ($t2['email_acceso'] ?? '') === 'tomas@correo.test' && ($t2['telefono'] ?? '') === '3001112222', $r->content());

$r = $nuevo('9000000001', 'Otra', 'Persona');
comprobar('cedula repetida en la campana: 422', $r->status() === 422, (string) $r->status());
$r = $nuevo('9000000003', 'Correo', 'Repetido', ['email' => 'tomas@correo.test']);
comprobar('correo ya usado por otro usuario: 422', $r->status() === 422, (string) $r->status());
comprobar('y no deja usuario ni perfil huerfanos', cuenta('users', "document_number = '9000000003'") === 0 && cuenta('testigo_perfiles', "cedula = '9000000003'") === 0);
$r = $nuevo('1000000002', 'Es', 'Coordinador');
comprobar('una cedula de un usuario que no es testigo: 422', $r->status() === 422);
$r = $llamar('POST', '/api/testigos', $coord, ['nombres' => 'Sin', 'apellidos' => 'Cedula']);
comprobar('falta la cedula: 422', $r->status() === 422);

// Transaccionalidad: una falla al final (clave ajena inexistente) deshace usuario y vinculo.
$usuariosAntes = cuenta('users');
$vinculosAntes = cuenta('campana_user');
$fallo = false;

try {
    (new TestigoService())->crear((int) $campana->getKey(), [
        'cedula' => '9000000099', 'nombres' => 'Falla', 'apellidos' => 'Final', 'municipio_residencia_id' => 999999999,
    ]);
} catch (Throwable $e) {
    $fallo = true;
}

comprobar('si falla el perfil se deshace todo (transaccion)', $fallo && cuenta('users') === $usuariosAntes
    && cuenta('campana_user') === $vinculosAntes && cuenta('users', "document_number = '9000000099'") === 0);

// Login por cedula.
$clave1 = (string) $t1['clave_inicial'];
$r = $login(['cedula' => '9000000001', 'password' => $clave1]);
comprobar('el testigo entra con su cedula y la clave inicial', $r->status() === 200 && isset($json($r)['data']['token']), $r->status() . ' ' . $r->content());
comprobar('login con la cedula con puntos tambien', $login(['cedula' => '9.000.000.001', 'password' => $clave1])->status() === 200);
comprobar('clave incorrecta: 401', $login(['cedula' => '9000000001', 'password' => 'incorrecta'])->status() === 401);
comprobar('cedula inexistente: 401', $login(['cedula' => '9111111111', 'password' => $clave1])->status() === 401);
comprobar('la cedula de un coordinador no sirve para entrar: 401', $login(['cedula' => '1000000002', 'password' => 'ClaveSegura123'])->status() === 401);
comprobar('el login con correo sigue funcionando', $login(['email' => 'coord@plataforma.test', 'password' => 'ClaveSegura123'])->status() === 200);
comprobar('sin correo ni cedula: 422', $login(['password' => 'x'])->status() === 422);

// Ficha, edicion y listado.
$id1 = (int) $t1['id'];
$r = $llamar('GET', "/api/testigos/{$id1}", $coord);
$ficha = $json($r)['data'] ?? [];
comprobar('la ficha no vuelve a mostrar la clave ni el hash', $r->status() === 200 && !isset($ficha['clave_inicial']) && !str_contains($r->content(), 'password'));

$r = $llamar('PUT', "/api/testigos/{$id1}", $coord, ['telefono' => '3109998888', 'nombres' => 'Teresa Maria', 'estado' => 'acreditado']);
$ficha = $json($r)['data'] ?? [];
comprobar('actualizar: 200 con los datos nuevos', $r->status() === 200 && $ficha['telefono'] === '3109998888' && $ficha['nombres'] === 'Teresa Maria' && $ficha['estado'] === 'acreditado', $r->content());
comprobar('acreditar fija las fechas de capacitacion y acreditacion', $ficha['acreditado_at'] !== null && $ficha['capacitado_at'] !== null);
comprobar('el nombre del usuario cambia tambien', cuenta('users', "id = ? AND first_name = 'Teresa Maria'", [$ficha['user_id']]) === 1);
comprobar('un id inexistente da 404', $llamar('GET', '/api/testigos/99999999', $coord)->status() === 404);
comprobar('el coordinador de otra campana no ve la ficha: 403', $llamar('GET', "/api/testigos/{$id1}", $coordAjeno)->status() === 403);
comprobar('ni la edita', $llamar('PUT', "/api/testigos/{$id1}", $coordAjeno, ['nombres' => 'X'])->status() === 403);

$r = $llamar('GET', '/api/testigos', $coord, [], [], ['search' => 'Tomas']);
comprobar('el listado busca por nombre', ($json($r)['meta']['total'] ?? 0) === 1 && ($json($r)['data'][0]['cedula'] ?? '') === '9000000002', $r->content());
$r = $llamar('GET', '/api/testigos', $coord, [], [], ['search' => '9000000001']);
comprobar('busca por cedula', ($json($r)['meta']['total'] ?? 0) === 1);
$r = $llamar('GET', '/api/testigos', $coord, [], [], ['estado' => 'acreditado']);
comprobar('filtra por estado', ($json($r)['meta']['total'] ?? 0) === 1);
$r = $llamar('GET', '/api/testigos', $coordAjeno);
comprobar('otra campana no ve estos testigos', ($json($r)['meta']['total'] ?? -1) === 0);

// Restablecer clave: el codigo anterior deja de servir y se cierran las sesiones.
$tokenViejo = $login(['cedula' => '9000000001', 'password' => $clave1]);
$tokenViejoValor = (string) ($json($tokenViejo)['data']['token'] ?? '');
$r = $llamar('POST', "/api/testigos/{$id1}/restablecer-clave", $coord);
$claveNueva = (string) ($json($r)['data']['clave'] ?? '');
comprobar('restablecer clave: 200 con un codigo nuevo', $r->status() === 200 && strlen($claveNueva) === 8 && $claveNueva !== $clave1);
comprobar('el codigo anterior ya no entra', $login(['cedula' => '9000000001', 'password' => $clave1])->status() === 401);
comprobar('el codigo nuevo entra', $login(['cedula' => '9000000001', 'password' => $claveNueva])->status() === 200);
$meViejo = $app->handle(Request::create('GET', '/api/auth/me', [], [], ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $tokenViejoValor]));
comprobar('las sesiones abiertas se cierran', $meViejo->status() === 401, (string) $meViejo->status());
comprobar('el testigo no puede restablecer claves: 403', $llamar('POST', "/api/testigos/{$id1}/restablecer-clave", User::find((int) $t1['user_id']))->status() === 403);

// =====================================================================
echo "=== 3. Asignacion ===\n";
// =====================================================================

$t3 = $json($nuevo('9000000003', 'Tulio', 'Tres'))['data'];
$t4 = $json($nuevo('9000000004', 'Tania', 'Cuatro'))['data'];
$t5 = $json($nuevo('9000000005', 'Tatiana', 'Cinco'))['data'];
$t7 = $json($nuevo('9000000007', 'Tito', 'Siete'))['data'];
$id2 = (int) $t2['id'];
$id3 = (int) $t3['id'];
$id4 = (int) $t4['id'];
$id5 = (int) $t5['id'];
$id7 = (int) $t7['id'];

$asignar = static function (int $testigoId, int $puestoId, ?int $mesaId = null, string $tipo = 'principal', ?User $u = null) use ($llamar, $coord): Response {
    return $llamar('POST', "/api/testigos/{$testigoId}/asignaciones", $u ?? $coord, array_filter([
        'puesto_votacion_id' => $puestoId, 'mesa_id' => $mesaId, 'tipo' => $tipo,
    ], static fn ($v): bool => $v !== null));
};

$pA = (int) $puestoA->getKey();
$pB = (int) $puestoB->getKey();
$pC = (int) $puestoC->getKey();
$pD = (int) $puestoD->getKey();

$r = $asignar($id1, $pA);
comprobar('asignar un testigo al puesto completo: 201', $r->status() === 201, $r->status() . ' ' . $r->content());
comprobar('la respuesta lista las asignaciones del testigo', count($json($r)['data']['asignaciones'] ?? []) === 1);
$asignacionT1 = (int) ($json($r)['data']['asignacion_id'] ?? 0);

$r = $asignar($id1, $pA);
comprobar('asignar otra vez el mismo puesto completo: 422', $r->status() === 422, (string) $r->status());
$r = $asignar($id2, $pA);
comprobar('un segundo principal de puesto completo en el mismo puesto: 422', $r->status() === 422, $r->content());

$r = $asignar($id2, $pA, $mesasA[1]);
comprobar('asignar un testigo a una mesa: 201', $r->status() === 201, $r->status() . ' ' . $r->content());
$r = $asignar($id3, $pA, $mesasA[1]);
comprobar('segundo principal en la misma mesa: 422', $r->status() === 422, $r->status() . ' ' . $r->content());
comprobar('y no queda fila duplicada', cuenta('testigo_asignaciones', "campana_id = ? AND mesa_id = ? AND tipo = 'principal'", [$campana->getKey(), $mesasA[1]]) === 1);
$r = $asignar($id2, $pA, $mesasA[1]);
comprobar('el mismo testigo en la misma mesa dos veces: 422', $r->status() === 422);
$r = $asignar($id3, $pA, $mesasB[1]);
comprobar('una mesa que no es del puesto: 422', $r->status() === 422, $r->content());
$r = $asignar($id3, 99999999);
comprobar('un puesto inexistente: 422', $r->status() === 422, (string) $r->status());
$r = $llamar('POST', "/api/testigos/{$id3}/asignaciones", $coord, ['puesto_votacion_id' => $pB, 'tipo' => 'raro']);
comprobar('un tipo invalido: 422', $r->status() === 422);
comprobar('un testigo no puede asignar: 403', $asignar($id3, $pB, null, 'principal', User::find((int) $t1['user_id']))->status() === 403);

comprobar('B001 principal para Tulio: 201', $asignar($id3, $pB, $mesasB[1])->status() === 201);
comprobar('B003 suplente para Tulio: 201', $asignar($id3, $pB, $mesasB[3], 'suplente')->status() === 201);
comprobar('B002 principal para Tania: 201', $asignar($id4, $pB, $mesasB[2])->status() === 201);
comprobar('un suplente para la misma mesa que ya tiene suplente: 422', $asignar($id4, $pB, $mesasB[3], 'suplente')->status() === 422);

// Desasignar.
$r = $asignar($id4, $pD, $mesasD[1], 'remanente');
$asignacionTemporal = (int) ($json($r)['data']['asignacion_id'] ?? 0);
$r = $llamar('DELETE', "/api/testigos/{$id4}/asignaciones/{$asignacionTemporal}", $coord);
comprobar('desasignar: 200 y la fila desaparece', $r->status() === 200 && cuenta('testigo_asignaciones', 'id = ?', [$asignacionTemporal]) === 0, $r->content());
comprobar('desasignar una que no existe: 404', $llamar('DELETE', "/api/testigos/{$id4}/asignaciones/99999999", $coord)->status() === 404);
comprobar('no se puede desasignar la de otro testigo: 404', $llamar('DELETE', "/api/testigos/{$id4}/asignaciones/{$asignacionT1}", $coord)->status() === 404
    && cuenta('testigo_asignaciones', 'id = ?', [$asignacionT1]) === 1);

// Baja y reactivacion: Tatiana tiene una principal (C2) y una suplente (C1).
comprobar('C2 principal para Tatiana: 201', $asignar($id5, $pC, $mesasC[2])->status() === 201);
comprobar('C1 suplente para Tatiana: 201', $asignar($id5, $pC, $mesasC[1], 'suplente')->status() === 201);
$userT5 = (int) $t5['user_id'];
$claveT5 = (string) $t5['clave_inicial'];

$r = $llamar('DELETE', "/api/testigos/{$id5}", $coord);
comprobar('dar de baja: 200 y el perfil queda retirado', $r->status() === 200 && ($json($r)['data']['estado'] ?? '') === 'retirado' && ($json($r)['data']['is_active'] ?? true) === false, $r->content());
comprobar('la baja desactiva el vinculo con la campana', cuenta('campana_user', 'user_id = ? AND is_active = 1', [$userT5]) === 0);
comprobar('y todas sus asignaciones', cuenta('testigo_asignaciones', 'user_id = ? AND is_active = 1', [$userT5]) === 0 && cuenta('testigo_asignaciones', 'user_id = ?', [$userT5]) === 2);
comprobar('y el usuario ya no entra', $login(['cedula' => '9000000005', 'password' => $claveT5])->status() === 403);
comprobar('un testigo inactivo no se puede asignar: 422', $asignar($id5, $pD)->status() === 422);
comprobar('un reemplazo toma la mesa de un testigo dado de baja: 201', $asignar($id7, $pC, $mesasC[1], 'suplente')->status() === 201
    && cuenta('testigo_asignaciones', "mesa_id = ? AND tipo = 'suplente'", [$mesasC[1]]) === 1);

$r = $llamar('PUT', "/api/testigos/{$id5}", $coord, ['is_active' => true]);
comprobar('reactivar: 200', $r->status() === 200 && ($json($r)['data']['is_active'] ?? false) === true && ($json($r)['data']['estado'] ?? '') === 'reclutado', $r->content());
comprobar('reactivar devuelve el acceso y la asignacion libre', $login(['cedula' => '9000000005', 'password' => $claveT5])->status() === 200
    && cuenta('testigo_asignaciones', 'user_id = ? AND is_active = 1', [$userT5]) === 1);
$llamar('DELETE', "/api/testigos/{$id5}", $coord);
comprobar('se vuelve a dar de baja para las cifras de cobertura', cuenta('testigo_asignaciones', 'user_id = ? AND is_active = 1', [$userT5]) === 0);

// Otra campana con su propio testigo de puesto completo (no debe contar en la campana uno).
$t6 = $json($llamar('POST', '/api/testigos', $coordAjeno, ['cedula' => '9000000006', 'nombres' => 'Tadeo', 'apellidos' => 'Seis']))['data'];
$r = $asignar((int) $t6['id'], $pC, null, 'principal', $coordAjeno);
comprobar('la campana ajena asigna su propio testigo: 201', $r->status() === 201, $r->content());
comprobar('un coordinador no asigna testigos de otra campana: 403', $asignar($id3, $pD, null, 'principal', $coordAjeno)->status() === 403);

// =====================================================================
echo "=== 4. Cobertura (cifras exactas) ===\n";
// =====================================================================

$r = $llamar('GET', '/api/testigos/cobertura', $coord);
$cob = $json($r)['data'] ?? [];
$tot = $cob['totales'] ?? [];
comprobar('cobertura sin filtro: nivel departamento', $r->status() === 200 && ($cob['nivel'] ?? '') === 'departamento', $r->content());
comprobar('10 mesas, 6 con testigo principal, 4 sin cobertura y 60 %',
    ($tot['total_mesas'] ?? 0) === 10 && ($tot['cubiertas'] ?? 0) === 6 && ($tot['sin_cobertura'] ?? 0) === 4 && ($tot['porcentaje'] ?? 0) == 60.0 && ($tot['puestos'] ?? 0) === 4,
    json_encode($tot));
comprobar('3 mesas directas y 3 cubiertas por el puesto completo', ($tot['directas'] ?? 0) === 3 && ($tot['por_puesto'] ?? 0) === 3, json_encode($tot));

$filasDepto = array_column($cob['filas'] ?? [], null, 'nombre');
comprobar('Antioquia: 9 mesas, 6 cubiertas, 66,7 %', ($filasDepto['Antioquia']['total_mesas'] ?? 0) === 9 && ($filasDepto['Antioquia']['cubiertas'] ?? 0) === 6 && ($filasDepto['Antioquia']['porcentaje'] ?? 0) === 66.7, json_encode($filasDepto['Antioquia'] ?? null));
comprobar('Cundinamarca: 1 mesa, sin cobertura', ($filasDepto['Cundinamarca']['total_mesas'] ?? 0) === 1 && ($filasDepto['Cundinamarca']['cubiertas'] ?? 1) === 0 && ($filasDepto['Cundinamarca']['sin_cobertura'] ?? 0) === 1);

$r = $llamar('GET', '/api/testigos/cobertura', $coord, [], [], ['departamento_id' => $antioquia->getKey()]);
$cob = $json($r)['data'] ?? [];
$filas = array_column($cob['filas'] ?? [], null, 'nombre');
comprobar('con departamento_id baja al nivel municipio', ($cob['nivel'] ?? '') === 'municipio' && count($filas) === 2, json_encode($cob));
comprobar('Medellin: 7 mesas, 6 cubiertas, 85,7 %', ($filas['Medellin']['total_mesas'] ?? 0) === 7 && ($filas['Medellin']['cubiertas'] ?? 0) === 6 && ($filas['Medellin']['porcentaje'] ?? 0) === 85.7);
comprobar('Abejorral: 2 mesas, 0 cubiertas (la baja y el suplente no cuentan)', ($filas['Abejorral']['total_mesas'] ?? 0) === 2 && ($filas['Abejorral']['cubiertas'] ?? 1) === 0 && ($filas['Abejorral']['porcentaje'] ?? 1) == 0.0);

$r = $llamar('GET', '/api/testigos/cobertura', $coord, [], [], ['municipio_id' => $medellin->getKey()]);
$cob = $json($r)['data'] ?? [];
$filas = array_column($cob['filas'] ?? [], null, 'nombre');
comprobar('con municipio_id baja al nivel puesto', ($cob['nivel'] ?? '') === 'puesto' && count($filas) === 2);
comprobar('Colegio A: 4 mesas, todas cubiertas (1 directa y 3 por el puesto completo), 100 %',
    ($filas['Colegio A']['total_mesas'] ?? 0) === 4 && ($filas['Colegio A']['cubiertas'] ?? 0) === 4 && ($filas['Colegio A']['directas'] ?? 0) === 1
    && ($filas['Colegio A']['por_puesto'] ?? 0) === 3 && ($filas['Colegio A']['porcentaje'] ?? 0) == 100.0 && ($filas['Colegio A']['codigo'] ?? '') === '050010101',
    json_encode($filas['Colegio A'] ?? null));
comprobar('Colegio B: 3 mesas, 2 directas, 1 sin cobertura (el suplente no cuenta), 66,7 %',
    ($filas['Colegio B']['total_mesas'] ?? 0) === 3 && ($filas['Colegio B']['cubiertas'] ?? 0) === 2 && ($filas['Colegio B']['directas'] ?? 0) === 2
    && ($filas['Colegio B']['sin_cobertura'] ?? 0) === 1 && ($filas['Colegio B']['porcentaje'] ?? 0) === 66.7, json_encode($filas['Colegio B'] ?? null));

$r = $llamar('GET', '/api/testigos/cobertura', $coord, [], [], ['municipio_id' => $medellin->getKey(), 'solo_pendientes' => 1]);
comprobar('solo_pendientes deja los puestos con mesas sin cobertura', count($json($r)['data']['filas'] ?? []) === 1 && ($json($r)['data']['filas'][0]['nombre'] ?? '') === 'Colegio B');
$r = $llamar('GET', '/api/testigos/cobertura', $coord, [], [], ['puesto_id' => $pA]);
comprobar('un puesto concreto', count($json($r)['data']['filas'] ?? []) === 1 && ($json($r)['data']['totales']['cubiertas'] ?? 0) === 4);

$r = $llamar('GET', '/api/testigos/cobertura', $coordAjeno);
comprobar('la cobertura es por campana: la ajena solo ve su puesto completo (2 de 10)',
    ($json($r)['data']['totales']['cubiertas'] ?? 0) === 2 && ($json($r)['data']['totales']['total_mesas'] ?? 0) === 10, $r->content());

// Excel de cobertura.
$r = $llamar('GET', '/api/testigos/cobertura/exportar', $coord);
$contenido = $r->content();
comprobar('exportar la cobertura: un .xlsx', $r->status() === 200 && str_starts_with($contenido, 'PK') && str_contains($r->headers()['Content-Type'] ?? '', 'spreadsheetml'), $r->status() . ' ' . ($r->headers()['Content-Type'] ?? ''));
$archivoXlsx = $temporal . DIRECTORY_SEPARATOR . 'cobertura.xlsx';
file_put_contents($archivoXlsx, $contenido);
$hoja = IOFactory::load($archivoXlsx)->getActiveSheet()->toArray();
$ultima = end($hoja);
comprobar('el Excel trae encabezado, una fila por departamento y el total (10 mesas, 6 cubiertas)',
    count($hoja) === 4 && $hoja[0][0] === 'Nombre' && $ultima[0] === 'TOTAL' && in_array('10', $ultima) && in_array('6', $ultima), json_encode($hoja));

// EXPLAIN de la consulta por puesto: usa los indices y no recorre mesas ni asignaciones completas.
$explicacion = $db->select(
    'EXPLAIN SELECT (SELECT COUNT(*) FROM mesas m WHERE m.puesto_votacion_id = p.id) AS t,'
    . ' EXISTS (SELECT 1 FROM testigo_asignaciones a WHERE a.campana_id = ? AND a.puesto_votacion_id = p.id AND a.tipo = \'principal\' AND a.is_active = 1 AND a.mesa_id IS NULL) AS c'
    . ' FROM puestos_votacion p WHERE p.municipio_id = ?',
    [$campana->getKey(), $medellin->getKey()]
);
$sinIndice = array_filter($explicacion, static fn (array $f): bool => ($f['type'] ?? '') === 'ALL' && !in_array($f['table'] ?? '', ['p'], true));
comprobar('EXPLAIN: las subconsultas de cobertura usan indice', $sinIndice === [], json_encode($sinIndice));

// =====================================================================
echo "=== 5. Importacion masiva ===\n";
// =====================================================================

$idImp = (int) $campanaImp->getKey();
$escribirCsv = static function (string $nombre, array $filas) use ($temporal): string {
    $ruta = $temporal . DIRECTORY_SEPARATOR . $nombre;
    $texto = "\xEF\xBB\xBF" . implode("\r\n", array_map(static fn (array $f): string => implode(';', $f), $filas)) . "\r\n";
    file_put_contents($ruta, $texto);

    return $ruta;
};
$subida = static fn (string $ruta, string $nombre): array => ['archivo' => ['name' => $nombre, 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK, 'type' => 'text/csv']];
$cabeceraCsv = ['cedula', 'nombres', 'apellidos', 'telefono', 'email', 'municipio', 'codigo_puesto', 'mesa', 'tipo'];

$csv = $escribirCsv('testigos.csv', [
    $cabeceraCsv,
    ['7000000001', 'Ana', 'Uno', '3001', 'ana@imp.test', 'Medellin', '050010101', '001', 'principal'],
    ['7000000002', 'Beto', 'Dos', '3002', '', '05001', '050010101', '', 'principal'],
    ['7000000003', 'Carla', 'Tres', '3003', '', 'Medellin', '999999999', '', 'principal'],
    ['7000000001', 'Ana', 'Repetida', '3001', '', 'Medellin', '050010101', '002', 'principal'],
    ['7000000004', 'Dani', 'Cuatro', '3004', '', 'Medellin', '', '', ''],
    ['7000000005', 'Eva', 'Cinco', '3005', '', 'Medellin', '050010102', '099', 'principal'],
]);

$plantilla = $llamar('GET', '/api/testigos/importar/plantilla', $admin);
comprobar('la plantilla CSV se descarga con sus columnas', $plantilla->status() === 200 && str_contains($plantilla->content(), 'cedula;nombres;apellidos') && str_contains($plantilla->headers()['Content-Type'] ?? '', 'csv'), $plantilla->status() . '');

$usuariosAntes = cuenta('users');
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'simulacion'], $subida($csv, 'testigos.csv'));
$simu = $json($r)['data'] ?? [];
$res = $simu['resumen'] ?? [];
comprobar('simulacion: 201, completada y en linea', $r->status() === 201 && ($simu['estado'] ?? '') === 'completada' && ($json($r)['procesamiento'] ?? '') === 'en_linea', $r->status() . ' ' . $r->content());
comprobar('la simulacion no escribio usuarios, perfiles ni asignaciones',
    cuenta('users') === $usuariosAntes && cuenta('testigo_perfiles', 'campana_id = ?', [$idImp]) === 0 && cuenta('testigo_asignaciones', 'campana_id = ?', [$idImp]) === 0);
comprobar('pero informa 6 filas leidas, 3 con error, 3 testigos y 2 asignaciones por crear',
    ($res['filas_leidas'] ?? 0) === 6 && ($res['filas_con_error'] ?? 0) === 3 && ($res['testigos']['creados'] ?? 0) === 3 && ($res['asignaciones']['creadas'] ?? 0) === 2, json_encode($res));

$motivos = json_encode($simu['errores_detalle'] ?? [], JSON_UNESCAPED_UNICODE);
comprobar('detalla por fila: puesto inexistente, cedula repetida en el archivo y mesa inexistente',
    count($simu['errores_detalle'] ?? []) >= 3 && stripos($motivos, 'puesto') !== false && stripos($motivos, 'repetid') !== false && stripos($motivos, 'mesa') !== false, $motivos);

$r = $llamar('POST', "/api/testigos/importaciones/{$simu['id']}/confirmar", $admin);
$real = $json($r)['data'] ?? [];
$res = $real['resumen'] ?? [];
comprobar('confirmar la simulacion crea la importacion real', in_array($r->status(), [200, 201], true) && ($real['modo'] ?? '') === 'real' && ($real['estado'] ?? '') === 'completada'
    && ($real['simulacion_origen_id'] ?? 0) === $simu['id'], $r->status() . ' ' . $r->content());
comprobar('real: 3 testigos creados con usuario, vinculo activo y perfil',
    ($res['testigos']['creados'] ?? 0) === 3 && cuenta('testigo_perfiles', 'campana_id = ?', [$idImp]) === 3 && cuenta('users', "document_number IN ('7000000001','7000000002','7000000004')") === 3
    && cuenta('campana_user', 'campana_id = ? AND is_active = 1 AND user_id IN (SELECT user_id FROM testigo_perfiles WHERE campana_id = ?)', [$idImp, $idImp]) === 3, json_encode($res));
comprobar('real: 2 asignaciones (una mesa y un puesto completo)', ($res['asignaciones']['creadas'] ?? 0) === 2 && cuenta('testigo_asignaciones', 'campana_id = ? AND is_active = 1', [$idImp]) === 2);
comprobar('las filas con error no dejaron nada (ni Carla ni Eva)', cuenta('testigo_perfiles', "cedula IN ('7000000003','7000000005')") === 0 && cuenta('users', "document_number IN ('7000000003','7000000005')") === 0);
comprobar('la primera aparicion de la cedula duplicada prevalece', cuenta('testigo_perfiles', "cedula = '7000000001' AND campana_id = ?", [$idImp]) === 1
    && cuenta('users', "document_number = '7000000001' AND last_name = 'Uno'") === 1);
comprobar('los nuevos no tienen una clave conocida: no entran con la cedula', $login(['cedula' => '7000000001', 'password' => '7000000001'])->status() === 401);
$ana = TestigoPerfil::where('cedula', '7000000001')->where('campana_id', $idImp)->first();
$rClave = $llamar('POST', '/api/testigos/' . $ana->getKey() . '/restablecer-clave', $admin, ['campana_id' => $idImp]);
comprobar('pero el coordinador emite su codigo y entra', $rClave->status() === 200
    && $login(['cedula' => '7000000001', 'password' => (string) ($json($rClave)['data']['clave'] ?? '')])->status() === 200);

// Idempotencia: el mismo archivo otra vez no crea nada.
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'real'], $subida($csv, 'testigos.csv'));
$res = $json($r)['data']['resumen'] ?? [];
comprobar('repetir el archivo no crea nada nuevo (idempotente)',
    ($res['testigos']['creados'] ?? -1) === 0 && ($res['asignaciones']['creadas'] ?? -1) === 0 && ($res['asignaciones']['sin_cambio'] ?? 0) === 2
    && cuenta('testigo_perfiles', 'campana_id = ?', [$idImp]) === 3 && cuenta('testigo_asignaciones', 'campana_id = ?', [$idImp]) === 2, json_encode($res));

// Upsert: la cedula existente se actualiza.
$csv2 = $escribirCsv('testigos2.csv', [
    $cabeceraCsv,
    ['7000000004', 'Daniela', 'Cuatro', '3999', '', 'Medellin', '050010102', '001', 'suplente'],
]);
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'real'], $subida($csv2, 'testigos2.csv'));
$res = $json($r)['data']['resumen'] ?? [];
comprobar('upsert: actualiza los datos del testigo existente y suma la asignacion',
    ($res['testigos']['actualizados'] ?? 0) === 1 && ($res['testigos']['creados'] ?? -1) === 0 && cuenta('testigo_perfiles', "cedula = '7000000004' AND telefono = '3999'") === 1
    && cuenta('users', "document_number = '7000000004' AND first_name = 'Daniela'") === 1 && cuenta('testigo_asignaciones', "campana_id = ? AND tipo = 'suplente' AND mesa_id = ?", [$idImp, $mesasB[1]]) === 1, json_encode($res));

// La plantilla descargada se importa tal cual.
$ruta = $temporal . DIRECTORY_SEPARATOR . 'plantilla.csv';
file_put_contents($ruta, $plantilla->content());
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'simulacion'], $subida($ruta, 'plantilla.csv'));
comprobar('ida y vuelta: la plantilla se lee sin errores de columnas', $r->status() === 201 && ($json($r)['data']['resumen']['filas_leidas'] ?? 0) === 2, $r->status() . ' ' . $r->content());

// Excel (xlsx) con los mismos encabezados.
$libro = new Spreadsheet();
$libro->getActiveSheet()->fromArray([$cabeceraCsv, ['7000000010', 'Xavier', 'Excel', '3010', '', 'Medellin', '050010102', '002', 'principal']]);
$rutaXlsx = $temporal . DIRECTORY_SEPARATOR . 'testigos.xlsx';
(new Xlsx($libro))->save($rutaXlsx);
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'real'], ['archivo' => ['name' => 'testigos.xlsx', 'tmp_name' => $rutaXlsx, 'size' => filesize($rutaXlsx), 'error' => UPLOAD_ERR_OK, 'type' => 'application/octet-stream']]);
comprobar('un .xlsx tambien se importa', ($json($r)['data']['resumen']['testigos']['creados'] ?? 0) === 1 && cuenta('testigo_perfiles', "cedula = '7000000010'") === 1, $r->status() . ' ' . $r->content());

// Validaciones del archivo.
$malo = $escribirCsv('malo.csv', [['foo', 'bar'], ['1', '2']]);
comprobar('un archivo sin las columnas obligatorias: 422', $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp], $subida($malo, 'malo.csv'))->status() === 422);
comprobar('sin archivo: 422', $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp])->status() === 422);
$txt = $temporal . DIRECTORY_SEPARATOR . 'x.txt';
file_put_contents($txt, 'x');
comprobar('una extension no permitida: 422', $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp], $subida($txt, 'x.txt'))->status() === 422);
comprobar('el coordinador de otra campana no importa en esta: 403', $llamar('POST', '/api/testigos/importar', $coordAjeno, ['campana_id' => $idImp], $subida($csv, 'testigos.csv'))->status() === 403);
comprobar('el listado de importaciones responde', $llamar('GET', '/api/testigos/importaciones', $admin, [], [], ['campana_id' => $idImp])->status() === 200);

// Archivos grandes: van a la cola y el trabajador los procesa.
Config::set('testigos.umbral_en_linea', 1);
$csv3 = $escribirCsv('testigos3.csv', [
    $cabeceraCsv,
    ['7000000020', 'Cola', 'Uno', '', '', 'Medellin', '', '', ''],
    ['7000000021', 'Cola', 'Dos', '', '', 'Medellin', '', '', ''],
]);
$r = $llamar('POST', '/api/testigos/importar', $admin, ['campana_id' => $idImp, 'modo' => 'real'], $subida($csv3, 'testigos3.csv'));
$idCola = (int) ($json($r)['data']['id'] ?? 0);
comprobar('sobre el umbral se encola: 201 y estado pendiente', $r->status() === 201 && ($json($r)['procesamiento'] ?? '') === 'cola' && ($json($r)['data']['estado'] ?? '') === 'pendiente', $r->content());
comprobar('el trabajo queda en la cola importaciones', cuenta('jobs', "queue = 'importaciones' AND payload LIKE '%testigos:importar%'") === 1);
$hechos = (new Worker())->trabajar('importaciones', 5);
comprobar('el trabajador procesa el trabajo', $hechos === 1, (string) $hechos);
$importado = TestigoImportacion::find($idCola);
comprobar('tras el trabajador la importacion queda completada con sus testigos',
    $importado?->getAttribute('estado') === 'completada' && cuenta('testigo_perfiles', "cedula IN ('7000000020','7000000021')") === 2, (string) $importado?->getAttribute('estado'));
Config::set('testigos.umbral_en_linea', 2000);

// =====================================================================
echo "=== 6. Geo::distanciaMetros ===\n";
// =====================================================================

comprobar('el mismo punto esta a 0 m', Geo::distanciaMetros(6.25, -75.56, 6.25, -75.56) === 0);
comprobar('un grado de latitud en el ecuador son 111 195 m', Geo::distanciaMetros(0.0, 0.0, 1.0, 0.0) === 111195, (string) Geo::distanciaMetros(0.0, 0.0, 1.0, 0.0));
comprobar('un grado de longitud en el ecuador tambien', Geo::distanciaMetros(0.0, 0.0, 0.0, 1.0) === 111195);
$bogMed = Geo::distanciaMetros(4.7110, -74.0721, 6.2442, -75.5812);
comprobar('Bogota a Medellin: unos 240 km en linea recta', $bogMed > 238000 && $bogMed < 243000, (string) $bogMed);
comprobar('es simetrica', Geo::distanciaMetros(4.7110, -74.0721, 6.2442, -75.5812) === Geo::distanciaMetros(6.2442, -75.5812, 4.7110, -74.0721));
comprobar('cruzar el antimeridiano da una distancia corta', Geo::distanciaMetros(0.0, 179.9, 0.0, -179.9) === 22239, (string) Geo::distanciaMetros(0.0, 179.9, 0.0, -179.9));

// =====================================================================
echo "=== 7. Llegada del dia D ===\n";
// =====================================================================

$usuarioT1 = User::find((int) $t1['user_id']);
$usuarioT3 = User::find((int) $t3['user_id']);
$usuarioT4 = User::find((int) $t4['user_id']);
$usuarioT2 = User::find((int) $t2['user_id']);

comprobar('la llegada exige estar autenticado: 401', $llamar('POST', '/api/testigos/llegada')->status() === 401);
comprobar('un coordinador sin asignaciones: 422', $llamar('POST', '/api/testigos/llegada', $coord, ['latitud' => 6.25, 'longitud' => -75.56])->status() === 422);
comprobar('latitud sin longitud: 422', $llamar('POST', '/api/testigos/llegada', $usuarioT1, ['latitud' => 6.25])->status() === 422);
comprobar('coordenadas fuera de dominio: 422', $llamar('POST', '/api/testigos/llegada', $usuarioT1, ['latitud' => 95, 'longitud' => 0])->status() === 422);
comprobar('un puesto donde no esta asignado: 422', $llamar('POST', '/api/testigos/llegada', $usuarioT1, ['puesto_id' => $pD])->status() === 422);

$r = $llamar('POST', '/api/testigos/llegada', $usuarioT1, ['latitud' => PUESTO_A_LAT + 0.0005, 'longitud' => PUESTO_A_LNG]);
$d = $json($r)['data'] ?? [];
comprobar('dentro del rango: registrada, sin avisos y a menos de 300 m', $r->status() === 200 && ($d['fuera_de_rango'] ?? true) === false && ($d['distancia_m'] ?? 999) < 300 && ($d['advertencias'] ?? [1]) === [] && ($d['puesto']['codigo'] ?? '') === '050010101', $r->content());
comprobar('guarda la hora y la distancia en la asignacion', cuenta('testigo_asignaciones', 'user_id = ? AND puesto_votacion_id = ? AND llegada_at IS NOT NULL AND llegada_distancia_m IS NOT NULL', [$usuarioT1->getKey(), $pA]) === 1);
$primera = $db->selectOne('SELECT llegada_at FROM testigo_asignaciones WHERE user_id = ? AND puesto_votacion_id = ?', [$usuarioT1->getKey(), $pA])['llegada_at'];
$r = $llamar('POST', '/api/testigos/llegada', $usuarioT1, ['latitud' => PUESTO_A_LAT, 'longitud' => PUESTO_A_LNG]);
comprobar('repetir el boton no mueve la primera llegada', ($json($r)['data']['ya_registrada'] ?? false) === true
    && $db->selectOne('SELECT llegada_at FROM testigo_asignaciones WHERE user_id = ? AND puesto_votacion_id = ?', [$usuarioT1->getKey(), $pA])['llegada_at'] === $primera);

$r = $llamar('POST', '/api/testigos/llegada', $usuarioT3, ['latitud' => PUESTO_B_LAT + 0.01, 'longitud' => PUESTO_B_LNG]);
$d = $json($r)['data'] ?? [];
comprobar('fuera de rango (unos 1,1 km): se registra pero avisa', $r->status() === 200 && ($d['fuera_de_rango'] ?? false) === true && ($d['distancia_m'] ?? 0) > 1000
    && ($d['advertencias'][0]['codigo'] ?? '') === 'fuera_de_rango', $r->content());

$r = $llamar('POST', '/api/testigos/llegada', $usuarioT2);
$d = $json($r)['data'] ?? [];
comprobar('sin GPS: se registra con aviso sin_gps y sin distancia', $r->status() === 200 && array_key_exists('distancia_m', $d) && $d['distancia_m'] === null && ($d['advertencias'][0]['codigo'] ?? '') === 'sin_gps' && ($d['llegada_at'] ?? null) !== null, $r->content());
$r = $llamar('POST', '/api/testigos/llegada', $usuarioT2, ['latitud' => PUESTO_A_LAT, 'longitud' => PUESTO_A_LNG]);
comprobar('un GPS posterior completa la llegada que no lo tenia', cuenta('testigo_asignaciones', 'user_id = ? AND puesto_votacion_id = ? AND llegada_lat IS NOT NULL', [$usuarioT2->getKey(), $pA]) === 1);

$hace = (new DateTimeImmutable('-3 hours'))->format('c');
$r = $llamar('POST', '/api/testigos/llegada', $usuarioT4, ['puesto_id' => $pB, 'latitud' => PUESTO_B_LAT, 'longitud' => PUESTO_B_LNG, 'registrada_at' => $hace]);
$llegadaAt = (string) ($json($r)['data']['llegada_at'] ?? '');
comprobar('desde la cola sin conexion conserva la hora real del toque', $r->status() === 200 && $llegadaAt !== '' && strtotime($llegadaAt) < time() - 2 * 3600, $llegadaAt);

// Panel de llegadas: puesto A principal = Beto? no: t1 (puesto completo) y t2 (mesa 1) llegaron; B = t3 fuera de rango, t4 dentro.
$r = $llamar('GET', '/api/testigos/llegadas', $coord);
$panel = $json($r)['data'] ?? [];
$totales = $panel['totales'] ?? [];
$puestos = array_column($panel['puestos'] ?? [], null, 'puesto');
comprobar('el panel responde y trae radio y totales', $r->status() === 200 && ($panel['radio_m'] ?? 0) === 300 && $totales !== [], $r->content());
comprobar('Colegio A: 2 asignados, 2 llegaron, 0 faltan', ($puestos['Colegio A']['asignados'] ?? 0) === 2 && ($puestos['Colegio A']['llegaron'] ?? 0) === 2 && ($puestos['Colegio A']['faltan'] ?? 1) === 0, json_encode($puestos['Colegio A'] ?? null));
comprobar('Colegio B: 2 asignados, 1 llego, 1 fuera de rango', ($puestos['Colegio B']['asignados'] ?? 0) === 2 && ($puestos['Colegio B']['llegaron'] ?? 0) === 1 && ($puestos['Colegio B']['fuera_de_rango'] ?? 0) === 1, json_encode($puestos['Colegio B'] ?? null));
$r = $llamar('GET', '/api/testigos/llegadas', $coord, [], [], ['solo_pendientes' => 1]);
$nombresPend = array_column($json($r)['data']['puestos'] ?? [], 'puesto');
comprobar('solo_pendientes deja el puesto con fuera de rango', in_array('Colegio B', $nombresPend, true) && !in_array('Colegio A', $nombresPend, true), json_encode($nombresPend));
comprobar('el testigo no ve el panel: 403', $llamar('GET', '/api/testigos/llegadas', $usuarioT1)->status() === 403);

// /testigos/mis-mesas (PWA) con la ampliacion.
$_SESSION = [];
$mm = $app->handle(Request::create('GET', '/testigos/mis-mesas', [], [], ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($usuarioT3, 'prueba')]));
$dm = $json($mm);
comprobar('mis-mesas conserva las claves y suma puesto_id, llegadas y radio_m', $mm->status() === 200 && isset($dm['data'][0]['puesto_id'], $dm['data'][0]['cargos']) && isset($dm['llegadas'], $dm['radio_m']), $mm->content());

// =====================================================================
echo "=== 8. PDF y Excel ===\n";
// =====================================================================

$r = $llamar('GET', "/api/testigos/{$id3}/credencial", $coord);
$paginasUna = preg_match_all('/\/Type\s*\/Page[^s]/', $r->content());
comprobar('credencial individual: PDF valido', $r->status() === 200 && str_starts_with($r->content(), '%PDF') && str_contains($r->headers()['Content-Type'] ?? '', 'pdf'), $r->status() . ' ' . substr($r->content(), 0, 80));
comprobar('credencial de otra campana: 403', $llamar('GET', "/api/testigos/{$id3}/credencial", $coordAjeno)->status() === 403);
$r = $llamar('GET', '/api/testigos/credenciales', $coord, [], [], ['puesto_id' => $pB]);
$pdfMasivo = $r->content();
comprobar('credenciales masivas por puesto: PDF con una pagina por testigo (el doble que la individual)', $r->status() === 200 && str_starts_with($pdfMasivo, '%PDF') && $paginasUna > 0 && preg_match_all('/\/Type\s*\/Page[^s]/', $pdfMasivo) === 2 * $paginasUna, (string) preg_match_all('/\/Type\s*\/Page[^s]/', $pdfMasivo) . ' vs ' . $paginasUna);
$r = $llamar('GET', '/api/testigos/credenciales', $coord, [], [], ['municipio_id' => $medellin->getKey()]);
comprobar('por municipio tambien', $r->status() === 200 && str_starts_with($r->content(), '%PDF'));
comprobar('sin filtro: 422', $llamar('GET', '/api/testigos/credenciales', $coord)->status() === 422);
comprobar('un municipio sin testigos: 404 o 422', in_array($llamar('GET', '/api/testigos/credenciales', $coord, [], [], ['municipio_id' => $bogota->getKey()])->status(), [404, 422], true));

$claveAntes = $db->selectOne('SELECT password FROM users WHERE id = ?', [$usuarioT3->getKey()])['password'];
$llamar('GET', '/api/testigos/credenciales', $coord, [], [], ['puesto_id' => $pB]);
comprobar('sin con_codigo no se toca ninguna clave', $db->selectOne('SELECT password FROM users WHERE id = ?', [$usuarioT3->getKey()])['password'] === $claveAntes);
$r = $llamar('GET', '/api/testigos/credenciales', $coord, [], [], ['puesto_id' => $pB, 'con_codigo' => 1]);
comprobar('con_codigo emite codigos nuevos y sigue siendo PDF', $r->status() === 200 && str_starts_with($r->content(), '%PDF')
    && $db->selectOne('SELECT password FROM users WHERE id = ?', [$usuarioT3->getKey()])['password'] !== $claveAntes);

$r = $llamar('GET', '/api/testigos/exportar/registraduria', $coord);
$xlsx = $temporal . DIRECTORY_SEPARATOR . 'registraduria.xlsx';
file_put_contents($xlsx, $r->content());
$hoja = $r->status() === 200 ? IOFactory::load($xlsx)->getActiveSheet()->toArray() : [];
$columnasEsperadas = array_keys((array) Config::get('testigos.registraduria_columnas', []));
comprobar('listado Registraduria: un .xlsx con las columnas de config', $r->status() === 200 && str_starts_with($r->content(), 'PK') && count($hoja) > 1 && count($hoja[0]) === count($columnasEsperadas), $r->status() . ' ' . json_encode($hoja[0] ?? null));
$todo = json_encode($hoja);
comprobar('lista a los testigos asignados con su cedula y puesto', str_contains($todo, '9000000003') && str_contains($todo, 'Colegio B') && !str_contains($todo, '9000000005'));
$r = $llamar('GET', '/api/testigos/exportar/registraduria', $coord, [], [], ['municipio_id' => $abejorral->getKey()]);
file_put_contents($xlsx, $r->content());
comprobar('filtra por municipio', $r->status() === 200 && !str_contains(json_encode(IOFactory::load($xlsx)->getActiveSheet()->toArray()), 'Colegio A'));

// =====================================================================
echo "=== 9. Pantallas web ===\n";
// =====================================================================

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $campos = [], array $query = [], array $archivos = []): Response => $app->handle(Request::create($metodo, $ruta, $query, $campos, $metodo === 'GET' ? ['Accept' => 'text/html'] : $form, $archivos));

$_SESSION = [];
comprobar('sin sesion la gestion redirige al login', $web('GET', '/gestion/testigos')->status() === 302);
$entrar($usuarioT1);
comprobar('el testigo se redirige a /testigos en la gestion', redirigeATestigos($web('GET', '/gestion/testigos')));
comprobar('y en la cobertura y la importacion', redirigeATestigos($web('GET', '/gestion/testigos/cobertura')) && redirigeATestigos($web('GET', '/gestion/testigos/importar')));
$entrar($analista);
comprobar('el analista tampoco entra', $web('GET', '/gestion/testigos')->status() === 403);

$entrar($coord);
$web('GET', '/gestion/testigos', [], ['campana_id' => $campana->getKey()]); // fija la campana activa de la sesion
$lista = $web('GET', '/gestion/testigos');
comprobar('el coordinador abre el listado', $lista->status() === 200 && str_contains($lista->content(), 'Teresa') && str_contains($lista->content(), 'Tomas'), (string) $lista->status());
comprobar('el menu lateral muestra Testigos', str_contains($lista->content(), 'href="/gestion/testigos"'));
comprobar('el listado filtra por busqueda', !str_contains($web('GET', '/gestion/testigos', [], ['search' => 'Tomas'])->content(), 'Tulio'));
comprobar('abre la ficha con las asignaciones', str_contains($web('GET', "/gestion/testigos/{$id3}")->content(), 'Colegio B'));
comprobar('abre el formulario de nuevo testigo', $web('GET', '/gestion/testigos/nuevo')->status() === 200);
comprobar('abre la cobertura con cifras', str_contains($web('GET', '/gestion/testigos/cobertura')->content(), 'Antioquia'));
comprobar('abre la pantalla del puesto', str_contains($web('GET', "/gestion/puestos/{$pB}")->content(), 'Colegio B'));
comprobar('abre la importacion y las credenciales', $web('GET', '/gestion/testigos/importar')->status() === 200 && $web('GET', '/gestion/testigos/credenciales')->status() === 200);
comprobar('descarga la plantilla desde la web', str_contains($web('GET', '/gestion/testigos/importar/plantilla')->content(), 'cedula;nombres'));
comprobar('descarga el PDF de una credencial desde la web', str_starts_with($web('GET', "/gestion/testigos/{$id3}/credencial")->content(), '%PDF'));
comprobar('descarga el Excel de cobertura desde la web', str_starts_with($web('GET', '/gestion/testigos/cobertura/exportar')->content(), 'PK'));
$mesasJson = $web('GET', "/gestion/puestos/{$pA}/mesas");
comprobar('el selector de mesas del puesto devuelve JSON', $mesasJson->status() === 200 && count(json_decode($mesasJson->content(), true)['data'] ?? []) === 4, $mesasJson->content());

// Alta por formulario web: sin token no pasa; con token crea y muestra la clave una sola vez.
$sinToken = $web('POST', '/gestion/testigos', ['cedula' => '9100000001', 'nombres' => 'Web', 'apellidos' => 'Sin Token']);
comprobar('un formulario sin token CSRF no crea', cuenta('testigo_perfiles', "cedula = '9100000001'") === 0, (string) $sinToken->status());
$crear = $web('POST', '/gestion/testigos', ['_token' => Session::token(), 'cedula' => '9100000001', 'nombres' => 'Web', 'apellidos' => 'Creada', 'telefono' => '3000000000']);
comprobar('con token crea el testigo y redirige a la ficha', $crear->status() === 302 && cuenta('testigo_perfiles', "cedula = '9100000001'") === 1, (string) $crear->status());
$ficha = $web('GET', '/gestion/testigos/' . (int) TestigoPerfil::where('cedula', '9100000001')->first()->getKey());
comprobar('la ficha muestra la clave inicial una sola vez', str_contains($ficha->content(), 'clave') || str_contains($ficha->content(), 'Clave'));
$otraVez = $web('GET', '/gestion/testigos/' . (int) TestigoPerfil::where('cedula', '9100000001')->first()->getKey());
comprobar('y al recargar ya no esta', !preg_match('/Clave inicial/i', $otraVez->content()));
$repetida = $web('POST', '/gestion/testigos', ['_token' => Session::token(), 'cedula' => '9100000001', 'nombres' => 'Dup', 'apellidos' => 'Dup']);
comprobar('una cedula repetida vuelve al formulario con el error', $repetida->status() === 302 && cuenta('testigo_perfiles', "cedula = '9100000001'") === 1);

// Asignar desde la ficha y desde el puesto.
$id9 = (int) TestigoPerfil::where('cedula', '9100000001')->first()->getKey();
$asigWeb = $web('POST', "/gestion/testigos/{$id9}/asignaciones", ['_token' => Session::token(), 'puesto_votacion_id' => $pC, 'mesa_id' => $mesasC[2], 'tipo' => 'principal']);
comprobar('asignar desde la ficha: redirige y crea', $asigWeb->status() === 302 && cuenta('testigo_asignaciones', 'mesa_id = ? AND is_active = 1 AND campana_id = ?', [$mesasC[2], $campana->getKey()]) === 1);
$dup = $web('POST', "/gestion/testigos/{$id9}/asignaciones", ['_token' => Session::token(), 'puesto_votacion_id' => $pC, 'mesa_id' => $mesasC[2], 'tipo' => 'principal']);
comprobar('la asignacion duplicada no crea otra fila', $dup->status() === 302 && cuenta('testigo_asignaciones', 'mesa_id = ? AND tipo = \'principal\' AND campana_id = ?', [$mesasC[2], $campana->getKey()]) === 1);
$enPuesto = $web('POST', "/gestion/puestos/{$pA}/asignaciones", ['_token' => Session::token(), 'cedula' => '9000000007', 'mesa_id' => $mesasA[2], 'tipo' => 'principal']);
comprobar('asignar desde la vista del puesto', $enPuesto->status() === 302 && cuenta('testigo_asignaciones', "mesa_id = ? AND tipo = 'principal' AND campana_id = ?", [$mesasA[2], $campana->getKey()]) === 1, (string) $enPuesto->status());
$asigId = (int) $db->selectOne('SELECT id FROM testigo_asignaciones WHERE mesa_id = ? AND tipo = \'principal\' AND campana_id = ?', [$mesasA[2], $campana->getKey()])['id'];
$quitar = $web('POST', "/gestion/testigos/{$id7}/asignaciones/{$asigId}/quitar", ['_token' => Session::token()]);
comprobar('quitar una asignacion desde la web', $quitar->status() === 302 && cuenta('testigo_asignaciones', 'id = ?', [$asigId]) === 0);

// Baja y reactivacion por la web.
$baja = $web('POST', "/gestion/testigos/{$id9}/baja", ['_token' => Session::token()]);
comprobar('dar de baja desde la web', $baja->status() === 302 && cuenta('testigo_perfiles', "id = ? AND estado = 'retirado'", [$id9]) === 1);
$react = $web('POST', "/gestion/testigos/{$id9}/reactivar", ['_token' => Session::token()]);
comprobar('reactivar desde la web', $react->status() === 302 && cuenta('testigo_perfiles', "id = ? AND estado <> 'retirado'", [$id9]) === 1);

// Importacion por web (JSON).
$subidaWeb = $web('POST', '/gestion/testigos/importar', ['_token' => Session::token(), 'modo' => 'simulacion', 'campana_id' => $idImp], [], $subida($csv2, 'testigos2.csv'));
comprobar('la importacion web acepta el archivo', in_array($subidaWeb->status(), [200, 201, 302], true), $subidaWeb->status() . ' ' . substr($subidaWeb->content(), 0, 200));

// Tablero del dia D con el widget.
$diaD = $web('GET', '/dia-d');
comprobar('el tablero del dia D muestra la cobertura y las llegadas a quien tiene testigos.view', $diaD->status() === 200 && str_contains($diaD->content(), 'Cobertura de mesas') && str_contains($diaD->content(), 'Faltan por llegar'), (string) $diaD->status());
$entrar($analista);
$diaDAnalista = $web('GET', '/dia-d');
comprobar('quien no tiene testigos.view no ve el widget', !str_contains($diaDAnalista->content(), 'Cobertura de mesas'), (string) $diaDAnalista->status());

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla > 0 ? 1 : 0);
