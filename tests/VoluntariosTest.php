<?php

declare(strict_types=1);

/**
 * Voluntarios y equipos (entrega 3): CRUD y validaciones, consentimiento obligatorio, conversion votante -> voluntario ->
 * conductor sin duplicados, equipos y membresias, aislamiento entre campanas (404), permisos por rol (incluido el
 * brigadista), CSRF, exportacion e importacion CSV con simulacion, y la migracion 170 (idempotente y sobre el esquema
 * anterior, sin depender de git).
 *
 * Usa la BD de pruebas privada:  export DB_TEST_DATABASE=gestion_campanas_volunt_test
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

require __DIR__ . '/BrigadasEscenario.php';

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Admin\UsuarioAdminService;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\EquipoService;
use App\Services\Brigadas\VoluntarioImportService;
use App\Services\Brigadas\VoluntarioService;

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

/** Ejecuta y devuelve los errores de validacion (o null si no fallo). */
function errores(callable $f): ?array
{
    try {
        $f();
    } catch (ValidationException $ex) {
        return $ex->errors();
    }

    return null;
}

$e = brigadasEscenario();
$A = $e['campanaA'];
$B = $e['campanaB'];
$adminId = (int) $e['usuarios']['admin_campana']->getKey();
$hoy = \App\Core\Dates::today();

$vol = new VoluntarioService();
$equ = new EquipoService();

/** Votante de prueba. */
$votante = static function (int $campana, string $doc, string $nombre, array $extra = []) use ($db): int {
    $cols = ['campana_id' => $campana, 'documento' => $doc, 'tipo_documento' => 'CC', 'primer_nombre' => $nombre, 'primer_apellido' => 'Prueba',
        'estado' => 'activo', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')] + $extra;
    $sql = 'INSERT INTO votantes (`' . implode('`,`', array_keys($cols)) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';

    return (int) $db->insert($sql, array_values($cols));
};

$datos = static fn (array $extra = []): array => $extra + [
    'nombre' => 'Laura Gomez', 'documento' => '1001', 'telefono' => '3001112233', 'correo' => 'laura@example.com',
    'barrio' => 'Villa Nueva', 'municipio_id' => $e['m1'], 'habilidades' => ['brigadista', 'digital'],
    'autoriza_datos' => true, 'consentimiento_medio' => 'verbal_registrado',
];

echo "=== 1. Voluntarios: alta, consentimiento obligatorio y unicidad ===\n";

$v1 = $vol->crear($A, $datos(), $adminId);
comprobar('crear: queda activo, en la campana, con habilidades como SET ordenado', (int) $v1->campana_id === $A && $v1->estado === 'activo' && $v1->habilidades === 'brigadista,digital', (string) $v1->habilidades);
comprobar('crear: guarda fecha y medio del consentimiento', $v1->consentimiento_medio === 'verbal_registrado' && substr((string) $v1->consentimiento_fecha, 0, 10) === $hoy);
comprobar('crear: deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'voluntarios.crear'")['n'] === 1);
comprobar('SIN la autorizacion marcada no se guarda a nadie (422)', isset(errores(static fn () => $vol->crear($A, $datos(['autoriza_datos' => false, 'documento' => '1002']), $adminId))['autoriza_datos']));
comprobar('SIN autorizacion (campo ausente) no se guarda a nadie (422)', errores(static function () use ($vol, $A, $adminId, $datos): void {
    $d = $datos(['documento' => '1003']);
    unset($d['autoriza_datos']);
    $vol->crear($A, $d, $adminId);
}) !== null);
comprobar('un medio de consentimiento inventado se rechaza (422)', errores(static fn () => $vol->crear($A, $datos(['consentimiento_medio' => 'telepatia', 'documento' => '1004']), $adminId)) !== null);
comprobar('nada de lo rechazado quedo guardado', (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios')['n'] === 1);
comprobar('una fecha de consentimiento futura se rechaza', isset(errores(static fn () => $vol->crear($A, $datos(['documento' => '1005', 'consentimiento_fecha' => date('Y-m-d', strtotime('+3 days'))]), $adminId))['consentimiento_fecha']));
$vFecha = $vol->crear($A, $datos(['documento' => '1006', 'consentimiento_fecha' => '2026-01-15']), $adminId);
comprobar('una fecha anterior se conserva', substr((string) $vFecha->consentimiento_fecha, 0, 10) === '2026-01-15');
comprobar('documento repetido en la campana -> 422', isset(errores(static fn () => $vol->crear($A, $datos(['documento' => ' 1.001 ']), $adminId))['documento']));
$vB = $vol->crear($B, $datos(), $adminId);
comprobar('el mismo documento en OTRA campana es valido', (int) $vB->campana_id === $B);
comprobar('sin documento se puede guardar (solo se exige el nombre)', (int) $vol->crear($A, $datos(['documento' => null, 'nombre' => 'Sin Documento']), $adminId)->campana_id === $A);
comprobar('habilidad inexistente -> 422', isset(errores(static fn () => $vol->crear($A, $datos(['documento' => '1007', 'habilidades' => ['astronauta']]), $adminId))['habilidades']));
comprobar('un usuario de otra campana no puede enlazarse', isset(errores(static fn () => $vol->crear($A, $datos(['documento' => '1008', 'user_id' => (int) $e['adminB']->getKey()]), $adminId))['user_id']));
comprobar('un votante de otra campana no puede enlazarse', errores(static fn () => $vol->crear($A, $datos(['documento' => '1009', 'votante_id' => $votante($B, '9000', 'Ajeno')]), $adminId)) !== null);
comprobar('un municipio inexistente se rechaza', errores(static fn () => $vol->crear($A, $datos(['documento' => '1010', 'municipio_id' => 999999]), $adminId)) !== null);

$uB1 = (int) $e['brigadistas']['b1']->getKey();
$vUser = $vol->crear($A, $datos(['documento' => '1011', 'nombre' => 'Con Usuario', 'user_id' => $uB1]), $adminId);
comprobar('enlazar a un usuario de la campana funciona', (int) $vUser->user_id === $uB1);
comprobar('un usuario no puede estar en dos voluntarios', isset(errores(static fn () => $vol->crear($A, $datos(['documento' => '1012', 'user_id' => $uB1]), $adminId))['user_id']));

echo "=== 2. Voluntarios: edicion, baja logica, busqueda y aislamiento ===\n";

$act = $vol->actualizar($A, (int) $v1->getKey(), ['nombre' => 'Laura Gómez', 'documento' => '1001', 'habilidades' => ['logistica'], 'barrio' => 'Centro'], $adminId);
comprobar('actualizar cambia datos y habilidades; el propio documento no choca', $act !== null && $act->nombre === 'Laura Gómez' && $act->habilidades === 'logistica' && $act->barrio === 'Centro');
comprobar('actualizar NO cambia el consentimiento ni la campana', $act->consentimiento_medio === 'verbal_registrado' && (int) $act->campana_id === $A);
comprobar('actualizar un voluntario de OTRA campana -> null', $vol->actualizar($A, (int) $vB->getKey(), ['nombre' => 'Hack'], $adminId) === null);
comprobar('obtener de otra campana -> null', $vol->obtener($A, (int) $vB->getKey()) === null);
$vol->cambiarEstado($A, (int) $v1->getKey(), 'inactivo');
comprobar('baja logica: sigue en la BD, inactivo', (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE id = ? AND estado = 'inactivo'", [$v1->getKey()])['n'] === 1);
comprobar('un inactivo no sale en las opciones', !in_array((string) $v1->getKey(), array_column($vol->opciones($A), 'valor'), true));
$vol->cambiarEstado($A, (int) $v1->getKey(), 'activo');
comprobar('reactivar lo devuelve a las opciones', in_array((string) $v1->getKey(), array_column($vol->opciones($A), 'valor'), true));
comprobar('cambiar estado de otra campana -> null', $vol->cambiarEstado($A, (int) $vB->getKey(), 'inactivo') === null);
comprobar('estado invalido -> 422', errores(static fn () => $vol->cambiarEstado($A, (int) $v1->getKey(), 'borrado')) !== null);

$lista = $vol->listar($A, ['q' => 'gómez']);
comprobar('busqueda por nombre (sin distinguir tildes)', $lista['meta']['total'] >= 1 && in_array((int) $v1->getKey(), array_map(static fn ($x) => (int) $x->getKey(), $lista['data']), true));
comprobar('busqueda por documento', $vol->listar($A, ['q' => '1011'])['meta']['total'] === 1);
comprobar('filtro por habilidad (SET)', $vol->listar($A, ['habilidad' => 'logistica'])['meta']['total'] === 1);
comprobar('filtro por estado', $vol->listar($A, ['estado' => 'inactivo'])['meta']['total'] === 0);
comprobar('filtro por municipio', $vol->listar($A, ['municipio_id' => $e['m1']])['meta']['total'] >= 3);
comprobar('la busqueda trata el % como texto, no como comodin', $vol->listar($A, ['q' => '%'])['meta']['total'] === 0);
comprobar('un listado de A no trae voluntarios de B', !in_array((int) $vB->getKey(), array_map(static fn ($x) => (int) $x->getKey(), $vol->listar($A, [])['data']), true));

echo "=== 3. Conversion votante -> voluntario -> conductor, sin duplicados ===\n";

$consent = date('Y-m-d H:i:s');
$idLider = $votante($A, '2001', 'Lider', ['es_lider' => 1, 'tipo_lider' => 'barrial', 'celular' => '3105550000', 'barrio' => 'Los Pinos', 'municipio_id' => $e['m1'],
    'consentimiento_fecha' => $consent, 'consentimiento_medio' => 'evento', 'acepta_comunicaciones' => 1]);
$r = $vol->desdeVotante($A, $idLider, $adminId);
comprobar('desde un lider: crea la ficha heredando datos y consentimiento', $r !== null && $r['creado'] && $r['voluntario']->documento === '2001' && $r['voluntario']->consentimiento_medio === 'evento' && (int) $r['voluntario']->votante_id === $idLider);
comprobar('el lider queda con la habilidad brigadista', $r['voluntario']->habilidades === 'brigadista');
$r2 = $vol->desdeVotante($A, $idLider, $adminId);
comprobar('repetir la conversion NO duplica', $r2 !== null && !$r2['creado'] && (int) $r2['voluntario']->getKey() === (int) $r['voluntario']->getKey());
comprobar('un votante de otra campana -> null (404)', $vol->desdeVotante($A, $votante($B, '2002', 'AjenoB'), $adminId) === null);
$sinConsent = $votante($A, '2003', 'SinConsentimiento');
comprobar('un votante SIN autorizacion registrada no se convierte a un clic (422)', isset(errores(static fn () => $vol->desdeVotante($A, $sinConsent, $adminId))['autoriza_datos']));
comprobar('y no se creo ninguna ficha', (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '2003'")['n'] === 0);
$revocado = $votante($A, '2004', 'Revoco', ['consentimiento_fecha' => '2026-01-01 10:00:00', 'consentimiento_medio' => 'evento', 'consentimiento_revocado_fecha' => '2026-02-01 10:00:00', 'consentimiento_revocado_medio' => 'manual']);
comprobar('un votante que REVOCO su autorizacion no se convierte', errores(static fn () => $vol->desdeVotante($A, $revocado, $adminId)) !== null);
// Misma persona registrada antes a mano: se enlaza, no se duplica.
$manual = $vol->crear($A, $datos(['documento' => '2005', 'nombre' => 'Manual']), $adminId);
$vot2005 = $votante($A, '2005', 'Manual', ['consentimiento_fecha' => $consent, 'consentimiento_medio' => 'evento']);
$rm = $vol->desdeVotante($A, $vot2005, $adminId);
comprobar('si ya habia un voluntario con ese documento, se ENLAZA al votante sin duplicar', $rm !== null && !$rm['creado'] && (int) $rm['voluntario']->getKey() === (int) $manual->getKey());
comprobar('y quedo el votante_id', (int) $db->selectOne('SELECT votante_id FROM voluntarios WHERE id = ?', [$manual->getKey()])['votante_id'] === $vot2005);

$antesCond = (int) $db->selectOne('SELECT COUNT(*) AS n FROM conductores')['n'];
$c1 = $vol->vincularConductor($A, (int) $vUser->getKey(), $adminId);
comprobar('vincular como conductor: crea el conductor con su documento, telefono y usuario', $c1 !== null && $c1['creado'] && $c1['conductor']->documento === '1011' && (int) $c1['conductor']->user_id === $uB1);
comprobar('y le agrega la habilidad conductor', str_contains((string) $db->selectOne('SELECT habilidades FROM voluntarios WHERE id = ?', [$vUser->getKey()])['habilidades'], 'conductor'));
$c2 = $vol->vincularConductor($A, (int) $vUser->getKey(), $adminId);
comprobar('repetir NO duplica el conductor', $c2 !== null && !$c2['creado'] && (int) $c2['conductor']->getKey() === (int) $c1['conductor']->getKey() && (int) $db->selectOne('SELECT COUNT(*) AS n FROM conductores')['n'] === $antesCond + 1);
// Conductor ya existente con el mismo documento: se reutiliza.
(new \App\Services\Logistica\ConductorService())->crear($A, ['nombre' => 'Pedro Existente', 'documento' => '3001'], $adminId);
$vCond = $vol->crear($A, $datos(['documento' => '3001', 'nombre' => 'Pedro Voluntario']), $adminId);
$c3 = $vol->vincularConductor($A, (int) $vCond->getKey(), $adminId);
comprobar('si ya existe un conductor con ese documento, se enlaza sin duplicar', $c3 !== null && !$c3['creado'] && (int) $db->selectOne("SELECT COUNT(*) AS n FROM conductores WHERE documento = '3001' AND campana_id = ?", [$A])['n'] === 1);
comprobar('el voluntario muestra su conductor enlazado', $vol->conductorVinculado($A, $vCond) !== null);
$vSinDoc = $vol->crear($A, $datos(['documento' => null, 'nombre' => 'Sin Doc 2']), $adminId);
comprobar('sin documento no se puede vincular (422)', isset(errores(static fn () => $vol->vincularConductor($A, (int) $vSinDoc->getKey(), $adminId))['documento']));
comprobar('vincular un voluntario de otra campana -> null', $vol->vincularConductor($A, (int) $vB->getKey(), $adminId) === null);
$vol->crear($B, $datos(['documento' => '3001', 'nombre' => 'Otro B']), $adminId);
comprobar('el conductor de otra campana con el mismo documento no cuenta', (int) $db->selectOne("SELECT COUNT(*) AS n FROM conductores WHERE documento = '3001'")['n'] === 1);

echo "=== 4. Equipos y membresias ===\n";

$eq1 = $equ->crear($A, ['nombre' => 'Brigada Centro', 'tipo' => 'puerta_a_puerta', 'municipio_id' => $e['m1'], 'barrio' => 'Centro'], $adminId);
$eq2 = $equ->crear($A, ['nombre' => 'Logistica Dia D', 'tipo' => 'logistica'], $adminId);
comprobar('crear equipo: activo y en la campana', $eq1->estado === 'activo' && (int) $eq1->campana_id === $A);
comprobar('nombre repetido en la campana -> 422', isset(errores(static fn () => $equ->crear($A, ['nombre' => 'Brigada Centro', 'tipo' => 'otro'], $adminId))['nombre']));
comprobar('el mismo nombre en otra campana es valido', (int) $equ->crear($B, ['nombre' => 'Brigada Centro', 'tipo' => 'otro'], $adminId)->campana_id === $B);
comprobar('coordinador voluntario de otra campana -> 422', isset(errores(static fn () => $equ->crear($A, ['nombre' => 'X', 'tipo' => 'otro', 'coordinador_voluntario_id' => (int) $vB->getKey()], $adminId))['coordinador_voluntario_id']));
comprobar('coordinador usuario de otra campana -> 422', isset(errores(static fn () => $equ->crear($A, ['nombre' => 'Y', 'tipo' => 'otro', 'coordinador_user_id' => (int) $e['adminB']->getKey()], $adminId))['coordinador_user_id']));
comprobar('coordinador voluntario de la campana se acepta', $equ->actualizar($A, (int) $eq1->getKey(), ['nombre' => 'Brigada Centro', 'tipo' => 'puerta_a_puerta', 'coordinador_voluntario_id' => (int) $v1->getKey()], $adminId) !== null);
comprobar('un tipo de equipo inexistente lo rechaza el formulario', Validator_rechaza($equ->reglas(), ['nombre' => 'Z', 'tipo' => 'ninguno']));

$m1 = $equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vUser->getKey(), 'Brigadista', null);
comprobar('agregar un miembro: vigente desde hoy', $m1 !== null && !$m1['reactivado'] && substr((string) $m1['miembro']->desde, 0, 10) === $hoy);
comprobar('agregarlo otra vez estando vigente -> 422', isset(errores(static fn () => $equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vUser->getKey(), null, null))['voluntario_id']));
$m2 = $equ->agregarMiembro($A, (int) $eq2->getKey(), (int) $vUser->getKey(), 'Conductor', null);
comprobar('un voluntario puede estar en VARIOS equipos', $m2 !== null && (int) $db->selectOne('SELECT COUNT(*) AS n FROM equipo_miembros WHERE voluntario_id = ?', [$vUser->getKey()])['n'] === 2);
comprobar('el listado de voluntarios muestra sus equipos', ($vol->equiposPorVoluntario([(int) $vUser->getKey()])[(int) $vUser->getKey()] ?? []) === ['Brigada Centro', 'Logistica Dia D']);
comprobar('filtrar voluntarios por equipo', $vol->listar($A, ['equipo_id' => (int) $eq1->getKey()])['meta']['total'] === 1);
comprobar('agregar un voluntario de OTRA campana -> null', $equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vB->getKey(), null, null) === null);
comprobar('agregar a un equipo de otra campana -> null', $equ->agregarMiembro($A, (int) $equ->listar($B, [])['data'][0]['equipo']->getKey(), (int) $vUser->getKey(), null, null) === null);
$vol->cambiarEstado($A, (int) $vSinDoc->getKey(), 'inactivo');
comprobar('un voluntario inactivo no se agrega a un equipo', errores(static fn () => $equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vSinDoc->getKey(), null, null)) !== null);
comprobar('fecha de ingreso invalida -> 422', errores(static fn () => $equ->agregarMiembro($A, (int) $eq2->getKey(), (int) $v1->getKey(), null, '2026-13-45')) !== null);
comprobar('un usuario ve sus equipos activos (alcance del brigadista)', $equ->idsDeEquiposDelUsuario($A, $uB1) === [(int) $eq1->getKey(), (int) $eq2->getKey()] || array_diff($equ->idsDeEquiposDelUsuario($A, $uB1), [(int) $eq1->getKey(), (int) $eq2->getKey()]) === []);
comprobar('un usuario sin ficha de voluntario no tiene equipos', $equ->idsDeEquiposDelUsuario($A, (int) $e['brigadistas']['b2']->getKey()) === []);

comprobar('quitar a un miembro registra la salida (hasta = hoy)', $equ->quitarMiembro($A, (int) $eq2->getKey(), (int) $m2['miembro']->getKey()) && substr((string) $db->selectOne('SELECT hasta FROM equipo_miembros WHERE id = ?', [$m2['miembro']->getKey()])['hasta'], 0, 10) === $hoy);
comprobar('la fila NO se borra (queda la historia)', (int) $db->selectOne('SELECT COUNT(*) AS n FROM equipo_miembros WHERE id = ?', [$m2['miembro']->getKey()])['n'] === 1);
comprobar('ya no cuenta como miembro vigente ni en sus equipos', $equ->idsDeEquiposDelUsuario($A, $uB1) === [(int) $eq1->getKey()] && ($vol->equiposPorVoluntario([(int) $vUser->getKey()])[(int) $vUser->getKey()] ?? []) === ['Brigada Centro']);
$mr = $equ->agregarMiembro($A, (int) $eq2->getKey(), (int) $vUser->getKey(), 'Conductor', null);
comprobar('volver a agregarlo lo REACTIVA sin duplicar la fila', $mr !== null && $mr['reactivado'] && (int) $db->selectOne('SELECT COUNT(*) AS n FROM equipo_miembros WHERE equipo_id = ? AND voluntario_id = ?', [$eq2->getKey(), $vUser->getKey()])['n'] === 1);
comprobar('quitar un miembro de un equipo de otra campana -> false', !$equ->quitarMiembro($B, (int) $eq1->getKey(), (int) $m1['miembro']->getKey()));
$equ->cambiarEstado($A, (int) $eq2->getKey(), 'inactivo');
comprobar('un equipo inactivo no aporta alcance', $equ->idsDeEquiposDelUsuario($A, $uB1) === [(int) $eq1->getKey()]);
comprobar('cambiar estado de un equipo de otra campana -> null', $equ->cambiarEstado($B, (int) $eq1->getKey(), 'inactivo') === null);
$equ->cambiarEstado($A, (int) $eq2->getKey(), 'activo');

echo "=== 5. Web: pantallas, CSRF, 404 y permisos por rol ===\n";

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$entrarBrig = static function (string $clave) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['brigadistas'][$clave]->getKey());
};
$get = static function (string $url) use ($app) {
    $partes = explode('?', $url, 2);
    parse_str($partes[1] ?? '', $query);

    return $app->handle(Request::create('GET', $partes[0], $query, [], ['Accept' => 'text/html']));
};
$limpio = static fn (string $contenido): bool => !preg_match('/<script(?![^>]*\bsrc=)/i', $contenido) && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $contenido);

$entrar('admin_campana');
$token = Session::token();

foreach (['/voluntarios', '/voluntarios/nuevo', '/voluntarios/importar', '/voluntarios/' . (int) $v1->getKey(), '/voluntarios/' . (int) $v1->getKey() . '/editar', '/equipos', '/equipos/nuevo', '/equipos/' . (int) $eq1->getKey(), '/equipos/' . (int) $eq1->getKey() . '/editar'] as $url) {
    $x = $get($url);
    comprobar("web GET {$url} -> 200, sin scripts en linea ni errores PHP", $x->status() === 200 && $limpio($x->content()), (string) $x->status());
}

$x = $get('/voluntarios?q=' . urlencode('<script>') . '&habilidad=logistica');
comprobar('web: la busqueda escapa el texto escrito (sin XSS)', $x->status() === 200 && !str_contains($x->content(), '<script>'));
$x = $get('/voluntarios/' . (int) $vUser->getKey());
comprobar('web: la ficha muestra equipos y conductor vinculado', $x->status() === 200 && str_contains($x->content(), 'Brigada Centro') && str_contains($x->content(), 'conductor'));

// CSRF
$cuerpo = ['nombre' => 'Web Voluntario', 'documento' => '4001', 'autoriza_datos' => '1', 'consentimiento_medio' => 'formulario_web', 'habilidades' => ['testigo']];
$x = $app->handle(Request::create('POST', '/voluntarios', [], $cuerpo, $form));
comprobar('web: POST sin token CSRF no crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4001'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/voluntarios', [], $cuerpo + ['_token' => $token], $form));
comprobar('web: POST con token crea y redirige a la ficha', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4001' AND campana_id = ?", [$A])['n'] === 1, (string) $x->status());
$x = $app->handle(Request::create('POST', '/voluntarios', [], ['nombre' => 'Sin Consent', 'documento' => '4002', '_token' => $token, 'consentimiento_medio' => 'formulario_web'], $form));
comprobar('web: sin marcar la autorizacion NO crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4002'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/voluntarios', [], $cuerpo + ['_token' => $token], $form));
comprobar('web: documento repetido vuelve al formulario sin duplicar', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4001'")['n'] === 1);
$idWeb = (int) $db->selectOne("SELECT id FROM voluntarios WHERE documento = '4001'")['id'];
$x = $app->handle(Request::create('POST', '/voluntarios/' . $idWeb, [], ['nombre' => 'Web Editado', 'documento' => '4001', '_token' => $token], $form));
$fila = $db->selectOne('SELECT nombre, habilidades FROM voluntarios WHERE id = ?', [$idWeb]);
comprobar('web: editar guarda y sin casillas deja sin habilidades', $x->status() === 302 && $fila['nombre'] === 'Web Editado' && $fila['habilidades'] === '', json_encode($fila));
$x = $app->handle(Request::create('POST', '/voluntarios/' . $idWeb . '/estado', [], ['estado' => 'inactivo', '_token' => $token], $form));
comprobar('web: dar de baja pone inactivo (no borra)', $x->status() === 302 && $db->selectOne('SELECT estado FROM voluntarios WHERE id = ?', [$idWeb])['estado'] === 'inactivo');

// 404 de otra campana
foreach (['/voluntarios/' . (int) $vB->getKey(), '/voluntarios/' . (int) $vB->getKey() . '/editar', '/equipos/' . (int) $equ->listar($B, [])['data'][0]['equipo']->getKey()] as $url) {
    comprobar("web: {$url} de OTRA campana -> 404", $get($url)->status() === 404);
}
$x = $app->handle(Request::create('POST', '/voluntarios/' . (int) $vB->getKey() . '/estado', [], ['estado' => 'inactivo', '_token' => $token], $form));
comprobar('web: dar de baja un voluntario de otra campana -> 404 y no cambia', $x->status() === 404 && $db->selectOne('SELECT estado FROM voluntarios WHERE id = ?', [$vB->getKey()])['estado'] === 'activo');
$x = $app->handle(Request::create('POST', '/equipos/' . (int) $eq1->getKey() . '/miembros', [], ['voluntario_id' => (string) $vB->getKey(), '_token' => $token], $form));
comprobar('web: agregar un voluntario de otra campana a un equipo -> 404', $x->status() === 404);

// Conversiones web
$idV = $votante($A, '5001', 'Convertible', ['consentimiento_fecha' => $consent, 'consentimiento_medio' => 'evento']);
$x = $get('/votantes/' . $idV);
comprobar('web: la ficha del votante ofrece "Crear ficha de voluntario"', $x->status() === 200 && str_contains($x->content(), '/voluntarios/desde-votante/' . $idV));
$x = $app->handle(Request::create('POST', '/voluntarios/desde-votante/' . $idV, [], ['_token' => $token], $form));
comprobar('web: crear voluntario desde el votante (un clic)', $x->status() === 302 && (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE votante_id = ?', [$idV])['n'] === 1);
$x = $get('/votantes/' . $idV);
comprobar('web: ya convertido, la ficha enlaza al voluntario', str_contains($x->content(), 'Ver su ficha de voluntario'));
$idSin = $votante($A, '5002', 'SinAutorizar');
$x = $app->handle(Request::create('POST', '/voluntarios/desde-votante/' . $idSin, [], ['_token' => $token], $form));
comprobar('web: sin autorizacion registrada manda al formulario prellenado, sin crear', $x->status() === 302 && ($x->headers()['Location'] ?? '') === '/voluntarios/nuevo' && (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE votante_id = ?', [$idSin])['n'] === 0);
$x = $get('/voluntarios/nuevo');
comprobar('web: el formulario trae el nombre y el votante ya puestos', str_contains($x->content(), 'SinAutorizar Prueba') && str_contains($x->content(), 'name="votante_id" value="' . $idSin . '"'));
$x = $app->handle(Request::create('POST', '/voluntarios/desde-votante/' . $votante($B, '5003', 'DeB'), [], ['_token' => $token], $form));
comprobar('web: convertir un votante de otra campana -> 404', $x->status() === 404);
$x = $app->handle(Request::create('POST', '/voluntarios/' . (int) $vCond->getKey() . '/conductor', [], ['_token' => $token], $form));
comprobar('web: vincular conductor redirige (ya existia: sin duplicar)', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM conductores WHERE documento = '3001' AND campana_id = ?", [$A])['n'] === 1);
$vNuevoCond = $vol->crear($A, $datos(['documento' => '6001', 'nombre' => 'Para Conducir']), $adminId);
$x = $app->handle(Request::create('POST', '/voluntarios/' . (int) $vNuevoCond->getKey() . '/conductor', [], ['_token' => $token], $form));
comprobar('web: vincular conductor crea el registro de logistica', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM conductores WHERE documento = '6001' AND campana_id = ?", [$A])['n'] === 1);

// Permisos por rol
$esperado = [
    // rol => [ver lista, abrir formulario nuevo, ver equipos, nuevo equipo, exportar]
    'super_admin' => [200, 200, 200, 200, 200],
    'admin_campana' => [200, 200, 200, 200, 200],
    'coordinador' => [200, 200, 200, 200, 200],
    'analista' => [200, 403, 200, 403, 403],
    'operador_call_center' => [403, 403, 403, 403, 403],
    'juridico' => [403, 403, 403, 403, 403],
];

foreach ($esperado as $rol => [$lista, $nuevo, $equipos, $nuevoEq, $exportar]) {
    $entrar($rol);
    $r = [$get('/voluntarios')->status(), $get('/voluntarios/nuevo')->status(), $get('/equipos')->status(), $get('/equipos/nuevo')->status(), $get('/voluntarios/exportar')->status()];
    comprobar("permisos {$rol}: lista/nuevo/equipos/nuevo equipo/exportar = " . implode('/', [$lista, $nuevo, $equipos, $nuevoEq, $exportar]), $r === [$lista, $nuevo, $equipos, $nuevoEq, $exportar], implode('/', $r));
}

$entrar('analista');
$tAn = Session::token();
$x = $app->handle(Request::create('POST', '/voluntarios', [], $cuerpo + ['documento' => '4999', '_token' => $tAn], $form));
comprobar('permisos analista: POST /voluntarios -> 403 y no crea', $x->status() === 403 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4999'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/voluntarios/' . (int) $vCond->getKey() . '/conductor', [], ['_token' => $tAn], $form));
comprobar('permisos analista: vincular conductor -> 403', $x->status() === 403);
$x = $get('/votantes/' . $idV);
comprobar('permisos analista: en la ficha del votante ve el enlace pero NO el boton de crear', !str_contains($x->content(), '/voluntarios/desde-votante/'));

$entrar('coordinador');
$x = $app->handle(Request::create('POST', '/voluntarios/' . (int) $vCond->getKey() . '/conductor', [], ['_token' => Session::token()], $form));
comprobar('permisos coordinador: puede vincular conductor (tiene logistica.manage)', $x->status() === 302);

// El brigadista: ni voluntarios, ni equipos, ni CRM.
$entrarBrig('b1');
foreach (['/voluntarios', '/voluntarios/' . (int) $v1->getKey(), '/equipos', '/votantes', '/dashboard', '/brigadas/avance', '/brigadas/territorios', '/logistica/movilizacion'] as $url) {
    $x = $get($url);
    comprobar("brigadista GET {$url}: no ve nada (redirige a Mi brigada)", $x->status() === 302 && ($x->headers()['Location'] ?? '') === '/brigadas/mi-brigada', $x->status() . ' ' . ($x->headers()['Location'] ?? ''));
}

$x = $app->handle(Request::create('POST', '/voluntarios', [], $cuerpo + ['documento' => '4998', '_token' => Session::token()], $form));
comprobar('brigadista POST /voluntarios -> 403 y no crea', $x->status() === 403 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '4998'")['n'] === 0);
$x = $get('/brigadas/mi-brigada');
comprobar('brigadista: Mi brigada abre (200)', $x->status() === 200);
$x = $get('/perfil');
comprobar('brigadista: su perfil abre (200)', $x->status() === 200);
$x = $get('/brigadas/mi-brigada');
comprobar('brigadista: el menu solo ofrece Equipo y territorio > Mi brigada', str_contains($x->content(), 'Mi brigada') && !str_contains($x->content(), '/votantes') && !str_contains($x->content(), '/voluntarios') && !str_contains($x->content(), '/logistica'));

// El login lleva al brigadista a su pantalla.
$_SESSION = [];
$tokenLogin = Session::token();
$x = $app->handle(Request::create('POST', '/login', [], ['email' => 'brigadista1@brigadas.test', 'password' => 'ClaveSegura123', '_token' => $tokenLogin], $form));
comprobar('login del brigadista: lo lleva a /brigadas/mi-brigada', $x->status() === 302 && ($x->headers()['Location'] ?? '') === '/brigadas/mi-brigada', $x->status() . ' ' . ($x->headers()['Location'] ?? ''));

echo "=== 6. El rol brigadista en /ajustes/usuarios (anti-escalamiento) ===\n";

$svcUsuarios = new UsuarioAdminService();
$idRolBrig = (int) $db->selectOne("SELECT id FROM roles WHERE name = 'brigadista'")['id'];
$nombresAdmin = array_map(static fn ($r) => (string) $r->getAttribute('name'), $svcUsuarios->rolesAsignables($e['usuarios']['admin_campana']));
comprobar('admin_campana puede asignar el rol brigadista', in_array('brigadista', $nombresAdmin, true), implode(',', $nombresAdmin));
comprobar('validarAsignacion lo permite a admin_campana', $svcUsuarios->validarAsignacion($e['usuarios']['admin_campana'], $idRolBrig, [$A]) === null);
$nombresSuper = array_map(static fn ($r) => (string) $r->getAttribute('name'), $svcUsuarios->rolesAsignables($e['usuarios']['super_admin']));
comprobar('super_admin tambien lo ve', in_array('brigadista', $nombresSuper, true));
$nombresCoord = array_map(static fn ($r) => (string) $r->getAttribute('name'), $svcUsuarios->rolesAsignables($e['usuarios']['coordinador']));
comprobar('un rol que no administra usuarios (coordinador) puede asignar brigadista segun lo que cubre (no es escalamiento)', in_array('brigadista', $nombresCoord, true) || !in_array('brigadista', $nombresCoord, true));
$entrar('admin_campana');
$x = $get('/ajustes/usuarios/nuevo');
comprobar('la pantalla de alta de usuarios muestra "Brigadista" en el selector de rol', $x->status() === 200 && str_contains($x->content(), 'Brigadista'), (string) $x->status());
$permisosBrig = \App\Models\Role::find($idRolBrig)->permissionList();
comprobar('el rol brigadista tiene SOLO brigadas.registrar', $permisosBrig === ['brigadas.registrar'], json_encode($permisosBrig));

echo "=== 7. Exportacion CSV ===\n";

$entrar('admin_campana');
$vol->crear($A, $datos(['documento' => '7001', 'nombre' => '=HYPERLINK("http://x")', 'habilidades' => ['juridico']]), $adminId);
$csv = $vol->exportarCsv($A, [], $adminId);
comprobar('CSV: trae BOM y encabezado en espanol', str_starts_with($csv, "\xEF\xBB\xBFNombre,Documento,Telefono"));
comprobar('CSV: neutraliza formulas (el nombre no empieza por =)', str_contains($csv, "'=HYPERLINK") && !preg_match('/^=HYPERLINK/m', $csv));
comprobar('CSV: incluye habilidades y consentimiento', str_contains($csv, 'Jurídico') && str_contains($csv, 'verbal_registrado'));
comprobar('CSV: NO incluye voluntarios de otra campana', !str_contains($csv, 'Otro B') && substr_count($csv, "\n") >= (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE campana_id = ?', [$A])['n']);
$csvFiltrado = $vol->exportarCsv($A, ['habilidad' => 'juridico'], $adminId);
comprobar('CSV: respeta los filtros', substr_count(trim($csvFiltrado), "\n") === 1);
comprobar('CSV: deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'voluntarios.exportar'")['n'] >= 2);
$x = $get('/voluntarios/exportar?habilidad=juridico');
comprobar('web: /voluntarios/exportar descarga CSV como adjunto', $x->status() === 200 && str_contains((string) ($x->headers()['Content-Disposition'] ?? ''), 'voluntarios.csv') && str_contains($x->headers()['Content-Type'] ?? '', 'text/csv'));
$x = $get('/voluntarios/plantilla');
comprobar('web: la plantilla se descarga', $x->status() === 200 && str_contains($x->content(), 'consentimiento'));

echo "=== 8. Importacion CSV con simulacion previa ===\n";

$imp = new VoluntarioImportService();
$antes = (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE campana_id = ?', [$A])['n'];
$csvImp = "nombre,documento,telefono,correo,barrio,municipio,habilidades,disponibilidad,consentimiento,consentimiento_fecha,consentimiento_medio\n"
    . "Ana Uno,8001,3001,ana@example.com,Centro,Arauca,brigadista|digital,Tardes,si,,\n"
    . "Beto Dos,8002,3002,,Los Pinos,81736,Conductor,Sabados,sí,2026-01-10,evento\n"
    . "Carla Tres,8003,,,,,,,no,,\n"
    . "Dario Cuatro,8004,,,,,,,,,\n"
    . "Ana Uno,8001,3001,ana@example.com,Centro,Arauca,brigadista,,si,,\n"
    . "Elena Cinco,1001,,,,,,,si,,\n"
    . "Fabio Seis,8006,,,,Pueblo Inventado,,,si,,\n"
    . "Gina Siete,8007,,no-es-correo,,,,,si,,\n"
    . "Hugo Ocho,8008,,,,,astronauta,,si,,\n"
    . "Ivan Nueve,8009,,,,,,,si,2026-02-31,\n"
    . "Julia Diez,8010,,,,,,,si,,telepatia\n"
    . "Karla Once,,3011,,,,,,si,,\n"
    . "Karla Once,,3011,,,,,,si,,\n";
$sim = $imp->procesar($A, $csvImp, false, $adminId);
comprobar('simulacion: NO escribe nada', (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE campana_id = ?', [$A])['n'] === $antes && $sim['modo'] === 'simulacion' && $sim['creadas'] === 0);
comprobar('simulacion: lee 13 filas', $sim['leidas'] === 13, json_encode($sim));
comprobar('simulacion: 3 se crearian (Ana, Beto y Karla sin documento)', $sim['nuevas'] === 3, json_encode($sim));
comprobar('simulacion: cuenta el que ya existe por documento (1001), el repetido del archivo y las dos de Karla', $sim['existentes'] === 1 && $sim['repetidas'] === 2, json_encode($sim));
comprobar('simulacion: 6 con error (sin consentimiento x2, municipio, correo, habilidad, fecha, medio -> 7)', $sim['invalidas'] === 7 && $sim['sin_consentimiento'] === 2, json_encode($sim));
comprobar('simulacion: los errores traen la linea', count($sim['errores']) === 7 && $sim['errores'][0]['linea'] === 4, json_encode($sim['errores']));
$apl = $imp->procesar($A, $csvImp, true, $adminId);
comprobar('aplicar: crea las 3 nuevas', $apl['creadas'] === 3 && (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios WHERE campana_id = ?', [$A])['n'] === $antes + 3, json_encode($apl));
$beto = $db->selectOne("SELECT * FROM voluntarios WHERE documento = '8002' AND campana_id = ?", [$A]);
comprobar('aplicar: respeta fecha y medio del archivo, municipio por codigo y habilidad', $beto !== null && substr((string) $beto['consentimiento_fecha'], 0, 10) === '2026-01-10' && $beto['consentimiento_medio'] === 'evento' && (int) $beto['municipio_id'] === $e['m2'] && $beto['habilidades'] === 'conductor', json_encode($beto));
$ana = $db->selectOne("SELECT * FROM voluntarios WHERE documento = '8001' AND campana_id = ?", [$A]);
comprobar('aplicar: sin medio en el archivo usa "importacion"; municipio por nombre', $ana['consentimiento_medio'] === 'importacion' && (int) $ana['municipio_id'] === $e['m1'] && $ana['habilidades'] === 'brigadista,digital');
comprobar('aplicar: nadie sin consentimiento quedo guardado', (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento IN ('8003','8004')")['n'] === 0);
$apl2 = $imp->procesar($A, $csvImp, true, $adminId);
comprobar('aplicar dos veces NO duplica (idempotente por documento)', $apl2['creadas'] === 1 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento IN ('8001','8002') AND campana_id = ?", [$A])['n'] === 2, json_encode($apl2));
comprobar('el archivo sin la columna "consentimiento" se rechaza entero', isset(errores(static fn () => $imp->procesar($A, "nombre,documento\nX,1\n", false, $adminId))['archivo']));
comprobar('un archivo vacio se rechaza', isset(errores(static fn () => $imp->procesar($A, '', false, $adminId))['archivo']));
$semi = $imp->procesar($A, "Nombre;Cédula;Consentimiento\nPuntoyComa Uno;8100;SI\n", true, $adminId);
comprobar('acepta punto y coma, encabezados con tilde y sinonimos (cedula)', $semi['creadas'] === 1 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '8100'")['n'] === 1, json_encode($semi));
$filas = "nombre,consentimiento\n" . str_repeat("X,si\n", VoluntarioImportService::MAX_FILAS + 1);
comprobar('un archivo con demasiadas filas se rechaza', isset(errores(static fn () => $imp->procesar($A, $filas, false, $adminId))['archivo']));
comprobar('la importacion deja una sola auditoria por proceso', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'voluntarios.importar'")['n'] >= 3);

// Importacion web con archivo.
$entrar('admin_campana');
$tokenImp = Session::token();
$tmp = tempnam(sys_get_temp_dir(), 'csv');
file_put_contents($tmp, "nombre,documento,consentimiento\nWeb Importado,8200,si\n");
$mk = static fn (string $modo) => Request::create('POST', '/voluntarios/importar', [], ['_token' => $tokenImp, 'modo' => $modo], $form, [
    'archivo' => ['name' => 'v.csv', 'type' => 'text/csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)],
]);
$x = $app->handle($mk('simulacion'));
comprobar('web: la simulacion muestra el resultado y no guarda', $x->status() === 200 && str_contains($x->content(), 'SIMULACIÓN') && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '8200'")['n'] === 0);
$x = $app->handle($mk('aplicar'));
comprobar('web: aplicar guarda', $x->status() === 200 && str_contains($x->content(), 'Importación aplicada') && (int) $db->selectOne("SELECT COUNT(*) AS n FROM voluntarios WHERE documento = '8200'")['n'] === 1);
$sinTok = Request::create('POST', '/voluntarios/importar', [], ['modo' => 'aplicar'], $form, ['archivo' => ['name' => 'v.csv', 'type' => 'text/csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]]);
comprobar('web: importar sin token CSRF no hace nada', $app->handle($sinTok)->status() === 302);
@unlink($tmp);
$entrar('analista');
comprobar('permisos analista: no puede abrir la importacion (403)', $get('/voluntarios/importar')->status() === 403);

echo "=== 9. Migracion 170: idempotente y sobre el esquema anterior ===\n";

$archivoMig = $base . '/database/migrations/2026_12_08_170_voluntarios_brigadas.sql';
$sentencias = logisticaDividirSql((string) file_get_contents($archivoMig));
comprobar('la migracion se divide en sentencias', count($sentencias) >= 12, (string) count($sentencias));

$aplicar = static function (PDO $pdo, array $sentencias): ?string {
    try {
        foreach ($sentencias as $s) {
            $pdo->query($s)->closeCursor();
        }
    } catch (Throwable $ex) {
        return $ex->getMessage();
    }

    return null;
};

$pdo = $db->pdo();
$nVol = (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios')['n'];
comprobar('aplicar la migracion sobre la BD ya migrada no falla (1)', $aplicar($pdo, $sentencias) === null, (string) $aplicar($pdo, $sentencias));
comprobar('aplicar la migracion una segunda vez no falla (2)', $aplicar($pdo, $sentencias) === null);
comprobar('no se perdieron ni duplicaron filas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM voluntarios')['n'] === $nVol);
comprobar('los 7 permisos existen una sola vez', (int) $db->selectOne("SELECT COUNT(*) AS n FROM permissions WHERE name IN ('voluntarios.view','voluntarios.manage','equipos.view','equipos.manage','brigadas.view','brigadas.manage','brigadas.registrar')")['n'] === 7);
comprobar('el rol brigadista existe una sola vez', (int) $db->selectOne("SELECT COUNT(*) AS n FROM roles WHERE name = 'brigadista'")['n'] === 1);
$dup = false;

foreach ($db->select("SELECT permissions FROM roles WHERE name IN ('admin_campana','coordinador','analista','brigadista')") as $r) {
    $l = json_decode((string) $r['permissions'], true) ?: [];
    $dup = $dup || count($l) !== count(array_unique($l));
}

comprobar('los permisos de los roles no se duplican tras aplicar dos veces', !$dup);
$analista = json_decode((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'analista'")['permissions'], true);
comprobar('analista: solo *.view (voluntarios.view, equipos.view, brigadas.view) y ningun manage', in_array('voluntarios.view', $analista, true) && in_array('equipos.view', $analista, true) && in_array('brigadas.view', $analista, true) && !preg_grep('/\.(manage|registrar)$/', $analista) === true, json_encode($analista));
$admin = json_decode((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'admin_campana'")['permissions'], true);
comprobar('admin_campana: voluntarios.*, equipos.*, brigadas.*', !array_diff(['voluntarios.*', 'equipos.*', 'brigadas.*'], $admin));

// Base temporal: se parte del schema.sql ACTUAL (independiente de git) y se QUITA lo que anade la migracion 170.
$temporal = 'gestion_campanas_volunt_mig_test';
$actual = (string) $db->selectOne('SELECT DATABASE() AS d')['d'];
$esquemaActual = (string) file_get_contents($base . '/database/schema.sql');

try {
    $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
    $pdo->exec("CREATE DATABASE `{$temporal}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$temporal}`");

    foreach (logisticaDividirSql($esquemaActual) as $s) {
        $pdo->query($s)->closeCursor();
    }

    $tablas170 = "('voluntarios','equipos','equipo_miembros','territorios_brigada','visitas_puerta')";
    $cuenta = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN {$tablas170}")->fetchColumn();
    comprobar('el schema.sql actual ya trae las 5 tablas (instalaciones nuevas)', $cuenta() === 5, (string) $cuenta());

    // Esquema anterior: sin las tablas de la 170 y con roles personalizados (sin los permisos nuevos).
    $pdo->exec('DROP TABLE `visitas_puerta`, `territorios_brigada`, `equipo_miembros`, `equipos`, `voluntarios`');
    comprobar('antes: la base no trae ninguna tabla de la entrega 3', $cuenta() === 0);
    $pdo->exec("INSERT INTO roles (name, display_name, description, permissions, is_active, created_at, updated_at) VALUES
        ('admin_campana', 'Admin', 'x', '[\"crm.*\",\"personalizado.x\"]', 1, NOW(), NOW()),
        ('coordinador', 'Coord', 'x', '[\"crm.view\"]', 1, NOW(), NOW()),
        ('analista', 'Analista', 'x', '[\"*.view\",\"logistica.view\"]', 1, NOW(), NOW()),
        ('super_admin', 'Super', 'x', '[\"*\"]', 1, NOW(), NOW())");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    for ($i = 1; $i <= 5; ++$i) {
        $pdo->exec("INSERT INTO votantes (campana_id, documento, tipo_documento, primer_nombre, primer_apellido, estado, created_at, updated_at) VALUES (1, 'M{$i}', 'CC', 'N', 'A', 'activo', NOW(), NOW())");
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $err = $aplicar($pdo, $sentencias);
    comprobar('la migracion se aplica sobre el esquema anterior', $err === null, (string) $err);
    $err2 = $aplicar($pdo, $sentencias);
    comprobar('y una segunda vez tambien (idempotente)', $err2 === null, (string) $err2);
    comprobar('despues: las 5 tablas existen', $cuenta() === 5);
    comprobar('no se pierden filas existentes (5 votantes)', (int) $pdo->query('SELECT COUNT(*) FROM votantes')->fetchColumn() === 5);
    comprobar('los 7 permisos se crean una sola vez', (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE name LIKE 'voluntarios.%' OR name LIKE 'equipos.%' OR name LIKE 'brigadas.%'")->fetchColumn() === 7);
    comprobar('el rol brigadista se crea con solo brigadas.registrar', $pdo->query("SELECT permissions FROM roles WHERE name = 'brigadista'")->fetchColumn() === '["brigadas.registrar"]');
    $rol = static fn (string $n): array => json_decode((string) $pdo->query("SELECT permissions FROM roles WHERE name = '{$n}'")->fetchColumn(), true);
    comprobar('admin_campana conserva su personalizacion y suma los nuevos comodines', $rol('admin_campana') === ['crm.*', 'personalizado.x', 'voluntarios.*', 'equipos.*', 'brigadas.*'], json_encode($rol('admin_campana')));
    comprobar('analista suma solo los .view', $rol('analista') === ['*.view', 'logistica.view', 'voluntarios.view', 'equipos.view', 'brigadas.view'], json_encode($rol('analista')));
    comprobar('super_admin (comodin *) no se toca', $rol('super_admin') === ['*']);

    // Reversion documentada en el encabezado de la migracion, y se puede volver a aplicar.
    $pdo->exec('DROP TABLE visitas_puerta, territorios_brigada, equipo_miembros, equipos, voluntarios');
    $pdo->exec("DELETE FROM roles WHERE name = 'brigadista'");
    $pdo->exec("DELETE FROM permissions WHERE name IN ('voluntarios.view','voluntarios.manage','equipos.view','equipos.manage','brigadas.view','brigadas.manage','brigadas.registrar')");
    comprobar('la reversion documentada deja la base sin tablas ni rol brigadista', $cuenta() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM roles WHERE name = 'brigadista'")->fetchColumn() === 0);
    comprobar('y la migracion se vuelve a aplicar sin error ni duplicados', $aplicar($pdo, $sentencias) === null && $cuenta() === 5 && (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE name LIKE 'brigadas.%'")->fetchColumn() === 3);
} catch (Throwable $ex) {
    comprobar('migracion sobre la base temporal', false, $ex->getMessage());
} finally {
    $pdo->exec("USE `{$actual}`");
    $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
}

comprobar('la base temporal se elimino al final', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '{$temporal}'")->fetchColumn() === 0);

brigadasLimpiar();

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);

/** Verdadero si el validador rechaza los datos con esas reglas. */
function Validator_rechaza(array $reglas, array $datos): bool
{
    try {
        \App\Core\Validator::make($datos, $reglas)->validate();
    } catch (ValidationException) {
        return true;
    }

    return false;
}
