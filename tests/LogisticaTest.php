<?php

declare(strict_types=1);

/**
 * Prueba de la logistica del dia D: catalogos (vehiculos, conductores, puntos de encuentro), rutas con
 * paradas, viajes y solapamientos, aislamiento entre campanas (404), permisos por rol, auditoria, y la
 * migracion (idempotente y sobre una base creada con el esquema anterior, sin perder filas).
 *
 * Usa la BD de pruebas privada:  export DB_TEST_DATABASE=gestion_campanas_logistica_test
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

require __DIR__ . '/LogisticaEscenario.php';

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\PuntoEncuentroService;
use App\Services\Logistica\RutaTransporteService;
use App\Services\Logistica\VehiculoService;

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

$e = logisticaEscenario();
$A = $e['campanaA'];
$B = $e['campanaB'];
$adminId = (int) $e['usuarios']['admin_campana']->getKey();
$hoy = \App\Core\Dates::today();
$H = $e['cabeceras'];

$api = static fn (string $rol, string $metodo, string $ruta, array $cuerpo = []) => $app->handle(
    Request::create($metodo, $ruta, $metodo === 'GET' ? $cuerpo : [], $metodo === 'GET' ? [] : $cuerpo, $H[$rol])
);

echo "=== 1. Vehiculos ===\n";

$veh = new VehiculoService();
$v = $veh->crear($A, ['placa' => 'abc 123', 'tipo' => 'buseta', 'capacidad_pasajeros' => 20, 'tenencia' => 'propio', 'soat_vence' => '2026-12-20'], $adminId);
comprobar('crear normaliza la placa (mayusculas, sin espacios)', $v->placa === 'ABC123', (string) $v->placa);
comprobar('queda activo y en la campana', $v->estado === 'activo' && (int) $v->campana_id === $A);
comprobar('la creacion deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'logistica.vehiculo.crear'")['n'] === 1);
comprobar('placa duplicada en la campana -> 422', isset(errores(static fn () => $veh->crear($A, ['placa' => 'ABC-123', 'tipo' => 'buseta', 'capacidad_pasajeros' => 5, 'tenencia' => 'propio'], $adminId)) ['placa']) || errores(static fn () => $veh->crear($A, ['placa' => 'ABC123', 'tipo' => 'buseta', 'capacidad_pasajeros' => 5, 'tenencia' => 'propio'], $adminId)) !== null);
$vB = $veh->crear($B, ['placa' => 'ABC123', 'tipo' => 'bus', 'capacidad_pasajeros' => 8, 'tenencia' => 'alquilado'], $adminId);
comprobar('la misma placa en OTRA campana es valida', (int) $vB->campana_id === $B);
comprobar('obtener de otra campana -> null', $veh->obtener($A, (int) $vB->getKey()) === null);
comprobar('actualizar de otra campana -> null', $veh->actualizar($A, (int) $vB->getKey(), ['capacidad_pasajeros' => 9], $adminId) === null);
$act = $veh->actualizar($A, (int) $v->getKey(), ['placa' => 'ABC123', 'tipo' => 'buseta', 'capacidad_pasajeros' => 25, 'tenencia' => 'propio'], $adminId);
comprobar('actualizar cambia la capacidad (misma placa no choca consigo)', $act !== null && (int) $act->capacidad_pasajeros === 25);
$veh->cambiarEstado($A, (int) $v->getKey(), 'inactivo');
comprobar('baja logica: sigue en la BD, inactivo', (int) $db->selectOne('SELECT COUNT(*) AS n FROM vehiculos WHERE id = ? AND estado = ?', [$v->getKey(), 'inactivo'])['n'] === 1);
comprobar('un inactivo no sale en las opciones', !in_array((int) $v->getKey(), array_column($veh->opciones($A), 'id'), true));
$veh->cambiarEstado($A, (int) $v->getKey(), 'activo');
comprobar('reactivar lo devuelve a las opciones', in_array((int) $v->getKey(), array_column($veh->opciones($A), 'id'), true));
$lista = $veh->listar($A, ['q' => 'abc'], 1, 20);
comprobar('busqueda por placa', $lista['meta']['total'] === 1 || count($lista['data'] ?? []) === 1, json_encode($lista['meta'] ?? null));

echo "=== 2. Avisos de vencimiento a 30 dias ===\n";

$sup = \App\Services\Logistica\LogisticaSupport::class;
$ref = '2026-12-08';
comprobar('vence en 12 dias -> por_vencer', $sup::estadoVencimiento('2026-12-20', $ref) === 'por_vencer', (string) $sup::estadoVencimiento('2026-12-20', $ref));
comprobar('vencido ayer -> vencido', $sup::estadoVencimiento('2026-12-07', $ref) === 'vencido');
comprobar('vence en 60 dias -> sin aviso', $sup::estadoVencimiento('2027-02-06', $ref) === null);
comprobar('sin fecha -> sin aviso', $sup::estadoVencimiento(null, $ref) === null);
comprobar('exactamente a 30 dias -> por_vencer', $sup::estadoVencimiento('2027-01-07', $ref) === 'por_vencer');

echo "=== 3. Conductores y puntos de encuentro ===\n";

$con = new ConductorService();
$c = $con->crear($A, ['nombre' => 'Pedro Perez', 'documento' => '7001', 'licencia_vence' => '2027-05-01'], $adminId);
comprobar('crear conductor', (int) $c->campana_id === $A && $c->estado === 'activo');
comprobar('documento duplicado en la campana -> 422', errores(static fn () => $con->crear($A, ['nombre' => 'Otro', 'documento' => '7001'], $adminId)) !== null);
comprobar('el mismo documento en otra campana es valido', (int) $con->crear($B, ['nombre' => 'Otro', 'documento' => '7001'], $adminId)->campana_id === $B);
comprobar('un usuario de otra campana no puede vincularse como conductor', errores(static fn () => $con->crear($A, ['nombre' => 'X', 'documento' => '7002', 'user_id' => (int) $e['adminB']->getKey()], $adminId)) !== null);
comprobar('conductor de otra campana -> null', $con->obtener($B, (int) $c->getKey()) === null);

$pun = new PuntoEncuentroService();
$p = $pun->crear($A, ['nombre' => 'Parque', 'puesto_votacion_id' => $e['p1'], 'municipio_id' => $e['m1']], $adminId);
comprobar('crear punto de encuentro', (int) $p->campana_id === $A);
comprobar('punto de otra campana -> null', $pun->obtener($B, (int) $p->getKey()) === null);

echo "=== 4. Rutas: validaciones, solapamientos y estados ===\n";

$rut = new RutaTransporteService();
$v2 = $veh->crear($A, ['placa' => 'RUT111', 'tipo' => 'buseta', 'capacidad_pasajeros' => 10, 'tenencia' => 'propio'], $adminId);
$v3 = $veh->crear($A, ['placa' => 'RUT222', 'tipo' => 'buseta', 'capacidad_pasajeros' => 10, 'tenencia' => 'propio'], $adminId);
$c2 = $con->crear($A, ['nombre' => 'Ana', 'documento' => '7101'], $adminId);
$c3 = $con->crear($A, ['nombre' => 'Luis', 'documento' => '7102'], $adminId);

$datosRuta = static fn (array $extra = []): array => $extra + [
    'nombre' => 'Ruta 1', 'fecha' => $hoy, 'vehiculo_id' => (int) $v2->getKey(), 'conductor_id' => (int) $c2->getKey(),
    'puesto_votacion_id' => $e['p1'], 'hora_inicio' => '07:00', 'hora_fin' => '10:00',
];

$r1 = $rut->crear($A, $datosRuta(), $adminId)['ruta'];
comprobar('crear ruta: queda planeada', $r1->estado === 'planeada');
comprobar('hora fin anterior a inicio -> 422', errores(static fn () => $rut->crear($A, $datosRuta(['nombre' => 'X', 'vehiculo_id' => (int) $v3->getKey(), 'conductor_id' => (int) $c3->getKey(), 'hora_inicio' => '10:00', 'hora_fin' => '09:00']), $adminId)) !== null);
comprobar('vehiculo de otra campana -> 422', errores(static fn () => $rut->crear($A, $datosRuta(['nombre' => 'X', 'vehiculo_id' => (int) $vB->getKey(), 'conductor_id' => (int) $c3->getKey()]), $adminId)) !== null);
comprobar('mismo vehiculo solapado -> 422 (campo vehiculo_id)', isset((errores(static fn () => $rut->crear($A, $datosRuta(['nombre' => 'Dup', 'conductor_id' => (int) $c3->getKey(), 'hora_inicio' => '09:00', 'hora_fin' => '11:00']), $adminId)) ?? [])['vehiculo_id']));
comprobar('mismo conductor solapado -> 422 (campo conductor_id)', isset((errores(static fn () => $rut->crear($A, $datosRuta(['nombre' => 'Dup', 'vehiculo_id' => (int) $v3->getKey(), 'hora_inicio' => '09:00', 'hora_fin' => '11:00']), $adminId)) ?? [])['conductor_id']));
$contigua = $rut->crear($A, $datosRuta(['nombre' => 'Contigua', 'hora_inicio' => '10:00', 'hora_fin' => '12:00']), $adminId)['ruta'];
comprobar('horarios contiguos (fin == inicio) NO se solapan', $contigua->estado === 'planeada');
$otroDia = $rut->crear($A, $datosRuta(['nombre' => 'Otro dia', 'fecha' => (new DateTimeImmutable($hoy))->modify('+1 day')->format('Y-m-d')]), $adminId)['ruta'];
comprobar('mismo horario otro dia es valido', $otroDia->estado === 'planeada');
$rut->cambiarEstado($A, (int) $contigua->getKey(), 'cancelada', $adminId);
$reusa = $rut->crear($A, $datosRuta(['nombre' => 'Reusa', 'hora_inicio' => '10:30', 'hora_fin' => '11:30']), $adminId)['ruta'];
comprobar('una ruta cancelada libera vehiculo y conductor', $reusa->estado === 'planeada');

comprobar('transicion invalida planeada -> finalizada -> 422', errores(static fn () => $rut->cambiarEstado($A, (int) $reusa->getKey(), 'finalizada', $adminId)) !== null);
$rut->cambiarEstado($A, (int) $r1->getKey(), 'en_curso', $adminId);
comprobar('planeada -> en_curso', $rut->obtener($A, (int) $r1->getKey())['estado'] === 'en_curso');
comprobar('ruta de otra campana -> null', $rut->obtener($B, (int) $r1->getKey()) === null);

echo "=== 5. Paradas y viajes ===\n";

$p2 = $pun->crear($A, ['nombre' => 'Plaza', 'puesto_votacion_id' => $e['p2']], $adminId);
$rut->agregarParada($A, (int) $r1->getKey(), (int) $p->getKey(), '07:15');
$rut->agregarParada($A, (int) $r1->getKey(), (int) $p2->getKey(), '07:30');
comprobar('dos paradas ordenadas 1 y 2', array_column($rut->obtener($A, (int) $r1->getKey())['paradas'], 'orden') === [1, 2]);
comprobar('la misma parada dos veces -> 422', errores(static fn () => $rut->agregarParada($A, (int) $r1->getKey(), (int) $p->getKey(), null)) !== null);
$paradas = $rut->obtener($A, (int) $r1->getKey())['paradas'];
$rut->moverParada($A, (int) $r1->getKey(), (int) $paradas[1]['id'], 'subir');
$nuevo = $rut->obtener($A, (int) $r1->getKey())['paradas'];
comprobar('mover hacia arriba intercambia el orden', (int) $nuevo[0]['punto_encuentro_id'] === (int) $p2->getKey() && array_column($nuevo, 'orden') === [1, 2]);
$rut->quitarParada($A, (int) $r1->getKey(), (int) $nuevo[0]['id']);
comprobar('quitar una parada renumera', array_column($rut->obtener($A, (int) $r1->getKey())['paradas'], 'orden') === [1]);
$pB = (int) $db->insert("INSERT INTO puntos_encuentro (campana_id, nombre, estado, created_at, updated_at) VALUES (?, 'PB', 'activo', NOW(), NOW())", [$B]);
comprobar('parada con punto de otra campana -> 404 o 422', (static function () use ($rut, $A, $r1, $pB): bool {
    try {
        return $rut->agregarParada($A, (int) $r1->getKey(), $pB, null) === null;
    } catch (ValidationException) {
        return true;
    }
})());

comprobar('viaje con mas pasajeros que la capacidad (10) -> 422', errores(static fn () => $rut->registrarViaje($A, (int) $r1->getKey(), ['pasajeros' => 11, 'salida_at' => $hoy . ' 08:00'], $adminId)) !== null);
$viaje = $rut->registrarViaje($A, (int) $r1->getKey(), ['pasajeros' => 8, 'salida_at' => $hoy . ' 08:00'], $adminId);
comprobar('registrar viaje', $viaje !== null && (int) $viaje->pasajeros === 8);
$llegada = $rut->registrarLlegada($A, (int) $viaje->getKey(), ['llegada_at' => $hoy . ' 08:40'], $adminId);
comprobar('registrar llegada', $llegada !== null && $llegada->llegada_at !== null);
comprobar('viaje de otra campana -> null', $rut->registrarLlegada($B, (int) $viaje->getKey(), ['llegada_at' => $hoy . ' 09:00'], $adminId) === null);

echo "=== 6. API: CRUD, aislamiento 404 y permisos por rol ===\n";

$x = $api('admin_campana', 'POST', '/api/logistica/vehiculos', ['placa' => 'API111', 'tipo' => 'camioneta', 'capacidad_pasajeros' => 6, 'tenencia' => 'prestado']);
comprobar('API: admin crea vehiculo (201)', $x->status() === 201, $x->status() . ' ' . substr($x->content(), 0, 150));
$idApi = (int) ($x->decoded()['data']['id'] ?? 0);
$x = $api('admin_campana', 'POST', '/api/logistica/vehiculos', ['placa' => 'api-111', 'tipo' => 'camioneta', 'capacidad_pasajeros' => 6, 'tenencia' => 'prestado']);
$x422 = $api('admin_campana', 'POST', '/api/logistica/vehiculos', ['placa' => 'ZZZ999', 'tipo' => 'buseta', 'capacidad_pasajeros' => 0, 'tenencia' => 'propio']);
comprobar('API: capacidad 0 -> 422', $x422->status() === 422);
$x422 = $api('admin_campana', 'POST', '/api/logistica/vehiculos', ['placa' => 'ZZZ998', 'tipo' => 'cohete', 'capacidad_pasajeros' => 4, 'tenencia' => 'propio']);
comprobar('API: tipo invalido -> 422', $x422->status() === 422);
$x422 = $api('admin_campana', 'POST', '/api/logistica/vehiculos', ['tipo' => 'buseta', 'capacidad_pasajeros' => 4, 'tenencia' => 'propio']);
comprobar('API: sin placa -> 422', $x422->status() === 422);
comprobar('API: placa repetida -> 422', $x->status() === 422, (string) $x->status());
$x = $api('admin_campana', 'GET', '/api/logistica/vehiculos/' . (int) $vB->getKey());
comprobar('API: vehiculo de otra campana -> 404', $x->status() === 404, (string) $x->status());
$x = $api('admin_campana', 'PUT', '/api/logistica/vehiculos/' . (int) $vB->getKey(), ['placa' => 'ABC123', 'tipo' => 'bus', 'capacidad_pasajeros' => 9, 'tenencia' => 'alquilado']);
comprobar('API: editar vehiculo de otra campana -> 404', $x->status() === 404);
$x = $api('admin_campana', 'DELETE', '/api/logistica/vehiculos/' . $idApi);
comprobar('API: DELETE es baja logica (200)', $x->status() === 200 && (int) $db->selectOne('SELECT COUNT(*) AS n FROM vehiculos WHERE id = ? AND estado = ?', [$idApi, 'inactivo'])['n'] === 1, (string) $x->status());
$x = $api('admin_campana', 'POST', '/api/logistica/vehiculos/' . $idApi . '/activar');
comprobar('API: activar (200)', $x->status() === 200);
$x = $api('admin_campana', 'GET', '/api/logistica/rutas/' . (int) $r1->getKey());
comprobar('API: detalle de ruta con paradas y viajes', $x->status() === 200 && isset($x->decoded()['data']['paradas']));
$x = $app->handle(Request::create('GET', '/api/logistica/rutas/' . (int) $r1->getKey(), [], [], $e['cabeceraB']));
comprobar('API: ruta de la campana A vista desde B -> 404', $x->status() === 404);

$matriz = [
    //        rol                    GET catalogo, POST catalogo, GET rutas, POST ruta
    'admin_campana' => [200, 201, 200],
    'coordinador' => [200, 201, 200],
    'operador_call_center' => [403, 403, 403],
    'analista' => [200, 403, 200],
    'testigo' => [403, 403, 403],
    'juridico' => [403, 403, 403],
];
$n = 0;

foreach ($matriz as $rol => [$verLista, $crear, $verRutas]) {
    ++$n;
    $g = $api($rol, 'GET', '/api/logistica/vehiculos');
    $p1x = $api($rol, 'POST', '/api/logistica/puntos-encuentro', ['nombre' => 'Punto ' . $rol]);
    $gr = $api($rol, 'GET', '/api/logistica/rutas');
    comprobar("permisos {$rol}: ver catalogo {$verLista}, crear {$crear}, ver rutas {$verRutas}", $g->status() === $verLista && $p1x->status() === $crear && $gr->status() === $verRutas, $g->status() . '/' . $p1x->status() . '/' . $gr->status());
}

$x = $app->handle(Request::create('GET', '/api/logistica/vehiculos', [], [], ['Accept' => 'application/json']));
comprobar('API sin autenticar -> 401', $x->status() === 401);

echo "=== 7. Web: pantallas, CSRF y 404 ===\n";

$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$entrar('admin_campana');
$token = Session::token();

foreach (['/logistica/vehiculos', '/logistica/vehiculos/nuevo', '/logistica/conductores', '/logistica/conductores/nuevo', '/logistica/puntos-encuentro', '/logistica/puntos-encuentro/nuevo', '/logistica/rutas', '/logistica/rutas/nueva', '/logistica/rutas/' . (int) $r1->getKey(), '/logistica/rutas/' . (int) $r1->getKey() . '/hoja', '/logistica/vehiculos/' . (int) $v->getKey() . '/editar', '/logistica/movilizacion', '/logistica/movilizacion/marcar'] as $url) {
    $x = $app->handle(Request::create('GET', $url, [], [], ['Accept' => 'text/html']));
    comprobar("web GET {$url} -> 200", $x->status() === 200, (string) $x->status());
    comprobar("web GET {$url} sin scripts en linea ni errores PHP", !preg_match('/<script(?![^>]*\bsrc=)/i', $x->content()) && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $x->content()));
}

$x = $app->handle(Request::create('POST', '/logistica/vehiculos', [], ['placa' => 'WEB111', 'tipo' => 'buseta', 'capacidad_pasajeros' => '12', 'tenencia' => 'propio'], $form));
comprobar('web: POST sin token CSRF no crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM vehiculos WHERE placa = 'WEB111'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/logistica/vehiculos', [], ['placa' => 'WEB111', 'tipo' => 'buseta', 'capacidad_pasajeros' => '12', 'tenencia' => 'propio', '_token' => $token], $form));
comprobar('web: POST con token crea y redirige', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM vehiculos WHERE placa = 'WEB111' AND campana_id = ?", [$A])['n'] === 1, (string) $x->status());
$x = $app->handle(Request::create('POST', '/logistica/vehiculos', [], ['placa' => 'WEB111', 'tipo' => 'buseta', 'capacidad_pasajeros' => '12', 'tenencia' => 'propio', '_token' => $token], $form));
comprobar('web: placa repetida vuelve al formulario (302) sin duplicar', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM vehiculos WHERE placa = 'WEB111'")['n'] === 1);
$x = $app->handle(Request::create('GET', '/logistica/vehiculos/' . (int) $vB->getKey() . '/editar', [], [], ['Accept' => 'text/html']));
comprobar('web: editar un vehiculo de otra campana -> 404', $x->status() === 404, (string) $x->status());
$x = $app->handle(Request::create('GET', '/logistica/rutas/' . (int) $r1->getKey(), [], [], ['Accept' => 'text/html']));
comprobar('web: el detalle de la ruta incluye el boton de hoja imprimible', str_contains($x->content(), '/hoja'));
$hoja = $app->handle(Request::create('GET', '/logistica/rutas/' . (int) $r1->getKey() . '/hoja', [], [], ['Accept' => 'text/html']));
comprobar('web: la hoja imprimible es HTML completo con datos de la ruta', str_contains($hoja->content(), '</html>') && str_contains($hoja->content(), 'RUT111') && str_contains($hoja->content(), 'data-imprimir'));

$entrar('analista');
$x = $app->handle(Request::create('GET', '/logistica/vehiculos', [], [], ['Accept' => 'text/html']));
comprobar('web: el analista ve el listado', $x->status() === 200);
$x = $app->handle(Request::create('GET', '/logistica/vehiculos/nuevo', [], [], ['Accept' => 'text/html']));
comprobar('web: el analista NO puede abrir el formulario (403)', $x->status() === 403);
$entrar('operador_call_center');
$x = $app->handle(Request::create('GET', '/logistica/vehiculos', [], [], ['Accept' => 'text/html']));
comprobar('web: el operador NO ve vehiculos (403)', $x->status() === 403);

echo "=== 8. Votante: transporte en la ficha y en la edicion ===\n";

$entrar('admin_campana');
$token = Session::token();
$votId = (int) $db->insert(
    "INSERT INTO votantes (campana_id, documento, tipo_documento, primer_nombre, primer_apellido, puesto_votacion_id, intencion_voto, ya_voto, estado, created_at, updated_at)
     VALUES (?, '6000000001', 'CC', 'Vera', 'Prueba', ?, 'a_favor', 1, 'activo', NOW(), NOW())",
    [$A, $e['p1']]
);
$x = $app->handle(Request::create('GET', '/votantes/' . $votId, [], [], ['Accept' => 'text/html']));
comprobar('ficha: muestra la participacion del dia D en solo lectura', $x->status() === 200 && str_contains($x->content(), 'Participacion'), (string) $x->status());
$x = $app->handle(Request::create('GET', '/votantes/' . $votId . '/editar', [], [], ['Accept' => 'text/html']));
comprobar('edicion: trae la seccion de transporte pero NO un campo ya_voto editable', $x->status() === 200 && str_contains($x->content(), '_transporte_form') && !str_contains($x->content(), 'name="ya_voto"'));
$x = $app->handle(Request::create('POST', '/votantes/' . $votId, [], ['_token' => $token, 'ya_voto' => '0', 'primer_nombre' => 'Vera', 'primer_apellido' => 'Prueba', 'tipo_documento' => 'CC', 'documento' => '6000000001', '_transporte_form' => '1', 'necesita_transporte' => '1', 'punto_encuentro_id' => (string) $p->getKey()], $form));
$fila = $db->selectOne('SELECT ya_voto, necesita_transporte, punto_encuentro_id FROM votantes WHERE id = ?', [$votId]);
comprobar('guardar la edicion NO cambia ya_voto aunque se envie', (int) $fila['ya_voto'] === 1, json_encode($fila) . ' status ' . $x->status());
comprobar('guardar la edicion si guarda necesita_transporte y el punto', (int) $fila['necesita_transporte'] === 1 && (int) $fila['punto_encuentro_id'] === (int) $p->getKey(), json_encode($fila));

echo "=== 9. Migracion: idempotente y sobre el esquema anterior ===\n";

$archivoMig = $base . '/database/migrations/2026_12_08_140_logistica_movilizacion.sql';
$sentencias = logisticaDividirSql((string) file_get_contents($archivoMig));
comprobar('la migracion se divide en sentencias', count($sentencias) > 20, (string) count($sentencias));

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
$antes = (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes')['n'];
comprobar('aplicar la migracion sobre la BD ya migrada no falla (1)', $aplicar($pdo, $sentencias) === null, (string) $aplicar($pdo, $sentencias));
comprobar('aplicar la migracion una segunda vez no falla (2)', $aplicar($pdo, $sentencias) === null);
comprobar('no se perdieron ni duplicaron filas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes')['n'] === $antes);
$perm = (int) $db->selectOne("SELECT COUNT(*) AS n FROM permissions WHERE name IN ('logistica.view','logistica.manage','movilizacion.view','movilizacion.marcar')")['n'];
comprobar('los 4 permisos existen una sola vez', $perm === 4, (string) $perm);
$rolesJson = $db->select("SELECT name, permissions FROM roles WHERE name IN ('admin_campana','coordinador','operador_call_center')");
$dup = false;

foreach ($rolesJson as $r) {
    $lista = json_decode((string) $r['permissions'], true) ?: [];
    $dup = $dup || count($lista) !== count(array_unique($lista));
}

comprobar('los permisos de los roles no se duplican tras aplicar dos veces', !$dup);

// Base temporal: se parte del schema.sql ACTUAL (independiente de git) y se QUITA explicitamente lo que anaden
// las migraciones 145 y 140 (y las tablas de la 150, que dependen de la 140 por clave foranea), para simular
// una instalacion anterior a la logistica.
$temporal = 'gestion_campanas_logistica_mig_test';
$actual = (string) $db->selectOne('SELECT DATABASE() AS d')['d'];
$esquemaActual = (string) file_get_contents($base . '/database/schema.sql');

if ($esquemaActual === '') {
    comprobar('se leyo el schema.sql actual', false, 'archivo vacio');
} else {
    try {
        $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
        $pdo->exec("CREATE DATABASE `{$temporal}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$temporal}`");

        foreach (logisticaDividirSql($esquemaActual) as $s) {
            $pdo->query($s)->closeCursor();
        }

        // 1) Tablas de la migracion 150 (referencian vehiculos, conductores, rutas y puntos).
        $pdo->exec('DROP TABLE IF EXISTS `recurso_movimientos`, `recursos`, `entregas_refrigerio`, `reembolsos_movilizacion`, `cargas_combustible`');
        // 2) Indices de la 145, y FK, indices y columnas de la 140 en votantes.
        $pdo->exec('ALTER TABLE `votantes` DROP FOREIGN KEY `votantes_punto_encuentro_foreign`, DROP FOREIGN KEY `votantes_ya_voto_por_foreign`');
        $pdo->exec('ALTER TABLE `votantes` DROP INDEX `votantes_movil_puesto_cover_index`, DROP INDEX `votantes_movil_lider_cover_index`, '
            . 'DROP INDEX `votantes_campana_puesto_yavoto_index`, DROP INDEX `votantes_campana_lider_yavoto_index`, DROP INDEX `votantes_punto_encuentro_id_foreign`');
        $pdo->exec('ALTER TABLE `votantes` DROP COLUMN `ya_voto`, DROP COLUMN `ya_voto_at`, DROP COLUMN `ya_voto_por`, '
            . 'DROP COLUMN `necesita_transporte`, DROP COLUMN `punto_encuentro_id`');
        // 3) Triggers y tablas de la 140.
        $pdo->exec('DROP TRIGGER IF EXISTS `voto_marcas_no_update`');
        $pdo->exec('DROP TRIGGER IF EXISTS `voto_marcas_no_delete`');
        $pdo->exec('DROP TABLE `votante_voto_marcas`, `viajes_transporte`, `ruta_paradas`, `rutas_transporte`, `puntos_encuentro`, `conductores`, `vehiculos`');

        comprobar('el esquema de partida no trae las tablas de logistica', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('vehiculos','conductores','puntos_encuentro','rutas_transporte','ruta_paradas','viajes_transporte','votante_voto_marcas')")->fetchColumn() === 0);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        for ($i = 1; $i <= 5; ++$i) {
            $pdo->exec("INSERT INTO votantes (campana_id, documento, tipo_documento, primer_nombre, primer_apellido, estado, created_at, updated_at) VALUES (1, 'M{$i}', 'CC', 'N', 'A', 'activo', NOW(), NOW())");
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $cols = static fn (): array => $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'votantes'")->fetchAll(PDO::FETCH_COLUMN);
        comprobar('antes: votantes no tiene ya_voto', !in_array('ya_voto', $cols(), true));

        $err = $aplicar($pdo, $sentencias);
        comprobar('la migracion se aplica sobre el esquema anterior', $err === null, (string) $err);
        $err2 = $aplicar($pdo, $sentencias);
        comprobar('y una segunda vez tambien (idempotente)', $err2 === null, (string) $err2);

        $despues = $cols();
        comprobar('despues: votantes tiene las 5 columnas nuevas', count(array_intersect(['ya_voto', 'ya_voto_at', 'ya_voto_por', 'necesita_transporte', 'punto_encuentro_id'], $despues)) === 5);
        comprobar('no se pierden filas (5 votantes siguen ahi)', (int) $pdo->query('SELECT COUNT(*) FROM votantes')->fetchColumn() === 5);
        comprobar('las filas existentes quedan con ya_voto = 0', (int) $pdo->query('SELECT COUNT(*) FROM votantes WHERE ya_voto = 0')->fetchColumn() === 5);
        $tablas = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('vehiculos','conductores','puntos_encuentro','rutas_transporte','ruta_paradas','viajes_transporte','votante_voto_marcas')")->fetchAll(PDO::FETCH_COLUMN);
        comprobar('se crean las 7 tablas nuevas', count($tablas) === 7, (string) count($tablas));
        $idx = $pdo->query("SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'votantes' AND index_name IN ('votantes_campana_puesto_yavoto_index','votantes_campana_lider_yavoto_index')")->fetchAll(PDO::FETCH_COLUMN);
        comprobar('se crean los dos indices de rendimiento', count(array_unique($idx)) === 2);
        $trg = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND trigger_name IN ('voto_marcas_no_update','voto_marcas_no_delete')")->fetchColumn();
        comprobar('se crean los triggers de solo insercion de la bitacora', $trg === 2, (string) $trg);

        // Migracion 145 (indices cubrientes del resumen): idempotente.
        $sent145 = logisticaDividirSql((string) file_get_contents($base . '/database/migrations/2026_12_08_145_indices_movilizacion.sql'));
        $e1 = $aplicar($pdo, $sent145);
        $e2 = $aplicar($pdo, $sent145);
        comprobar('la migracion 145 se aplica dos veces sin error', $e1 === null && $e2 === null, (string) ($e1 ?? $e2));
        $cov = $pdo->query("SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'votantes' AND index_name IN ('votantes_movil_puesto_cover_index','votantes_movil_lider_cover_index')")->fetchColumn();
        comprobar('la 145 crea los dos indices cubrientes', (int) $cov === 2, (string) $cov);
        comprobar('y no se perdieron filas', (int) $pdo->query('SELECT COUNT(*) FROM votantes')->fetchColumn() === 5);
    } catch (Throwable $ex) {
        comprobar('migracion sobre la base temporal', false, $ex->getMessage());
    } finally {
        $pdo->exec("USE `{$actual}`");
        $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
    }

    comprobar('la base temporal se elimino al final', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '{$temporal}'")->fetchColumn() === 0);
}

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
