<?php

declare(strict_types=1);

/**
 * Prueba de la Fase G4: resolucion de alertas desde la interfaz web (sesion + CSRF),
 * pantalla /auditoria (permiso, filtros, paginacion, escape) y auditoria de las
 * importaciones masivas de DIVIPOL y de testigos.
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
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Request;
use App\Core\Session;
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountValidation;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\Auditoria;
use App\Services\DivipolImportService;
use App\Services\TestigoImportService;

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

function limpiarTodo(): void
{
    global $db;

    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
        'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
        'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs',
        'divipol_importaciones', 'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones',
        'campana_user', 'campanas', 'cargos_electorales',
        'personal_access_tokens', 'users', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
    ] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    // TRUNCATE no dispara los triggers de solo insercion.
    $db->exec('TRUNCATE TABLE `auditoria`');
}

function usuarioDe(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N' . $doc, 'last_name' => 'A',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$temporal = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g4_' . bin2hex(random_bytes(4));
mkdir($temporal);
$archivosGuardados = [];
register_shutdown_function(static function () use ($temporal, &$archivosGuardados): void {
    foreach ($archivosGuardados as $ruta) {
        @unlink($ruta);
    }
    foreach (glob($temporal . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($temporal);
});

// =====================================================================
echo "=== 1. Importaciones masivas: auditoria ===\n";

limpiarTodo();

foreach ([['05', 'Antioquia'], ['11', 'Bogota D.C.'], ['76', 'Valle del Cauca'], ['99', 'Vichada']] as [$codigo, $nombre]) {
    $db->affectingStatement('INSERT INTO departamentos (codigo, nombre, created_at, updated_at) VALUES (?, ?, NOW(), NOW())', [$codigo, $nombre]);
}
foreach ([['05001', '05', '001', 'Medellin'], ['11001', '11', '001', 'Bogota D.C.'], ['76275', '76', '275', 'Florida']] as [$codigo, $dd, $mmm, $nombre]) {
    $db->affectingStatement(
        'INSERT INTO municipios (codigo, codigo_departamento, codigo_municipio, nombre, departamento_id, tipo, created_at, updated_at)'
        . " VALUES (?, ?, ?, ?, (SELECT id FROM departamentos WHERE codigo = ?), 'municipio', NOW(), NOW())",
        [$codigo, $dd, $mmm, $nombre, $dd]
    );
}

$adminI = usuarioDe('admin_campana', 'g4-imp-admin@plataforma.test', '5111111111');
$cargoI = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campanaI = Campana::create([
    'nombre' => 'Campana G4 imp', 'slug' => 'campana-g4-imp', 'cargo_electoral_id' => $cargoI->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa',
]);

$divipol = new DivipolImportService();
$fixture = $base . '/tests/fixtures/divipol/registraduria_oficial.csv';
$subida = static fn (string $ruta): array => ['name' => basename($ruta), 'tmp_name' => $ruta, 'size' => filesize($ruta), 'error' => UPLOAD_ERR_OK];

$entradas = static fn (string $accion): array => $GLOBALS['db']->select('SELECT * FROM `auditoria` WHERE `accion` = ? ORDER BY `id`', [$accion]);

// Con usuario: la entrada se atribuye a quien pidio la importacion.
$imp = $divipol->registrar($adminI, $subida($fixture), 'registraduria_oficial', 'real');
$archivosGuardados[] = $divipol->rutaAbsoluta($imp);
$imp = $divipol->procesar((int) $imp->getKey());
$ini = $entradas('divipol.importar.inicio');
$fin = $entradas('divipol.importar.fin');
comprobar('DIVIPOL: queda una entrada de inicio y una de fin', count($ini) === 1 && count($fin) === 1, count($ini) . '/' . count($fin));
$dIni = json_decode((string) ($ini[0]['datos'] ?? 'null'), true) ?? [];
$dFin = json_decode((string) ($fin[0]['datos'] ?? 'null'), true) ?? [];
comprobar('el inicio lleva archivo, perfil, modo y usuario', ($dIni['archivo'] ?? '') === 'registraduria_oficial.csv' && ($dIni['perfil'] ?? '') === 'registraduria_oficial'
    && ($dIni['modo'] ?? '') === 'real' && (int) ($dIni['usuario_id'] ?? 0) === (int) $adminI->getKey(), json_encode($dIni));
comprobar('la entrada se atribuye al usuario que importo', (int) $ini[0]['user_id'] === (int) $adminI->getKey() && (int) $fin[0]['user_id'] === (int) $adminI->getKey());
comprobar('el fin lleva estado y conteos de creados, actualizados y errores',
    ($dFin['estado'] ?? '') === 'completada' && ($dFin['conteos']['puestos']['creados'] ?? -1) === 4 && ($dFin['conteos']['mesas']['creados'] ?? -1) === 11
    && isset($dFin['conteos']['puestos']['actualizados'], $dFin['conteos']['puestos']['errores']) && isset($dFin['filas_con_error']), json_encode($dFin));
comprobar('la entidad es la importacion', $ini[0]['entidad'] === 'divipol_importacion' && (int) $ini[0]['entidad_id'] === (int) $imp->getKey());
comprobar('no hay entradas individuales por mesa ni puesto (solo el resumen)', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `auditoria` WHERE `entidad` IN ('mesa', 'puesto_votacion')")['n'] === 0);

// Sin usuario (CLI): usuario null y origen 'cli'.
$db->exec('TRUNCATE TABLE `auditoria`');
$impCli = $divipol->registrar(null, $subida($fixture), 'registraduria_oficial', 'simulacion');
$archivosGuardados[] = $divipol->rutaAbsoluta($impCli);
$divipol->procesar((int) $impCli->getKey());
$ini = $entradas('divipol.importar.inicio');
$dIni = json_decode((string) ($ini[0]['datos'] ?? 'null'), true) ?? [];
comprobar('sin usuario: user_id null y origen cli', count($ini) === 1 && $ini[0]['user_id'] === null && ($dIni['origen'] ?? '') === 'cli' && array_key_exists('usuario_id', $dIni) && $dIni['usuario_id'] === null, json_encode($dIni));

// Importacion sin filas: tambien abre y cierra.
$db->exec('TRUNCATE TABLE `auditoria`');
$malo = $temporal . '/malo.csv';
file_put_contents($malo, "DD;MM;ZZ;PP;DEPARTAMENTO;MUNICIPIO;PUESTO;DIRECCION;MESAS\n");
$impMala = $divipol->registrar($adminI, $subida($malo), 'registraduria_oficial', 'real');
$archivosGuardados[] = $divipol->rutaAbsoluta($impMala);
$divipol->procesar((int) $impMala->getKey());
comprobar('una importacion sin filas tambien registra inicio y fin', count($entradas('divipol.importar.inicio')) === 1 && count($entradas('divipol.importar.fin')) === 1);

// Testigos.
$db->exec('TRUNCATE TABLE `auditoria`');
$testigos = new TestigoImportService();
$csv = $temporal . '/testigos.csv';
file_put_contents($csv, "\xEF\xBB\xBF" . implode("\r\n", [
    'cedula;nombres;apellidos;telefono;email;municipio;codigo_puesto;mesa;tipo',
    '7100000001;Ana;Uno;3001;ana@g4.test;Medellin;050010101;001;principal',
    '7100000002;Beto;Dos;3002;;05001;050010101;;principal',
    '7100000003;Carla;Tres;3003;;Medellin;999999999;;principal',
]) . "\r\n");
$impT = $testigos->registrar($adminI, (int) $campanaI->getKey(), $subida($csv), 'real');
$archivosGuardados[] = $testigos->rutaAbsoluta($impT);
$impT = $testigos->procesar((int) $impT->getKey());
$ini = $entradas('testigos.importar.inicio');
$fin = $entradas('testigos.importar.fin');
$tIni = json_decode((string) ($ini[0]['datos'] ?? 'null'), true) ?? [];
$tFin = json_decode((string) ($fin[0]['datos'] ?? 'null'), true) ?? [];
comprobar('testigos: una entrada de inicio y una de fin', count($ini) === 1 && count($fin) === 1, count($ini) . '/' . count($fin));
comprobar('el inicio lleva archivo, campana, modo y usuario', ($tIni['archivo'] ?? '') === 'testigos.csv' && (int) ($tIni['campana_id'] ?? 0) === (int) $campanaI->getKey()
    && ($tIni['modo'] ?? '') === 'real' && (int) $ini[0]['user_id'] === (int) $adminI->getKey(), json_encode($tIni));
comprobar('el fin lleva los conteos (creados 2, errores 1)', ($tFin['testigos']['creados'] ?? -1) === 2 && ($tFin['testigos']['errores'] ?? -1) === 1
    && ($tFin['filas_con_error'] ?? -1) === 1 && ($tFin['filas_leidas'] ?? -1) === 3 && ($tFin['estado'] ?? '') === 'completada', json_encode($tFin));
comprobar('no hay una entrada por cada testigo creado', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `auditoria` WHERE `accion` NOT LIKE 'testigos.importar.%'")['n'] === 0);

Auditoria::sinDetalle(static fn () => Auditoria::registrar('g4.silencio', 'prueba', 1));
Auditoria::registrar('g4.silencio.fuera', 'prueba', 1);
comprobar('Auditoria::sinDetalle silencia dentro y se restaura al salir', count($entradas('g4.silencio')) === 0 && count($entradas('g4.silencio.fuera')) === 1);

// =====================================================================
echo "=== 2. Preparacion de la interfaz web ===\n";

limpiarTodo();

$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$araucaM = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$puestoA = PuestoVotacion::create(['codigo' => 'PV-A', 'municipio_id' => $araucaM->getKey(), 'nombre' => 'Colegio A', 'direccion' => 'C1', 'numero_mesas' => 1]);
$mesaA = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puestoA->getKey(), 'votantes_habilitados' => 300]);
$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales', 'activa' => true]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $araucaM->getKey(),
]);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno', 'numero_tarjeton' => '02', 'activo' => true]);

$testigo = usuarioDe('testigo', 'g4-testigo@plataforma.test', '5222222222');
$coord = usuarioDe('coordinador', 'g4-coord@plataforma.test', '5333333333');
$admin = usuarioDe('admin_campana', 'g4-admin@plataforma.test', '5444444444');

$cargoC = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana G4', 'slug' => 'campana-g4', 'cargo_electoral_id' => $cargoC->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa',
]);
$rolTestigo = Role::where('name', 'testigo')->first();
$testigo->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puestoA->getKey(), 'mesa_id' => $mesaA->getKey(), 'tipo' => 'principal', 'is_active' => true,
]);

// Un acta con suma invalida deja alertas abiertas.
$jsonApi = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($testigo, 'prueba')];
$acta = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [
    'polling_table_id' => $mesaA->getKey(), 'election_position_id' => $alcaldia->getKey(),
    'total_sufragantes' => 999, 'votos_nulos' => 30, 'votos_no_marcados' => 20,
    'resultados' => [['candidate_id' => $candA->getKey(), 'votos' => 200], ['candidate_id' => $candB->getKey(), 'votos' => 150]],
], $jsonApi));
$recId = (int) ($acta->decoded()['data']['record_id'] ?? 0);
$alertas = PrecountValidation::where('precount_validations.precount_record_id', '=', $recId)->get();
comprobar('el acta de prueba deja alertas abiertas', $acta->status() === 201 && count($alertas) >= 1, $acta->content());
$alertaId = (int) $alertas[0]->getKey();

$html = ['Accept' => 'text/html'];
$jsonWeb = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$entrar = static function (User $u): void {
    $_SESSION = [];
    Session::login((int) $u->getKey());
};
$conCsrf = static fn (): array => $GLOBALS['jsonWeb'] + ['X-CSRF-Token' => Session::token()];

// =====================================================================
echo "=== 3. Resolver una alerta desde la interfaz ===\n";

$ruta = "/dia-d/alertas/{$alertaId}/resolver/datos";

$_SESSION = [];
$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Se hablo con el testigo.'], $jsonWeb));
comprobar('sin sesion no resuelve', in_array($r->status(), [302, 401], true), (string) $r->status());

$entrar($testigo);
$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Se hablo con el testigo.'], $conCsrf()));
comprobar('un testigo no resuelve alertas: 403', $r->status() === 403, (string) $r->status());

$entrar($coord);
$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Se hablo con el testigo.'], $jsonWeb));
comprobar('sin token CSRF no pasa (302) y la alerta sigue abierta', $r->status() === 302
    && PrecountValidation::find($alertaId)->getAttribute('resuelta') === false, (string) $r->status());

$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'corta'], $conCsrf()));
comprobar('nota de menos de 10 caracteres: 422', $r->status() === 422, $r->status() . ' ' . $r->content());
$r = $app->handle(Request::create('POST', $ruta, [], [], $conCsrf()));
comprobar('sin nota: 422', $r->status() === 422);
comprobar('la alerta sigue abierta tras los 422', PrecountValidation::find($alertaId)->getAttribute('resuelta') === false);

$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Se confirmo con el testigo por llamada.'], $conCsrf()));
$alerta = PrecountValidation::find($alertaId);
comprobar('coordinador con nota valida y CSRF: 200', $r->status() === 200 && $alerta->getAttribute('resuelta') === true, $r->content());
comprobar('guarda nota, quien y cuando', $alerta->getAttribute('nota_resolucion') === 'Se confirmo con el testigo por llamada.'
    && (int) $alerta->getAttribute('resuelta_por') === (int) $coord->getKey() && $alerta->getAttribute('resuelta_at') !== null);

$r = $app->handle(Request::create('POST', $ruta, [], ['nota' => 'Intento de resolverla otra vez.'], $conCsrf()));
comprobar('resolverla dos veces: 409', $r->status() === 409, (string) $r->status());

$r = $app->handle(Request::create('POST', '/dia-d/alertas/999999/resolver/datos', [], ['nota' => 'Una alerta que no existe.'], $conCsrf()));
comprobar('alerta inexistente: 404', $r->status() === 404, (string) $r->status());

$aud = $db->select("SELECT * FROM `auditoria` WHERE `accion` = 'alerta.resolver'");
$audDatos = json_decode((string) ($aud[0]['datos'] ?? 'null'), true) ?? [];
comprobar('la resolucion queda auditada con el usuario, la alerta y la nota', count($aud) === 1 && (int) $aud[0]['user_id'] === (int) $coord->getKey()
    && (int) $aud[0]['entidad_id'] === $alertaId && ($audDatos['nota'] ?? '') === 'Se confirmo con el testigo por llamada.', json_encode($aud));

// La pantalla de revision muestra el boton y la resolucion.
$pagina = $app->handle(Request::create('GET', "/dia-d/acta/{$recId}", [], [], $html));
$contenido = $pagina->content();
comprobar('la revision del acta carga el script de alertas y muestra la resuelta con quien y la nota', $pagina->status() === 200
    && str_contains($contenido, 'assets/js/revision-alertas.js') && str_contains($contenido, 'Resuelta por N5333333333')
    && str_contains($contenido, 'Se confirmo con el testigo por llamada.'), (string) $pagina->status());

if (count($alertas) > 1) {
    comprobar('las alertas abiertas muestran el boton Resolver', str_contains($contenido, 'data-resolver'));
    $r = $app->handle(Request::create('POST', '/dia-d/alertas/' . $alertas[1]->getKey() . '/resolver/datos', [], ['nota' => '<script>alert(1)</script> nota'], $conCsrf()));
    $pagina = $app->handle(Request::create('GET', "/dia-d/acta/{$recId}", [], [], $html));
    comprobar('una nota con <script> se muestra escapada', !str_contains($pagina->content(), '<script>alert(1)') && str_contains($pagina->content(), '&lt;script&gt;alert(1)'));
}

// =====================================================================
echo "=== 4. Pantalla /auditoria ===\n";

$_SESSION = [];
comprobar('sin sesion /auditoria redirige a la entrada', $app->handle(Request::create('GET', '/auditoria', [], [], $html))->status() === 302);
$entrar($coord);
comprobar('el coordinador (sin auditoria.view): 403 en la pantalla', $app->handle(Request::create('GET', '/auditoria', [], [], $html))->status() === 403);
comprobar('el coordinador: 403 en los datos', $app->handle(Request::create('GET', '/auditoria/datos', [], [], $jsonWeb))->status() === 403);
comprobar('el menu del coordinador no muestra Auditoria', !str_contains($app->handle(Request::create('GET', '/dashboard', [], [], $html))->content(), 'href="/auditoria"'));
$entrar($testigo);
comprobar('el testigo se redirige a /testigos', redirigeATestigos($app->handle(Request::create('GET', '/auditoria', [], [], $html))));

// Datos para filtros y paginacion.
for ($i = 1; $i <= 120; ++$i) {
    Auditoria::registrar('carga.masiva', 'lote', $i, ['n' => $i]);
}
Auditoria::registrar('xss.prueba', '<b>entidad</b>', 1, ['texto' => '<script>alert("x")</script>', 'otro' => 'valor']);
Auditoria::registrar('<i>accion</i>', 'lote', 2, ['n' => 0]);

$entrar($admin);
$pantalla = $app->handle(Request::create('GET', '/auditoria', [], [], $html));
$c = $pantalla->content();
comprobar('admin_campana ve la pantalla con su script y los filtros', $pantalla->status() === 200 && str_contains($c, 'assets/js/auditoria.js')
    && str_contains($c, 'name="desde"') && str_contains($c, 'name="hasta"') && str_contains($c, 'name="user_id"') && str_contains($c, 'name="accion"') && str_contains($c, 'name="entidad"'), (string) $pantalla->status());
comprobar('el menu muestra Auditoria con el permiso', str_contains($app->handle(Request::create('GET', '/dashboard', [], [], $html))->content(), 'href="/auditoria"'));
comprobar('el select de acciones trae las acciones distintas', substr_count($c, 'value="carga.masiva"') === 1 && str_contains($c, 'value="alerta.resolver"'));
comprobar('las acciones y entidades con HTML salen escapadas en los filtros', !str_contains($c, '<i>accion</i>') && str_contains($c, '&lt;i&gt;accion&lt;/i&gt;')
    && !str_contains($c, '<b>entidad</b>') && str_contains($c, '&lt;b&gt;entidad&lt;/b&gt;'));
comprobar('la pantalla no inserta el detalle "<script>" en el HTML', !str_contains($c, 'alert("x")'));

$q = static fn (array $params): array => $GLOBALS['app']->handle(Request::create('GET', '/auditoria/datos', $params, [], $GLOBALS['jsonWeb']))->decoded()['data'];
$p1 = $q(['accion' => 'carga.masiva']);
comprobar('paginacion: 120 registros, 50 por pagina, 3 paginas', $p1['total'] === 120 && $p1['per_page'] === 50 && $p1['last_page'] === 3 && count($p1['data']) === 50, json_encode(array_diff_key($p1, ['data' => 1])));
$p3 = $q(['accion' => 'carga.masiva', 'page' => 3]);
comprobar('la pagina 3 trae los 20 restantes', count($p3['data']) === 20 && (int) $p3['data'][19]['entidad_id'] === 1 && $p3['current_page'] === 3);
comprobar('el orden es del mas reciente al mas antiguo', (int) $p1['data'][0]['entidad_id'] === 120);

$hoy = substr(Dates::nowString(), 0, 10);
$ayer = date('Y-m-d', strtotime($hoy . ' -1 day'));
$manana = date('Y-m-d', strtotime($hoy . ' +1 day'));
comprobar('filtro por rango de fechas que incluye hoy', $q(['accion' => 'carga.masiva', 'desde' => $hoy, 'hasta' => $hoy])['total'] === 120);
comprobar('filtro hasta ayer: nada', $q(['accion' => 'carga.masiva', 'hasta' => $ayer])['total'] === 0);
comprobar('filtro desde manana: nada', $q(['accion' => 'carga.masiva', 'desde' => $manana])['total'] === 0);
comprobar('filtro por entidad', $q(['entidad' => 'lote'])['total'] === 121);
comprobar('filtro por accion y entidad combinados', $q(['accion' => '<i>accion</i>', 'entidad' => 'lote'])['total'] === 1);
$delCoord = $q(['user_id' => (string) $coord->getKey()]);
comprobar('filtro por usuario: solo sus acciones', $delCoord['total'] >= 1
    && count(array_filter($delCoord['data'], static fn (array $f): bool => (int) $f['user_id'] !== (int) $coord->getKey())) === 0, (string) $delCoord['total']);
comprobar('una fecha invalida: 422', $app->handle(Request::create('GET', '/auditoria/datos', ['desde' => 'no-es-fecha'], [], $jsonWeb))->status() === 422);
$inyeccion = $app->handle(Request::create('GET', '/auditoria/datos', ['accion' => "x' OR '1'='1"], [], $jsonWeb));
comprobar("una inyeccion SQL en 'accion' no devuelve nada (consulta parametrizada)", $inyeccion->status() === 200 && $inyeccion->decoded()['data']['total'] === 0);

$xss = $q(['accion' => 'xss.prueba']);
comprobar('el detalle con <script> llega como dato (el JS lo pinta con textContent)', $xss['total'] === 1 && ($xss['data'][0]['datos']['texto'] ?? '') === '<script>alert("x")</script>');
$js = (string) file_get_contents($base . '/assets/js/auditoria.js');
comprobar('auditoria.js no usa innerHTML ni similares (todo con textContent)', !preg_match('/innerHTML|insertAdjacentHTML|outerHTML|document\.write|eval\(/', $js) && str_contains($js, 'textContent'));
$jsAlertas = (string) file_get_contents($base . '/assets/js/revision-alertas.js');
comprobar('revision-alertas.js no usa innerHTML ni similares', !preg_match('/innerHTML|insertAdjacentHTML|outerHTML|document\.write|eval\(/', $jsAlertas));

$mutar = $app->handle(Request::create('POST', '/auditoria/datos', [], ['accion' => 'x'], $conCsrf()));
comprobar('la auditoria es de solo lectura: no hay ruta de escritura', in_array($mutar->status(), [404, 405], true), (string) $mutar->status());
$borrar = $app->handle(Request::create('DELETE', '/auditoria/datos', [], [], $conCsrf()));
comprobar('tampoco DELETE', in_array($borrar->status(), [404, 405], true), (string) $borrar->status());
$_SESSION = [];

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
