<?php

declare(strict_types=1);

/**
 * Prueba de la movilizacion del dia D: universo, resumen con cifras exactas (por puesto y por lider, cupos y
 * deficit), marcar/desmarcar idempotente con bitacora inmutable, privacidad del telefono (Ley 1581), busqueda,
 * CSV de pendientes, importacion de cedulas, aislamiento entre campanas, permisos, CSRF y rendimiento con
 * 50.000 votantes.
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
use App\Core\Dates;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\VotanteVotoMarca;
use App\Core\Request;
use App\Core\Session;
use App\Models\Votante;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\MovilizacionService;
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

$e = logisticaEscenario();
$A = $e['campanaA'];
$B = $e['campanaB'];
$admin = $e['usuarios']['admin_campana'];
$adminId = (int) $admin->getKey();
$hoy = Dates::today();

// ---------------------------------------------------------------------
// Escenario con cifras conocidas (el oraculo es esta lista, no el servicio)
// ---------------------------------------------------------------------

$votantes = []; // clave => id

/** @param array<string, mixed> $extra */
$crear = static function (int $campana, string $clave, string $doc, int $puesto, array $extra = []) use (&$votantes): int {
    $datos = $extra + [
        'campana_id' => $campana, 'documento' => $doc, 'tipo_documento' => 'CC',
        'primer_nombre' => ucfirst($clave), 'primer_apellido' => 'Prueba',
        'puesto_votacion_id' => $puesto === 0 ? null : $puesto,
        'intencion_voto' => 'a_favor', 'probabilidad_voto' => 80, 'estado' => 'activo',
    ];
    $v = Votante::forceCreate($datos);
    $votantes[$clave] = (int) $v->getKey();

    return $votantes[$clave];
};

$p1 = $e['p1'];
$p2 = $e['p2'];
$p3 = $e['p3'];

$l1 = $crear($A, 'lider1', '5000000001', $p1, ['es_lider' => 1, 'intencion_voto' => 'sin_definir', 'primer_nombre' => 'Lucia', 'primer_apellido' => 'Lider Uno']);
$l2 = $crear($A, 'lider2', '5000000002', $p1, ['es_lider' => 1, 'intencion_voto' => 'sin_definir', 'primer_nombre' => 'Mario', 'primer_apellido' => 'Lider Dos']);

$voto = ['ya_voto' => 1, 'ya_voto_at' => $hoy . ' 09:00:00'];
$tr = ['necesita_transporte' => 1];

// P1: L1 -> a1..a4
$crear($A, 'a1', '1000000001', $p1, ['lider_asignado_id' => $l1] + $voto + $tr + ['acepta_comunicaciones' => 1, 'celular' => '3001110001', 'consentimiento_medio' => 'formulario_web']);
$crear($A, 'a2', '1000000002', $p1, ['lider_asignado_id' => $l1] + $voto + ['acepta_comunicaciones' => 0, 'celular' => '3001110002']);
$crear($A, 'a3', '1000000003', $p1, ['lider_asignado_id' => $l1] + $voto + ['acepta_comunicaciones' => 1, 'celular' => '3001110003', 'consentimiento_revocado_fecha' => $hoy . ' 08:00:00']);
$crear($A, 'a4', '1000000004', $p1, ['lider_asignado_id' => $l1] + $tr + ['acepta_comunicaciones' => 1, 'telefono' => '6071110004']);
// P1: L2 -> b1..b4
$crear($A, 'b1', '1000000011', $p1, ['lider_asignado_id' => $l2] + $voto);
$crear($A, 'b2', '1000000012', $p1, ['lider_asignado_id' => $l2] + $voto);
$crear($A, 'b3', '1000000013', $p1, ['lider_asignado_id' => $l2] + $tr);
$crear($A, 'b4', '1000000014', $p1, ['lider_asignado_id' => $l2] + $tr);
// P1: sin lider -> c1, c2
$crear($A, 'c1', '1000000021', $p1, $voto);
$crear($A, 'c2', '1000000022', $p1, $tr);
// P2: L1 -> d1..d5, cuatro piden transporte
foreach (['d1' => 31, 'd2' => 32, 'd3' => 33, 'd4' => 34, 'd5' => 35] as $clave => $n) {
    $crear($A, $clave, '10000000' . $n, $p2, ['lider_asignado_id' => $l1] + ($clave === 'd5' ? [] : $tr));
}
// P3: L2 -> e1..e3 (todos votaron) + un indeciso probable sin lider
foreach (['e1' => 41, 'e2' => 42, 'e3' => 43] as $clave => $n) {
    $crear($A, $clave, '10000000' . $n, $p3, ['lider_asignado_id' => $l2] + $voto);
}
$crear($A, 'f1', '1000000051', $p3, ['intencion_voto' => 'indeciso', 'probabilidad_voto' => 70]);

// Fuera del universo (algunos con ya_voto = 1 a proposito: no deben contar)
$crear($A, 'g1', '2000000001', $p1, ['intencion_voto' => 'en_contra'] + $voto);
$crear($A, 'g2', '2000000002', $p1, ['intencion_voto' => 'sin_definir']);
$crear($A, 'g3', '2000000003', $p1, ['intencion_voto' => 'indeciso', 'probabilidad_voto' => 40]);
$crear($A, 'g4', '2000000004', 0, $voto);
$crear($A, 'g5', '2000000005', $p1, ['estado' => 'inactivo'] + $voto);
$g6 = $crear($A, 'g6', '2000000006', $p1, $voto);
$db->affectingStatement('UPDATE votantes SET deleted_at = NOW() WHERE id = ?', [$g6]);
$crear($B, 'g7', '2000000007', $p1, $voto + $tr); // otra campana

// Vehiculos, conductores, puntos y rutas del dia
$veh = new VehiculoService();
$con = new ConductorService();
$pun = new PuntoEncuentroService();
$rut = new RutaTransporteService();

$mkVeh = static fn (string $placa, int $cap) => $veh->crear($A, ['placa' => $placa, 'tipo' => 'buseta', 'capacidad_pasajeros' => $cap, 'tenencia' => 'propio'], $adminId);
$mkCon = static fn (string $nombre, string $doc) => $con->crear($A, ['nombre' => $nombre, 'documento' => $doc], $adminId);
$v1 = $mkVeh('AAA111', 10);
$v2 = $mkVeh('BBB222', 3);
$v3 = $mkVeh('CCC333', 50);
$v4 = $mkVeh('DDD444', 4);
$c1 = $mkCon('Conductor 1', '7000001');
$c2 = $mkCon('Conductor 2', '7000002');
$c3 = $mkCon('Conductor 3', '7000003');
$c4 = $mkCon('Conductor 4', '7000004');
$punto = $pun->crear($A, ['nombre' => 'Parque Principal', 'puesto_votacion_id' => $p1, 'municipio_id' => $e['m1']], $adminId);
$puntoId = (int) $punto->getKey();

$ruta = static fn (string $nombre, $v, $c, int $puesto, string $ini, string $fin) => $rut->crear($A, [
    'nombre' => $nombre, 'fecha' => $hoy, 'vehiculo_id' => (int) $v->getKey(), 'conductor_id' => (int) $c->getKey(),
    'puesto_votacion_id' => $puesto, 'hora_inicio' => $ini, 'hora_fin' => $fin,
], $adminId)['ruta'];

$rP1 = $ruta('Ruta P1', $v1, $c1, $p1, '07:00', '11:00');
$rP2 = $ruta('Ruta P2', $v2, $c2, $p2, '07:00', '11:00');
$rP2c = $ruta('Ruta P2 cancelada', $v3, $c3, $p2, '07:00', '11:00');
$rP3 = $ruta('Ruta P3', $v4, $c4, $p3, '07:00', '11:00');
$rut->cambiarEstado($A, (int) $rP1->getKey(), 'en_curso', $adminId);
$rut->cambiarEstado($A, (int) $rP2c->getKey(), 'cancelada', $adminId);
$rut->registrarViaje($A, (int) $rP1->getKey(), ['pasajeros' => 5, 'salida_at' => $hoy . ' 08:00'], $adminId);
$rut->registrarViaje($A, (int) $rP3->getKey(), ['pasajeros' => 3, 'salida_at' => $hoy . ' 08:30', 'llegada_at' => $hoy . ' 09:00'], $adminId);
$rut->cambiarEstado($A, (int) $rP3->getKey(), 'finalizada', $adminId);

$mov = new MovilizacionService();

echo "=== 1. Resumen con cifras exactas ===\n";

$r = $mov->resumen($A, ['fecha' => $hoy]);
$t = $r['totales'];

comprobar('universo = 19 (favorables + indeciso probable; fuera sin puesto, inactivos, borrados, otra campana)', $t['universo'] === 19, (string) $t['universo']);
comprobar('ya votaron = 9', $t['votaron'] === 9, (string) $t['votaron']);
comprobar('faltan = 10', $t['faltan'] === 10, (string) $t['faltan']);
comprobar('avance = 47,4 %', abs($t['avance_pct'] - 47.4) < 0.001, (string) $t['avance_pct']);
comprobar('necesitan transporte pendientes = 8 (necesita y no ha votado)', $t['transporte_pendiente'] === 8, (string) $t['transporte_pendiente']);
comprobar('necesitan transporte en total = 9', $t['transporte_total'] === 9, (string) $t['transporte_total']);

$porPuesto = array_column($r['por_puesto'], null, 'puesto_id');
comprobar('P1: 10 universo, 6 votaron, 4 faltan, 4 piden transporte', ($porPuesto[$p1]['universo'] ?? 0) === 10 && $porPuesto[$p1]['votaron'] === 6 && $porPuesto[$p1]['faltan'] === 4 && $porPuesto[$p1]['transporte_pendiente'] === 4, json_encode($porPuesto[$p1] ?? null));
comprobar('P2: 5 universo, 0 votaron, 4 piden transporte', ($porPuesto[$p2]['universo'] ?? 0) === 5 && $porPuesto[$p2]['votaron'] === 0 && $porPuesto[$p2]['transporte_pendiente'] === 4, json_encode($porPuesto[$p2] ?? null));
comprobar('P3: 4 universo, 3 votaron, avance 75 %', ($porPuesto[$p3]['universo'] ?? 0) === 4 && $porPuesto[$p3]['votaron'] === 3 && $porPuesto[$p3]['avance_pct'] === 75.0, json_encode($porPuesto[$p3] ?? null));
comprobar('cupos: P1 10 (ruta en curso, no cuenta la finalizada), P2 3 (planeada; la cancelada de 50 no cuenta), P3 0',
    $porPuesto[$p1]['cupos'] === 10 && $porPuesto[$p2]['cupos'] === 3 && $porPuesto[$p3]['cupos'] === 0,
    $porPuesto[$p1]['cupos'] . '/' . $porPuesto[$p2]['cupos'] . '/' . $porPuesto[$p3]['cupos']);
comprobar('deficit: solo P2 (4 piden, 3 cupos = faltan 1)', $porPuesto[$p1]['deficit'] === 0 && $porPuesto[$p2]['deficit'] === 1 && $porPuesto[$p3]['deficit'] === 0);
comprobar('el puesto con mas pendientes va primero (P1: 4 faltan, P2: 5 faltan -> P2)', ($r['por_puesto'][0]['puesto_id'] ?? 0) === $p2, (string) ($r['por_puesto'][0]['puesto_id'] ?? ''));

$porLider = [];

foreach ($r['por_lider'] as $f) {
    $porLider[(int) ($f['lider_id'] ?? 0)] = $f;
}

comprobar('lider 1: 9 universo, 3 votaron, 6 faltan, 5 piden transporte', ($porLider[$l1]['universo'] ?? 0) === 9 && $porLider[$l1]['votaron'] === 3 && $porLider[$l1]['faltan'] === 6 && $porLider[$l1]['transporte_pendiente'] === 5, json_encode($porLider[$l1] ?? null));
comprobar('lider 2: 7 universo, 5 votaron, 2 faltan, 2 piden transporte', ($porLider[$l2]['universo'] ?? 0) === 7 && $porLider[$l2]['votaron'] === 5 && $porLider[$l2]['faltan'] === 2 && $porLider[$l2]['transporte_pendiente'] === 2, json_encode($porLider[$l2] ?? null));
comprobar('sin lider: 3 universo, 1 voto, 1 pide transporte', ($porLider[0]['universo'] ?? 0) === 3 && $porLider[0]['votaron'] === 1 && $porLider[0]['transporte_pendiente'] === 1 && $porLider[0]['lider'] === 'Sin lider asignado', json_encode($porLider[0] ?? null));
comprobar('el nombre del lider viene de su registro', ($porLider[$l1]['lider'] ?? '') === 'Lucia Lider Uno', (string) ($porLider[$l1]['lider'] ?? ''));
comprobar('las filas por puesto suman el universo y las de lider tambien', array_sum(array_column($r['por_puesto'], 'universo')) === 19 && array_sum(array_column($r['por_lider'], 'universo')) === 19);

comprobar('rutas del dia: 1 planeada, 1 en curso, 1 finalizada, 1 cancelada', $r['rutas']['planeada'] === 1 && $r['rutas']['en_curso'] === 1 && $r['rutas']['finalizada'] === 1 && $r['rutas']['cancelada'] === 1 && $r['rutas']['total'] === 4, json_encode($r['rutas']));
comprobar('transporte: cupos 13, demanda 8, deficit 1, 2 viajes, 8 pasajeros movidos',
    $r['transporte']['cupos_ofrecidos'] === 13 && $r['transporte']['demanda_pendiente'] === 8 && $r['transporte']['deficit'] === 1 && $r['transporte']['viajes'] === 2 && $r['transporte']['pasajeros_movidos'] === 8,
    json_encode($r['transporte']));

$manana = (new DateTimeImmutable($hoy))->modify('+1 day')->format('Y-m-d');
$rManana = $mov->resumen($A, ['fecha' => $manana]);
comprobar('otra fecha: sin rutas ni cupos, mismo universo', $rManana['rutas']['total'] === 0 && $rManana['transporte']['cupos_ofrecidos'] === 0 && $rManana['totales']['universo'] === 19);

echo "=== 2. Filtros: municipio, zona, puesto y lider ===\n";

$fM1 = $mov->resumen($A, ['municipio_id' => $e['m1'], 'fecha' => $hoy]);
comprobar('municipio 1 (P1 y P2): 15 universo, 6 votaron', $fM1['totales']['universo'] === 15 && $fM1['totales']['votaron'] === 6, json_encode($fM1['totales']));
comprobar('municipio 1: rutas = 1 planeada, 1 en curso, 1 cancelada, 0 finalizada', $fM1['rutas']['planeada'] === 1 && $fM1['rutas']['en_curso'] === 1 && $fM1['rutas']['cancelada'] === 1 && $fM1['rutas']['finalizada'] === 0, json_encode($fM1['rutas']));
$fM2 = $mov->resumen($A, ['municipio_id' => $e['m2'], 'fecha' => $hoy]);
comprobar('municipio 2 (P3): 4 universo, 3 votaron, 1 ruta finalizada', $fM2['totales']['universo'] === 4 && $fM2['totales']['votaron'] === 3 && $fM2['rutas']['finalizada'] === 1);
$fZ = $mov->resumen($A, ['zona_id' => $e['zona'], 'fecha' => $hoy]);
comprobar('zona 1 (P1 y P2): 15 universo', $fZ['totales']['universo'] === 15, (string) $fZ['totales']['universo']);
$fP = $mov->resumen($A, ['puesto_id' => $p3, 'fecha' => $hoy]);
comprobar('puesto 3: 4 universo, 3 votaron, 1 fila por puesto', $fP['totales']['universo'] === 4 && count($fP['por_puesto']) === 1);
$fL = $mov->resumen($A, ['lider_id' => $l1, 'fecha' => $hoy]);
comprobar('lider 1: 9 universo, 3 votaron, 5 con transporte pendiente', $fL['totales']['universo'] === 9 && $fL['totales']['votaron'] === 3 && $fL['totales']['transporte_pendiente'] === 5, json_encode($fL['totales']));
$fMix = $mov->resumen($A, ['municipio_id' => $e['m1'], 'lider_id' => $l2, 'fecha' => $hoy]);
comprobar('filtros combinados (municipio 1 + lider 2): 4 universo (solo b1..b4)', $fMix['totales']['universo'] === 4, (string) $fMix['totales']['universo']);
$rB = $mov->resumen($B, ['fecha' => $hoy]);
comprobar('la campana B no ve el universo de la A (aislamiento)', $rB['totales']['universo'] === 1 && $rB['totales']['votaron'] === 1, json_encode($rB['totales']));

echo "=== 3. Universo configurable ===\n";

$soloFavorables = (new MovilizacionService(['intenciones_incluidas' => ['a_favor'], 'indeciso_probabilidad_minima' => null]))->resumen($A, ['fecha' => $hoy]);
comprobar('sin indecisos: 18 en el universo', $soloFavorables['totales']['universo'] === 18, (string) $soloFavorables['totales']['universo']);
$todosIndecisos = (new MovilizacionService(['intenciones_incluidas' => ['a_favor'], 'indeciso_probabilidad_minima' => 0]))->resumen($A, ['fecha' => $hoy]);
comprobar('indecisos con cualquier probabilidad: 20', $todosIndecisos['totales']['universo'] === 20, (string) $todosIndecisos['totales']['universo']);
$conSinDefinir = (new MovilizacionService(['intenciones_incluidas' => ['a_favor', 'sin_definir'], 'indeciso_probabilidad_minima' => 60]))->resumen($A, ['fecha' => $hoy]);
comprobar('agregar sin_definir al universo: suma g2 y los dos lideres (sin_definir) = 22', $conSinDefinir['totales']['universo'] === 22, (string) $conSinDefinir['totales']['universo']);
comprobar('la descripcion del universo se muestra en pantalla', str_contains($mov->descripcionUniverso(), 'indecisos con probabilidad de votar de 60%'), $mov->descripcionUniverso());

echo "=== 4. Marcar y desmarcar: idempotente, transaccional y con bitacora ===\n";

$a4 = $votantes['a4'];
$cuenta = static fn (int $id, ?string $accion = null): int => (int) $db->selectOne(
    'SELECT COUNT(*) AS n FROM votante_voto_marcas WHERE votante_id = ?' . ($accion === null ? '' : " AND accion = '{$accion}'"),
    [$id]
)['n'];

$m1 = $mov->marcarVoto($A, $a4, true, $adminId, 'web');
comprobar('marcar cambia el estado y devuelve cambio = true', $m1 !== null && $m1['cambio'] === true && $m1['ya_voto'] === true && $m1['ya_voto_at'] !== null, json_encode($m1));
$fila = $db->selectOne('SELECT ya_voto, ya_voto_at, ya_voto_por FROM votantes WHERE id = ?', [$a4]);
comprobar('guarda ya_voto, la fecha y quien marco', (int) $fila['ya_voto'] === 1 && $fila['ya_voto_at'] !== null && (int) $fila['ya_voto_por'] === $adminId);
comprobar('escribe una fila en la bitacora', $cuenta($a4) === 1);

$m2 = $mov->marcarVoto($A, $a4, true, $adminId, 'web');
comprobar('marcar de nuevo es idempotente: cambio = false', $m2 !== null && $m2['cambio'] === false && $m2['ya_voto'] === true);
comprobar('y no duplica la bitacora', $cuenta($a4) === 1);

$bit = $db->selectOne('SELECT accion, origen, user_id, ip, campana_id FROM votante_voto_marcas WHERE votante_id = ?', [$a4]);
comprobar('la bitacora guarda accion, origen, usuario y campana', $bit['accion'] === 'marcar' && $bit['origen'] === 'web' && (int) $bit['user_id'] === $adminId && (int) $bit['campana_id'] === $A);

$m3 = $mov->marcarVoto($A, $a4, false, $adminId, 'web');
comprobar('desmarcar vuelve a 0 y limpia la fecha', $m3 !== null && $m3['cambio'] === true && $m3['ya_voto'] === false && $m3['ya_voto_at'] === null);
comprobar('y queda en la bitacora (2 filas: marcar y desmarcar)', $cuenta($a4) === 2 && $cuenta($a4, 'desmarcar') === 1);
$mov->marcarVoto($A, $a4, false, $adminId, 'web');
comprobar('desmarcar dos veces tampoco duplica', $cuenta($a4) === 2);

comprobar('un votante de otra campana no existe para la A (null = 404)', $mov->marcarVoto($A, $votantes['g7'], true, $adminId) === null);
comprobar('y no se toco', (int) $db->selectOne('SELECT ya_voto FROM votantes WHERE id = ?', [$votantes['g7']])['ya_voto'] === 1 && $cuenta($votantes['g7']) === 0);
comprobar('un votante borrado logicamente tampoco se marca', $mov->marcarVoto($A, $g6, false, $adminId) === null);
comprobar('un id inexistente devuelve null', $mov->marcarVoto($A, 99999999, true, $adminId) === null);

try {
    $mov->marcarVoto($A, $a4, true, $adminId, 'telepatia');
    comprobar('un origen invalido se rechaza', false);
} catch (ValidationException $ex) {
    comprobar('un origen invalido se rechaza (422)', isset($ex->errors()['origen']));
}

// La bitacora es inmutable tambien en la base de datos.
foreach (['UPDATE votante_voto_marcas SET accion = \'marcar\' WHERE votante_id = ?', 'DELETE FROM votante_voto_marcas WHERE votante_id = ?'] as $sql) {
    try {
        $db->affectingStatement($sql, [$a4]);
        comprobar('la bitacora rechaza ' . substr($sql, 0, 6), false);
    } catch (Throwable $ex) {
        comprobar('la bitacora rechaza ' . substr($sql, 0, 6) . ' (trigger de solo insercion)', str_contains($ex->getMessage(), 'solo insercion'), $ex->getMessage());
    }
}

try {
    VotanteVotoMarca::query()->first()?->update(['accion' => 'marcar']);
    comprobar('el modelo de la bitacora rechaza update', false);
} catch (LogicException) {
    comprobar('el modelo de la bitacora rechaza update', true);
}

$audit = (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion IN ('movilizacion.marcar_voto', 'movilizacion.desmarcar_voto') AND entidad_id = ?", [$a4])['n'];
comprobar('cada cambio real deja auditoria (2: marcar y desmarcar; los idempotentes no)', $audit === 2, (string) $audit);
$r2 = $mov->resumen($A, ['fecha' => $hoy]);
comprobar('el resumen no cambio (se marco y se desmarco)', $r2['totales']['votaron'] === 9);

echo "=== 5. Transporte y punto de encuentro ===\n";

$t1 = $mov->actualizarTransporte($A, $a4, true, $puntoId, $adminId);
comprobar('guarda necesita_transporte y el punto', $t1 !== null && $t1['necesita_transporte'] === true && $t1['punto_encuentro_id'] === $puntoId);
$t2 = $mov->actualizarTransporte($A, $a4, false, $puntoId, $adminId);
comprobar('al desmarcar el transporte se limpia el punto', $t2 !== null && $t2['punto_encuentro_id'] === null && (int) $db->selectOne('SELECT necesita_transporte FROM votantes WHERE id = ?', [$a4])['necesita_transporte'] === 0);
$mov->actualizarTransporte($A, $a4, true, null, $adminId);

$puntoB = (int) $db->insert("INSERT INTO puntos_encuentro (campana_id, nombre, estado, created_at, updated_at) VALUES (?, 'Punto B', 'activo', NOW(), NOW())", [$B]);

try {
    $mov->actualizarTransporte($A, $a4, true, $puntoB, $adminId);
    comprobar('un punto de otra campana se rechaza', false);
} catch (ValidationException $ex) {
    comprobar('un punto de otra campana se rechaza (422)', isset($ex->errors()['punto_encuentro_id']));
}

$pun->cambiarEstado($A, $puntoId, 'inactivo');

try {
    $mov->actualizarTransporte($A, $a4, true, $puntoId, $adminId);
    comprobar('un punto inactivo se rechaza', false);
} catch (ValidationException) {
    comprobar('un punto inactivo se rechaza (422)', true);
}

$pun->cambiarEstado($A, $puntoId, 'activo');
comprobar('transporte de un votante de otra campana = null', $mov->actualizarTransporte($A, $votantes['g7'], true, null, $adminId) === null);

echo "=== 6. Lista de pendientes, busqueda y privacidad del telefono ===\n";

$lista = $mov->listar($A, [], 'pendientes', '', 1, 100);
comprobar('pendientes = 10 (el universo que no ha votado)', $lista['meta']['total'] === 10, (string) $lista['meta']['total']);
$votaronLista = $mov->listar($A, [], 'votaron', '', 1, 100);
comprobar('votaron = 9', $votaronLista['meta']['total'] === 9);
comprobar('todos = 19', $mov->listar($A, [], 'todos', '', 1, 100)['meta']['total'] === 19);

$porId = static function (array $lista, int $id): ?array {
    foreach ($lista['data'] as $f) {
        if ($f['id'] === $id) {
            return $f;
        }
    }

    return null;
};

$todos = $mov->listar($A, [], 'todos', '', 1, 100);
$fa1 = $porId($todos, $votantes['a1']);
$fa2 = $porId($todos, $votantes['a2']);
$fa3 = $porId($todos, $votantes['a3']);
$fa4 = $porId($todos, $votantes['a4']);
comprobar('con autorizacion vigente se muestra el celular', $fa1['telefono'] === '3001110001' && $fa1['contacto_permitido'] === true);
comprobar('sin autorizacion NO se muestra el telefono', $fa2['telefono'] === null && $fa2['contacto_permitido'] === false);
comprobar('con la autorizacion REVOCADA NO se muestra el telefono', $fa3['telefono'] === null && $fa3['contacto_permitido'] === false);
comprobar('sin celular, con autorizacion, se usa el fijo', $fa4['telefono'] === '6071110004');
comprobar('ningun telefono de quien no autorizo aparece en la lista', !str_contains((string) json_encode($todos), '3001110002') && !str_contains((string) json_encode($todos), '3001110003'));

$porCedula = $mov->listar($A, [], 'todos', '1000000001', 1, 20);
comprobar('busqueda por cedula completa', $porCedula['meta']['total'] === 1 && $porCedula['data'][0]['id'] === $votantes['a1']);
$porPrefijo = $mov->listar($A, [], 'todos', '10000000', 1, 100);
comprobar('busqueda por prefijo de cedula (las 19 cedulas 10000000xx del universo)', $porPrefijo['meta']['total'] === 19, (string) $porPrefijo['meta']['total']);
$porNombre = $mov->listar($A, [], 'todos', 'a1 prueba', 1, 20);
comprobar('busqueda por nombre y apellido', $porNombre['meta']['total'] === 1 && $porNombre['data'][0]['id'] === $votantes['a1'], (string) $porNombre['meta']['total']);
comprobar('busqueda sin resultados', $mov->listar($A, [], 'todos', 'zzzz', 1, 20)['meta']['total'] === 0);
comprobar('un % en la busqueda no es comodin (se escapa)', $mov->listar($A, [], 'todos', '%', 1, 20)['meta']['total'] === 0);
$pag2 = $mov->listar($A, [], 'todos', '', 2, 8);
comprobar('paginacion: 19 en paginas de 8 -> 3 paginas, la 2 trae 8', $pag2['meta']['last_page'] === 3 && count($pag2['data']) === 8 && $pag2['meta']['from'] === 9 && $pag2['meta']['to'] === 16, json_encode($pag2['meta']));
$filtrada = $mov->listar($A, ['lider_id' => $l2, 'puesto_id' => $p3], 'todos', '', 1, 50);
comprobar('filtros de puesto y lider en la lista (e1..e3)', $filtrada['meta']['total'] === 3);
comprobar('la lista de otra campana no mezcla votantes', $mov->listar($B, [], 'todos', '', 1, 50)['meta']['total'] === 1);

echo "=== 7. CSV de pendientes ===\n";

$votanteInyeccion = $crear($A, 'h1', '3000000001', $p1, ['primer_nombre' => '=HYPERLINK("http://x")', 'primer_apellido' => 'Prueba', 'acepta_comunicaciones' => 0, 'celular' => '3009999999']);
$csv = $mov->exportarPendientesCsv($A, [], $adminId);
$lineas = array_values(array_filter(preg_split('/\r?\n/', $csv) ?: []));
comprobar('el CSV tiene cabecera y una fila por pendiente (11 con el nuevo)', count($lineas) === 12, (string) count($lineas));
comprobar('el CSV no incluye a quien ya voto ni a otras campanas', !str_contains($csv, '1000000002') && !str_contains($csv, '2000000007'));
comprobar('el CSV incluye el telefono solo de quien autorizo (a4: fijo 6071110004)', str_contains($csv, '6071110004'));
comprobar('el CSV NO incluye el telefono de quien no autorizo', !str_contains($csv, '3009999999'));
comprobar('el CSV neutraliza las formulas', str_contains($csv, "'=HYPERLINK") && !preg_match('/(^|,)"?=HYPERLINK/m', $csv));
comprobar('el CSV marca quien necesita transporte', str_contains($csv, ',Si,') || str_contains($csv, ',Si'));
comprobar('la exportacion queda en la auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'movilizacion.exportar_pendientes'")['n'] >= 1);
$db->affectingStatement('UPDATE votantes SET deleted_at = NOW() WHERE id = ?', [$votanteInyeccion]);

echo "=== 8. Importacion de cedulas por CSV ===\n";

$antes = $mov->resumen($A, ['fecha' => $hoy])['totales']['votaron'];
$archivo = "documento\n1000000004\n1000000013\n1000000013\n1000000001\nabc\n9999999999\n2000000007\n";
$sim = $mov->importarYaVoto($A, $archivo, false, $adminId);
comprobar('simulacion: lee 6 cedulas (una invalida), 1 repetida, 2 encontradas por marcar', $sim['modo'] === 'simulacion' && $sim['leidas'] === 7 && $sim['invalidas'] === 1 && $sim['duplicadas'] === 1 && $sim['validas'] === 5, json_encode($sim));
comprobar('simulacion: a4 y b3 por marcar, a1 ya estaba marcado', $sim['por_marcar'] === 2 && $sim['ya_marcadas'] === 1 && $sim['encontradas'] === 3, json_encode($sim));
comprobar('simulacion: 2 no encontradas (una inexistente y una de OTRA campana)', $sim['no_encontradas'] === 2 && in_array('2000000007', $sim['ejemplos_no_encontradas'], true), json_encode($sim));
comprobar('la simulacion no guarda nada', $mov->resumen($A, ['fecha' => $hoy])['totales']['votaron'] === $antes);

$apl = $mov->importarYaVoto($A, $archivo, true, $adminId);
comprobar('aplicar marca 2', $apl['marcadas'] === 2 && $apl['modo'] === 'aplicado', json_encode($apl));
comprobar('el avance sube en 2', $mov->resumen($A, ['fecha' => $hoy])['totales']['votaron'] === $antes + 2);
comprobar('cada marca importada tiene su bitacora con origen importacion', (int) $db->selectOne("SELECT COUNT(*) AS n FROM votante_voto_marcas WHERE origen = 'importacion' AND accion = 'marcar'")['n'] === 2);
comprobar('el votante de otra campana no se marco', (int) $db->selectOne('SELECT ya_voto FROM votantes WHERE id = ?', [$votantes['g7']])['ya_voto'] === 1 && $cuenta($votantes['g7']) === 0);
$apl2 = $mov->importarYaVoto($A, $archivo, true, $adminId);
comprobar('repetir la importacion es idempotente (0 marcadas)', $apl2['marcadas'] === 0 && $apl2['ya_marcadas'] === 3);
comprobar('la importacion deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'movilizacion.importar_ya_voto'")['n'] === 2);
$conTabs = $mov->importarYaVoto($A, "1000000014;otra\n", false, $adminId);
comprobar('acepta punto y coma como separador', $conTabs['encontradas'] === 1);

try {
    (new MovilizacionService(['importacion_max_filas' => 2]))->importarYaVoto($A, "1\n2\n3\n", false, $adminId);
    comprobar('un archivo con demasiadas cedulas se rechaza', false);
} catch (ValidationException) {
    comprobar('un archivo con demasiadas cedulas se rechaza (422)', true);
}

// Se restaura el estado para las pruebas HTTP.
$db->affectingStatement('UPDATE votantes SET ya_voto = 0, ya_voto_at = NULL WHERE id IN (?, ?)', [$votantes['a4'], $votantes['b3']]);

echo "=== 9. HTTP: API y web (permisos, aislamiento, CSRF) ===\n";

$H = $e['cabeceras'];
$api = static fn (string $rol, string $metodo, string $ruta, array $cuerpo = []): Response => $app->handle(
    Request::create($metodo, $ruta, $metodo === 'GET' ? $cuerpo : [], $metodo === 'GET' ? [] : $cuerpo, $H[$rol])
);

$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => true]);
comprobar('API: admin marca (200, cambio = true)', $x->status() === 200 && ($x->decoded()['data']['cambio'] ?? null) === true, $x->status() . ' ' . $x->content());
$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => true]);
comprobar('API: marcar otra vez es idempotente (200, cambio = false)', $x->status() === 200 && ($x->decoded()['data']['cambio'] ?? null) === false);
$x = $api('operador_call_center', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => false]);
comprobar('API: el operador puede desmarcar (movilizacion.marcar)', $x->status() === 200 && ($x->decoded()['data']['ya_voto'] ?? null) === false);
$x = $api('analista', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => true]);
comprobar('API: el analista NO puede marcar (403)', $x->status() === 403);
$x = $api('testigo', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => true]);
comprobar('API: el testigo NO puede marcar (403)', $x->status() === 403);
$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $votantes['g7'] . '/voto', ['ya_voto' => false]);
comprobar('API: un votante de otra campana da 404', $x->status() === 404, (string) $x->status());
$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $a4 . '/voto', ['ya_voto' => 'quizas']);
comprobar('API: un valor no booleano da 422', $x->status() === 422);
$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $a4 . '/transporte', ['necesita_transporte' => true, 'punto_encuentro_id' => $puntoB]);
comprobar('API: transporte con punto de otra campana da 422', $x->status() === 422, (string) $x->status());
$x = $api('admin_campana', 'POST', '/api/movilizacion/votantes/' . $a4 . '/transporte', ['necesita_transporte' => true, 'punto_encuentro_id' => $puntoId]);
comprobar('API: transporte valido (200)', $x->status() === 200);

$x = $api('analista', 'GET', '/api/movilizacion/resumen');
comprobar('API: el analista ve el resumen (movilizacion.view)', $x->status() === 200 && ($x->decoded()['data']['totales']['universo'] ?? 0) === 19, $x->status() . '');
$x = $api('juridico', 'GET', '/api/movilizacion/resumen');
comprobar('API: el abogado NO ve el resumen (403)', $x->status() === 403);
$x = $api('testigo', 'GET', '/api/movilizacion/votantes');
comprobar('API: el testigo NO ve la lista (403)', $x->status() === 403);
$x = $api('operador_call_center', 'GET', '/api/movilizacion/votantes', ['estado' => 'pendientes', 'per_page' => 5]);
comprobar('API: el operador ve la lista paginada', $x->status() === 200 && count($x->decoded()['data'] ?? []) === 5 && ($x->decoded()['meta']['total'] ?? 0) === 10, $x->status() . ' ' . substr($x->content(), 0, 120));
$x = $api('analista', 'GET', '/api/movilizacion/pendientes.csv');
comprobar('API: CSV de pendientes (200, text/csv)', $x->status() === 200 && str_contains($x->headers()['Content-Type'] ?? '', 'text/csv') && str_contains($x->content(), 'Documento'));
$x = $app->handle(Request::create('GET', '/api/movilizacion/resumen', [], [], $e['cabeceraB']));
comprobar('API: el admin de la campana B recibe el universo de B, no el de A', ($x->decoded()['data']['totales']['universo'] ?? -1) === 1, $x->content());

// Web: sesion + token CSRF.
$form = ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};

$entrar('operador_call_center');
$token = Session::token();
$url = '/logistica/movilizacion/votantes/' . $a4 . '/voto';

$sinToken = $app->handle(Request::create('POST', $url, [], ['ya_voto' => '1'], $form));
$estadoDb = (int) $db->selectOne('SELECT ya_voto FROM votantes WHERE id = ?', [$a4])['ya_voto'];
comprobar('web: un POST sin token CSRF no marca (redirige)', $sinToken->status() === 302 && $estadoDb === 0, $sinToken->status() . ' ya_voto=' . $estadoDb);

$conToken = $app->handle(Request::create('POST', $url, [], ['ya_voto' => '1'], $form + ['X-CSRF-Token' => $token]));
comprobar('web: con el token en la cabecera X-CSRF-Token marca (200)', $conToken->status() === 200 && ($conToken->decoded()['data']['ya_voto'] ?? null) === true, $conToken->status() . ' ' . $conToken->content());

$conCampo = $app->handle(Request::create('POST', $url, [], ['ya_voto' => '0', '_token' => $token], $form));
comprobar('web: con _token en el cuerpo desmarca (200)', $conCampo->status() === 200 && ($conCampo->decoded()['data']['ya_voto'] ?? null) === false);

$ajeno = $app->handle(Request::create('POST', '/logistica/movilizacion/votantes/' . $votantes['g7'] . '/voto', [], ['ya_voto' => '1', '_token' => $token], $form));
comprobar('web: un votante de otra campana da 404', $ajeno->status() === 404, (string) $ajeno->status());

$lista = $app->handle(Request::create('GET', '/logistica/movilizacion/lista', ['estado' => 'pendientes', 'q' => '1000000013'], [], ['Accept' => 'application/json']));
comprobar('web: la lista JSON busca por cedula', $lista->status() === 200 && ($lista->decoded()['meta']['total'] ?? 0) === 1, $lista->status() . ' ' . substr($lista->content(), 0, 150));

$paginaMarcar = $app->handle(Request::create('GET', '/logistica/movilizacion/marcar', [], [], ['Accept' => 'text/html']));
comprobar('web: la pantalla de marcar responde 200 y trae su configuracion data-*', $paginaMarcar->status() === 200 && str_contains($paginaMarcar->content(), 'data-marcador') && str_contains($paginaMarcar->content(), 'data-csrf'));
comprobar('web: sin scripts en linea (CSP)', !preg_match('/<script(?![^>]*\bsrc=)/i', $paginaMarcar->content()));

$tableroOp = $app->handle(Request::create('GET', '/logistica/movilizacion', [], [], ['Accept' => 'text/html']));
comprobar('web: el operador (movilizacion.view) ve el tablero', $tableroOp->status() === 200 && str_contains($tableroOp->content(), 'data-movilizacion') && str_contains($tableroOp->content(), 'data-inicial'));
$inicial = [];

if (preg_match('/data-inicial="([^"]*)"/', $tableroOp->content(), $mm) === 1) {
    $inicial = json_decode(html_entity_decode($mm[1], ENT_QUOTES), true) ?: [];
}

comprobar('web: la instantanea inicial embebida tiene las cifras (universo 19)', ($inicial['totales']['universo'] ?? 0) === 19);
$datos = $app->handle(Request::create('GET', '/logistica/movilizacion/datos', ['puesto_id' => $p3], [], ['Accept' => 'application/json']));
comprobar('web: el endpoint JSON de refresco respeta los filtros (puesto 3 = 4)', ($datos->decoded()['data']['totales']['universo'] ?? 0) === 4);
$csvWeb = $app->handle(Request::create('GET', '/logistica/movilizacion/pendientes.csv', ['municipio_id' => $e['m2']], [], ['Accept' => 'text/csv']));
comprobar('web: CSV filtrado por municipio 2 (solo f1 pendiente)', $csvWeb->status() === 200 && count(array_filter(preg_split('/\r?\n/', $csvWeb->content()) ?: [])) === 2, $csvWeb->content());

$entrar('analista');
$x = $app->handle(Request::create('GET', '/logistica/movilizacion/marcar', [], [], ['Accept' => 'text/html']));
comprobar('web: el analista NO entra a marcar (403)', $x->status() === 403, (string) $x->status());
$x = $app->handle(Request::create('GET', '/logistica/movilizacion', [], [], ['Accept' => 'text/html']));
comprobar('web: el analista ve el tablero', $x->status() === 200);
$entrar('testigo');
$x = $app->handle(Request::create('GET', '/logistica/movilizacion', [], [], ['Accept' => 'text/html']));
comprobar('web: el testigo va a /testigos (no entra al panel)', redirigeATestigos($x), (string) $x->status());
$entrar('juridico');
$x = $app->handle(Request::create('GET', '/logistica/movilizacion', [], [], ['Accept' => 'text/html']));
comprobar('web: el abogado NO ve el tablero (403)', $x->status() === 403, (string) $x->status());

// Importacion web con archivo.
$entrar('operador_call_center');
$token = Session::token();
$tmp = tempnam(sys_get_temp_dir(), 'csv');
file_put_contents($tmp, "documento\n1000000004\n");
$req = Request::create('POST', '/logistica/movilizacion/importar', [], ['_token' => $token, 'modo' => 'aplicar'], $form, [
    'archivo' => ['name' => 'c.csv', 'type' => 'text/csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)],
]);
$x = $app->handle($req);
comprobar('web: importar cedulas por CSV aplica y redirige', $x->status() === 302 && (int) $db->selectOne('SELECT ya_voto FROM votantes WHERE id = ?', [$a4])['ya_voto'] === 1, $x->status() . '');
@unlink($tmp);

echo "=== 10. Rendimiento con 50.000 votantes ===\n";

$campanaP = (int) $db->insert(
    "INSERT INTO campanas (nombre, slug, cargo_electoral_id, fecha_eleccion, tipo_eleccion, candidato_nombre, estado, created_at, updated_at)
     SELECT 'Campana Carga', 'campana-carga', cargo_electoral_id, fecha_eleccion, tipo_eleccion, 'Candidato Carga', 'activa', NOW(), NOW() FROM campanas WHERE id = ?",
    [$A]
);

// 150 puestos adicionales en el municipio 1 y 60 lideres.
$puestosCarga = [];

for ($i = 1; $i <= 150; ++$i) {
    $puestosCarga[] = (int) $db->insert(
        'INSERT INTO puestos_votacion (codigo, municipio_id, nombre, direccion, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
        ['C' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), $e['m1'], 'Puesto carga ' . $i, 'Calle ' . $i]
    );
}

$lideresCarga = [];

for ($i = 1; $i <= 60; ++$i) {
    $lideresCarga[] = (int) $db->insert(
        "INSERT INTO votantes (campana_id, documento, tipo_documento, primer_nombre, primer_apellido, es_lider, estado, intencion_voto, created_at, updated_at)
         VALUES (?, ?, 'CC', 'Lider', ?, 1, 'activo', 'sin_definir', NOW(), NOW())",
        [$campanaP, (string) (4000000 + $i), 'Carga ' . $i]
    );
}

mt_srand(20261208);
$intenciones = ['a_favor', 'a_favor', 'a_favor', 'indeciso', 'en_contra', 'sin_definir'];
$esperadoUniverso = 0;
$esperadoVotaron = 0;
$esperadoTransporte = 0;
$total = 50000;
$pdo = $db->pdo();
$t0 = microtime(true);

for ($lote = 0; $lote < $total / 1000; ++$lote) {
    $valores = [];
    $params = [];

    for ($k = 0; $k < 1000; ++$k) {
        $n = $lote * 1000 + $k;
        $puesto = mt_rand(1, 20) === 1 ? null : $puestosCarga[mt_rand(0, 149)];
        $intencion = $intenciones[mt_rand(0, 5)];
        $prob = mt_rand(0, 100);
        $lider = mt_rand(1, 3) === 1 ? null : $lideresCarga[mt_rand(0, 59)];
        $yaVoto = mt_rand(1, 100) <= 40 ? 1 : 0;
        $necesita = mt_rand(1, 100) <= 15 ? 1 : 0;

        $enUniverso = $puesto !== null && ($intencion === 'a_favor' || ($intencion === 'indeciso' && $prob >= 60));

        if ($enUniverso) {
            ++$esperadoUniverso;
            $esperadoVotaron += $yaVoto;
            $esperadoTransporte += ($necesita === 1 && $yaVoto === 0) ? 1 : 0;
        }

        $valores[] = "(?, ?, 'CC', 'Nombre', ?, ?, ?, ?, ?, ?, ?, ?, 'activo', NOW(), NOW())";
        array_push($params, $campanaP, (string) (9000000 + $n), 'Apellido' . ($n % 500), $puesto, $intencion, $prob, $lider, $yaVoto, $yaVoto === 1 ? date('Y-m-d H:i:s') : null, $necesita);
    }

    $pdo->prepare(
        'INSERT INTO votantes (campana_id, documento, tipo_documento, primer_nombre, primer_apellido, puesto_votacion_id, intencion_voto, probabilidad_voto, lider_asignado_id, ya_voto, ya_voto_at, necesita_transporte, estado, created_at, updated_at) VALUES '
        . implode(',', $valores)
    )->execute($params);
}

$sembrado = round(microtime(true) - $t0, 1);
$filas = (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes WHERE campana_id = ?', [$campanaP])['n'];
echo "  (sembrados {$filas} registros en {$sembrado} s; universo esperado {$esperadoUniverso})\n";
comprobar('se sembraron 50.060 registros (50.000 votantes + 60 lideres)', $filas === 50060, (string) $filas);

// Rutas y cupos de carga para que el resumen tambien cruce con rutas.
$db->select('ANALYZE TABLE votantes');
$tiempos = [];
$resumenCarga = null;

for ($i = 0; $i < 5; ++$i) {
    $ini = microtime(true);
    $resumenCarga = $mov->resumen($campanaP, ['fecha' => $hoy]);
    $tiempos[] = microtime(true) - $ini;
}

sort($tiempos);
$mediana = $tiempos[2];
printf("  resumen (50.000 votantes): min %.0f ms, mediana %.0f ms, max %.0f ms\n", $tiempos[0] * 1000, $mediana * 1000, $tiempos[4] * 1000);
comprobar('el resumen con 50.000 votantes tarda menos de 1 s (mediana de 5)', $mediana < 1.0, sprintf('%.3f s', $mediana));
comprobar('las cifras del resumen coinciden con el oraculo del generador',
    $resumenCarga['totales']['universo'] === $esperadoUniverso && $resumenCarga['totales']['votaron'] === $esperadoVotaron && $resumenCarga['totales']['transporte_pendiente'] === $esperadoTransporte,
    json_encode($resumenCarga['totales']) . " esperado {$esperadoUniverso}/{$esperadoVotaron}/{$esperadoTransporte}");
comprobar('por puesto suma el universo (150 puestos, tope de 500 filas)', array_sum(array_column($resumenCarga['por_puesto'], 'universo')) === $esperadoUniverso && count($resumenCarga['por_puesto']) === 150, (string) count($resumenCarga['por_puesto']));
comprobar('por lider suma el universo (60 lideres + sin lider)', array_sum(array_column($resumenCarga['por_lider'], 'universo')) === $esperadoUniverso && count($resumenCarga['por_lider']) === 61, (string) count($resumenCarga['por_lider']));

$ini = microtime(true);
$filtrado = $mov->resumen($campanaP, ['puesto_id' => $puestosCarga[0], 'fecha' => $hoy]);
$tFiltrado = microtime(true) - $ini;
printf("  resumen filtrado por puesto: %.0f ms\n", $tFiltrado * 1000);
comprobar('el resumen filtrado por puesto tarda menos de 1 s', $tFiltrado < 1.0);

$ini = microtime(true);
$pagina = $mov->listar($campanaP, ['puesto_id' => $puestosCarga[1]], 'pendientes', '', 1, 20);
$tLista = microtime(true) - $ini;
printf("  lista paginada de pendientes por puesto: %.0f ms (%d filas)\n", $tLista * 1000, $pagina['meta']['total']);
comprobar('la lista de pendientes por puesto tarda menos de 1 s', $tLista < 1.0);

$ini = microtime(true);
$busqueda = $mov->listar($campanaP, [], 'todos', '90000', 1, 20);
$tBusqueda = microtime(true) - $ini;
printf("  busqueda por prefijo de cedula sobre toda la campana: %.0f ms (%d coincidencias)\n", $tBusqueda * 1000, $busqueda['meta']['total']);
comprobar('la busqueda por cedula tarda menos de 1 s', $tBusqueda < 1.0);

$ini = microtime(true);
$mov->marcarVoto($campanaP, $lideresCarga[0], true, $adminId);
$tMarca = microtime(true) - $ini;
printf("  marcar un votante: %.0f ms\n", $tMarca * 1000);
comprobar('marcar un votante tarda menos de 0,5 s con 50.000 filas', $tMarca < 0.5);

$plan = $db->select(
    'EXPLAIN SELECT COUNT(*) FROM votantes v WHERE v.campana_id = ? AND v.puesto_votacion_id = ? AND v.ya_voto = 0',
    [$campanaP, $puestosCarga[0]]
);
comprobar('la consulta por (campana, puesto, ya_voto) usa el indice votantes_campana_puesto_yavoto_index', str_contains((string) json_encode($plan), 'votantes_campana_puesto_yavoto_index'), (string) json_encode($plan));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
