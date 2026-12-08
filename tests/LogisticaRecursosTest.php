<?php

declare(strict_types=1);

/**
 * Prueba del inventario de recursos (entrega 2): alta y validaciones, maquina de estados de los equipos
 * (prestar, devolver, dano, perdida, baja), existencias de los consumibles (422 claro), historial, pendientes de
 * devolver con vencidos, CSV, acta imprimible, permisos por rol, aislamiento entre campanas (404) y CSRF.
 *
 * Usa la BD de pruebas privada:  export DB_TEST_DATABASE=gestion_campanas_recursos_test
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
use App\Core\Request;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Logistica\RecursoService;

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
$adminB = (int) $e['adminB']->getKey();
$hoy = Dates::today();
$ayer = (new DateTimeImmutable($hoy))->modify('-1 day')->format('Y-m-d');
$manana = (new DateTimeImmutable($hoy))->modify('+1 day')->format('Y-m-d');
$H = $e['cabeceras'];
$api = static fn (string $rol, string $metodo, string $ruta, array $cuerpo = []) => $app->handle(
    Request::create($metodo, $ruta, $metodo === 'GET' ? $cuerpo : [], $metodo === 'GET' ? [] : $cuerpo, $H[$rol])
);

$rec = new RecursoService();
$equipo = static fn (array $x = []): array => $x + ['nombre' => 'Radio Motorola', 'tipo' => 'radio', 'codigo_interno' => 'RAD-01', 'serial' => 'SN-0001', 'valor_estimado' => '350000', 'ubicacion' => 'Bodega central'];
$mov = static fn (int $id, array $d, ?int $u = null): ?array => $rec->registrarMovimiento($A, $id, $d, $u ?? $adminId);
$estado = static fn (int $id): array => $db->selectOne('SELECT estado, existencias, cantidad_total FROM recursos WHERE id = ?', [$id]);

echo "=== 1. Alta y validaciones ===\n";

$r1 = $rec->crear($A, $equipo(), $adminId);
$R1 = (int) $r1->getKey();
comprobar('crear un equipo: disponible, unidad unica, existencias 1', $r1->estado === 'disponible' && (int) $r1->es_consumible === 0 && (int) $r1->existencias === 1 && (int) $r1->campana_id === $A);
comprobar('el alta deja una entrada inicial en el historial', (int) $db->selectOne("SELECT COUNT(*) AS n FROM recurso_movimientos WHERE recurso_id = ? AND tipo = 'entrada'", [$R1])['n'] === 1);
comprobar('codigo interno repetido en la misma campana -> 422', isset((errores(static fn () => $rec->crear($A, $equipo(['nombre' => 'Otro']), $adminId)) ?? [])['codigo_interno']));
comprobar('el mismo codigo en otra campana es valido', $rec->crear($B, $equipo(), $adminB)->estado === 'disponible');
comprobar('API: tipo invalido -> 422', $api('admin_campana', 'POST', '/api/logistica/recursos', $equipo(['tipo' => 'nave', 'codigo_interno' => 'X1']))->status() === 422);
comprobar('API: sin nombre -> 422', $api('admin_campana', 'POST', '/api/logistica/recursos', ['tipo' => 'radio', 'codigo_interno' => 'X2'])->status() === 422);
comprobar('API: valor negativo -> 422', $api('admin_campana', 'POST', '/api/logistica/recursos', $equipo(['codigo_interno' => 'X3', 'valor_estimado' => -1]))->status() === 422);
$x = $api('admin_campana', 'POST', '/api/logistica/recursos', $equipo(['nombre' => 'Tablet', 'tipo' => 'tablet', 'codigo_interno' => 'TAB-01', 'serial' => null]));
comprobar('API: crear un recurso (201)', $x->status() === 201 && ($x->decoded()['data']['codigo_interno'] ?? '') === 'TAB-01', (string) $x->status());
$c1 = $rec->crear($A, ['nombre' => 'Camisetas', 'tipo' => 'camiseta', 'codigo_interno' => 'CAM-01', 'es_consumible' => 1, 'cantidad_total' => 50], $adminId);
$C1 = (int) $c1->getKey();
comprobar('un consumible nace con sus existencias = cantidad total', (int) $c1->existencias === 50 && (int) $c1->cantidad_total === 50 && (int) $c1->es_consumible === 1);
$ed = $rec->actualizar($A, $R1, $equipo(['nombre' => 'Radio Motorola XT', 'ubicacion' => 'Bodega norte']), $adminId);
comprobar('editar los datos del recurso', $ed !== null && $ed['nombre'] === 'Radio Motorola XT' && $ed['ubicacion'] === 'Bodega norte' && $ed['estado'] === 'disponible');
comprobar('actualizar un recurso de otra campana -> null', $rec->actualizar($B, $R1, $equipo(), $adminB) === null);
comprobar('obtener un recurso de otra campana -> null', $rec->obtener($B, $R1) === null);

echo "=== 2. Equipos: maquina de estados ===\n";

comprobar('prestar sin responsable -> 422', isset((errores(fn () => $mov($R1, ['tipo' => 'prestamo'])) ?? [])['responsable_nombre']));
comprobar('prestar con fecha de compromiso pasada -> 422', isset((errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'Ana', 'fecha_compromiso_devolucion' => $ayer])) ?? [])['fecha_compromiso_devolucion']));
comprobar('prestar con cantidad 3 a una unidad unica -> 422', isset((errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'Ana', 'cantidad' => 3])) ?? [])['cantidad']));
comprobar('devolver algo que esta en bodega -> 422', errores(fn () => $mov($R1, ['tipo' => 'devolucion'])) !== null);
comprobar('entregar_consumible a una unidad unica -> 422', errores(fn () => $mov($R1, ['tipo' => 'entrega_consumible', 'responsable_nombre' => 'Ana'])) !== null);
comprobar('un fallo no cambia el estado', $estado($R1)['estado'] === 'disponible');
$p = $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'Ana Torres', 'responsable_documento' => '1001', 'responsable_telefono' => '3001112233', 'fecha_compromiso_devolucion' => $manana, 'puesto_votacion_id' => $e['p1']]);
comprobar('prestar con fecha: queda prestado y sin existencias', $p !== null && $estado($R1)['estado'] === 'prestado' && (int) $estado($R1)['existencias'] === 0);
comprobar('el prestamo guarda responsable, compromiso y puesto', (static function () use ($db, $p, $manana, $e): bool {
    $m = $db->selectOne('SELECT * FROM recurso_movimientos WHERE id = ?', [$p['movimiento_id']]);

    return $m['responsable_nombre'] === 'Ana Torres' && $m['responsable_documento'] === '1001' && substr((string) $m['fecha_compromiso_devolucion'], 0, 10) === $manana && (int) $m['puesto_votacion_id'] === $e['p1'] && $m['estado_resultante'] === 'prestado';
})());
comprobar('no se presta lo que ya esta prestado -> 422', errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'Otro'])) !== null);
comprobar('no se da de baja un equipo prestado (primero se devuelve) -> 422', errores(fn () => $mov($R1, ['tipo' => 'baja'])) !== null);
$d = $mov($R1, ['tipo' => 'devolucion', 'observaciones' => 'Completo']);
comprobar('devolver: queda devuelto, con existencias 1 y enlazado al prestamo', $estado($R1)['estado'] === 'devuelto' && (int) $estado($R1)['existencias'] === 1 && (int) $db->selectOne('SELECT prestamo_id FROM recurso_movimientos WHERE id = ?', [$d['movimiento_id']])['prestamo_id'] === (int) $p['movimiento_id']);
$a = $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'Luis Gomez']);
comprobar('prestar sin fecha de compromiso es una asignacion', $estado($R1)['estado'] === 'asignado');
comprobar('un asignado pasa a no devuelto', $mov($R1, ['tipo' => 'no_devuelto']) !== null && $estado($R1)['estado'] === 'no_devuelto');
comprobar('un no devuelto no se marca otra vez -> 422', errores(fn () => $mov($R1, ['tipo' => 'no_devuelto'])) !== null);
comprobar('reportar perdida sin observaciones -> 422', isset((errores(fn () => $mov($R1, ['tipo' => 'perdida'])) ?? [])['observaciones']));
$mov($R1, ['tipo' => 'perdida', 'observaciones' => 'Se perdio en la ruta 3']);
comprobar('perdida: queda perdido', $estado($R1)['estado'] === 'perdido');
comprobar('un perdido no se presta -> 422', errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'X'])) !== null);
$mov($R1, ['tipo' => 'entrada', 'observaciones' => 'Apareció']);
comprobar('un perdido que aparece vuelve a disponible', $estado($R1)['estado'] === 'disponible' && (int) $estado($R1)['existencias'] === 1);
comprobar('una entrada a un equipo disponible -> 422', errores(fn () => $mov($R1, ['tipo' => 'entrada'])) !== null);
comprobar('dano sin observaciones -> 422', isset((errores(fn () => $mov($R1, ['tipo' => 'dano'])) ?? [])['observaciones']));
$mov($R1, ['tipo' => 'dano', 'observaciones' => 'Pantalla rota']);
comprobar('dano: queda danado y no se puede prestar', $estado($R1)['estado'] === 'danado' && errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'X'])) !== null);
comprobar('un danado no se devuelve -> 422', errores(fn () => $mov($R1, ['tipo' => 'devolucion'])) !== null);
$mov($R1, ['tipo' => 'entrada', 'observaciones' => 'Reparado']);
comprobar('un danado reparado vuelve a disponible', $estado($R1)['estado'] === 'disponible');
$mov($R1, ['tipo' => 'baja']);
comprobar('baja: el equipo sale del inventario', $estado($R1)['estado'] === 'baja');
comprobar('desde baja nada es posible (prestar, entrada, danar) -> 422', errores(fn () => $mov($R1, ['tipo' => 'prestamo', 'responsable_nombre' => 'X'])) !== null && errores(fn () => $mov($R1, ['tipo' => 'entrada'])) !== null && errores(fn () => $mov($R1, ['tipo' => 'dano', 'observaciones' => 'x'])) !== null);
comprobar('movimiento de tipo invalido -> 422', errores(fn () => $mov($R1, ['tipo' => 'regalo'])) !== null);
comprobar('movimiento sobre un recurso de otra campana -> null', $rec->registrarMovimiento($B, $R1, ['tipo' => 'baja'], $adminB) === null);
$hist = $rec->obtener($A, $R1)['movimientos'];
comprobar('el historial conserva todos los movimientos (nunca se borran)', count($hist) === 10 && $hist[0]['tipo'] === 'baja' && $hist[count($hist) - 1]['tipo'] === 'entrada', (string) count($hist));
comprobar('cada movimiento guarda quien lo registro', (int) $hist[0]['user_id'] === $adminId && trim((string) $hist[0]['registrado_por_nombre']) !== '');

echo "=== 3. Prestamo a un usuario de la campana y referencias ===\n";

$r2 = $rec->crear($A, $equipo(['nombre' => 'Celular', 'tipo' => 'celular', 'codigo_interno' => 'CEL-01', 'serial' => 'IMEI-1']), $adminId);
$R2 = (int) $r2->getKey();
$testigoId = (int) $e['usuarios']['testigo']->getKey();
$mov($R2, ['tipo' => 'prestamo', 'responsable_user_id' => $testigoId, 'testigo_user_id' => $testigoId, 'fecha_compromiso_devolucion' => $hoy]);
$m = $db->selectOne("SELECT * FROM recurso_movimientos WHERE recurso_id = ? AND tipo = 'prestamo'", [$R2]);
comprobar('prestar a un usuario completa nombre y telefono desde su ficha', (int) $m['responsable_user_id'] === $testigoId && trim((string) $m['responsable_nombre']) !== '' && $m['responsable_telefono'] !== null, json_encode($m));
$R3x = (int) $rec->crear($A, $equipo(['nombre' => 'Tablet 2', 'tipo' => 'tablet', 'codigo_interno' => 'TAB-02']), $adminId)->getKey();
comprobar('prestar a un usuario de otra campana -> 422', isset((errores(fn () => $mov($R3x, ['tipo' => 'prestamo', 'responsable_user_id' => $adminB])) ?? [])['responsable_user_id']));
comprobar('movimiento con una ruta de otra campana -> 422', errores(fn () => $mov($R3x, ['tipo' => 'prestamo', 'responsable_nombre' => 'X', 'ruta_id' => 999999])) !== null);
comprobar('movimiento con un puesto que no existe -> 422', errores(fn () => $mov($R3x, ['tipo' => 'prestamo', 'responsable_nombre' => 'X', 'puesto_votacion_id' => 999999])) !== null);
comprobar('movimiento con un evento que no existe -> 422', errores(fn () => $mov($R3x, ['tipo' => 'prestamo', 'responsable_nombre' => 'X', 'evento_id' => 999999])) !== null);
comprobar('los fallos de referencia no dejaron el equipo prestado', $estado($R3x)['estado'] === 'disponible');

echo "=== 4. Consumibles: existencias ===\n";

comprobar('entregar mas de lo que hay -> 422 con las cifras', (static function () use ($mov, $C1): bool {
    $er = errores(fn () => $mov($C1, ['tipo' => 'entrega_consumible', 'cantidad' => 51, 'responsable_nombre' => 'Lider']));

    return isset($er['cantidad']) && str_contains($er['cantidad'][0], '50') && str_contains($er['cantidad'][0], '51');
})());
comprobar('entregar sin responsable -> 422', errores(fn () => $mov($C1, ['tipo' => 'entrega_consumible', 'cantidad' => 5])) !== null);
comprobar('un consumible no se presta -> 422', errores(fn () => $mov($C1, ['tipo' => 'prestamo', 'responsable_nombre' => 'X'])) !== null);
comprobar('cantidad 0 -> 422', errores(fn () => $mov($C1, ['tipo' => 'entrega_consumible', 'cantidad' => 0, 'responsable_nombre' => 'X'])) !== null);
$mov($C1, ['tipo' => 'entrega_consumible', 'cantidad' => 20, 'responsable_nombre' => 'Lider Norte']);
comprobar('entregar 20 deja 30 en bodega y 50 registrados', (int) $estado($C1)['existencias'] === 30 && (int) $estado($C1)['cantidad_total'] === 50);
$mov($C1, ['tipo' => 'devolucion', 'cantidad' => 5]);
comprobar('devolver 5 sobrantes deja 35', (int) $estado($C1)['existencias'] === 35);
comprobar('devolver mas de lo entregado (por encima del total) -> 422', errores(fn () => $mov($C1, ['tipo' => 'devolucion', 'cantidad' => 20])) !== null);
$mov($C1, ['tipo' => 'entrada', 'cantidad' => 10]);
comprobar('una entrada de 10 sube existencias a 45 y el total a 60', (int) $estado($C1)['existencias'] === 45 && (int) $estado($C1)['cantidad_total'] === 60);
comprobar('ajustar sin motivo -> 422', errores(fn () => $mov($C1, ['tipo' => 'ajuste', 'cantidad' => 40])) !== null);
$mov($C1, ['tipo' => 'ajuste', 'cantidad' => 40, 'observaciones' => 'Conteo fisico']);
comprobar('el ajuste fija las existencias en el conteo (40) y mueve el total (55)', (int) $estado($C1)['existencias'] === 40 && (int) $estado($C1)['cantidad_total'] === 55);
$mov($C1, ['tipo' => 'dano', 'cantidad' => 3, 'observaciones' => 'Mojadas']);
$mov($C1, ['tipo' => 'perdida', 'cantidad' => 2, 'observaciones' => 'No aparecen']);
comprobar('dano de 3 y perdida de 2 bajan existencias a 35 y total a 50', (int) $estado($C1)['existencias'] === 35 && (int) $estado($C1)['cantidad_total'] === 50);
comprobar('un consumible no se marca como no devuelto -> 422', errores(fn () => $mov($C1, ['tipo' => 'no_devuelto'])) !== null);
$mov($C1, ['tipo' => 'baja', 'cantidad' => 5]);
comprobar('dar de baja 5 deja 30 y el total 45', (int) $estado($C1)['existencias'] === 30 && (int) $estado($C1)['cantidad_total'] === 45);
$ult = $db->selectOne('SELECT estado_resultante, existencias_resultantes FROM recurso_movimientos WHERE recurso_id = ? ORDER BY id DESC LIMIT 1', [$C1]);
comprobar('cada movimiento guarda las existencias resultantes (trazabilidad)', (int) $ult['existencias_resultantes'] === 30);
$x = $api('admin_campana', 'POST', '/api/logistica/recursos/' . $C1 . '/movimientos', ['tipo' => 'entrega_consumible', 'cantidad' => 999, 'responsable_nombre' => 'X']);
comprobar('API: entregar de mas -> 422 con mensaje y sin cambiar nada', $x->status() === 422 && (int) $estado($C1)['existencias'] === 30, (string) $x->status());
$x = $api('admin_campana', 'POST', '/api/logistica/recursos/' . $C1 . '/movimientos', ['tipo' => 'entrega_consumible', 'cantidad' => 10, 'responsable_nombre' => 'Lider Sur']);
comprobar('API: entregar 10 (201)', $x->status() === 201 && (int) $estado($C1)['existencias'] === 20, (string) $x->status());

echo "=== 5. Pendientes de devolver y vencidos ===\n";

$Rv = (int) $rec->crear($A, $equipo(['nombre' => 'Megafono', 'tipo' => 'megafono', 'codigo_interno' => 'MEG-01', 'serial' => null]), $adminId)->getKey();
$Rn = (int) $rec->crear($A, $equipo(['nombre' => 'Carpa', 'tipo' => 'carpa', 'codigo_interno' => 'CAR-01', 'serial' => null]), $adminId)->getKey();
$mov($Rv, ['tipo' => 'prestamo', 'responsable_nombre' => 'Pedro Vencido', 'fecha_compromiso_devolucion' => $manana]);
$db->affectingStatement("UPDATE recurso_movimientos SET fecha_compromiso_devolucion = ? WHERE recurso_id = ? AND tipo = 'prestamo'", [(new DateTimeImmutable($hoy))->modify('-3 days')->format('Y-m-d'), $Rv]);
$mov($Rn, ['tipo' => 'prestamo', 'responsable_nombre' => 'Nora Asignada']);
$pend = $rec->pendientes($A);
$nombres = array_column($pend, 'codigo_interno');
comprobar('pendientes: lo prestado y lo asignado (celular, megafono, carpa); no lo devuelto ni lo dado de baja', count($pend) === 3 && !in_array('RAD-01', $nombres, true) && in_array('MEG-01', $nombres, true) && in_array('CAR-01', $nombres, true) && in_array('CEL-01', $nombres, true), json_encode($nombres));
comprobar('el vencido va primero, con 3 dias', $pend[0]['codigo_interno'] === 'MEG-01' && $pend[0]['vencido'] === true && (int) $pend[0]['dias_vencido'] === 3, json_encode($pend[0]));
comprobar('un prestamo con fecha de hoy no esta vencido', array_column($pend, 'vencido', 'codigo_interno')['CEL-01'] === false);
comprobar('un asignado sin fecha no esta vencido', array_column($pend, 'vencido', 'codigo_interno')['CAR-01'] === false);
$mov($Rn, ['tipo' => 'no_devuelto']);
comprobar('un no devuelto cuenta como vencido', array_column($rec->pendientes($A), 'vencido', 'codigo_interno')['CAR-01'] === true);
$res = $rec->resumen($A);
comprobar('resumen: recursos, fuera (3), vencidos (2) y consumibles (1)', $res['fuera'] === 3 && $res['vencidos'] === 2 && $res['consumibles'] === 1 && $res['recursos'] >= 5, json_encode($res));
comprobar('pendientes no mezcla campanas', $rec->pendientes($B) === []);
$lista = $rec->listar($A, ['estado' => 'prestado']);
comprobar('listar por estado: solo prestados (celular y megafono)', count($lista['data']) === 2 && $lista['meta']['total'] === 2, json_encode($lista['meta']));
comprobar('listar buscando por serial', count($rec->listar($A, ['q' => 'IMEI-1'])['data']) === 1);
comprobar('listar consumibles', count($rec->listar($A, ['consumible' => '1'])['data']) === 1);
comprobar('listar de la campana B no trae nada de A', count($rec->listar($B, ['q' => 'CEL-01'])['data']) === 0);

echo "=== 6. CSV ===\n";

$rec->crear($A, $equipo(['nombre' => '=HYPERLINK("http://x")', 'codigo_interno' => 'F-01', 'serial' => null]), $adminId);
$csv = $rec->exportarCsv($A, []);
$lineas = array_values(array_filter(preg_split('/\r?\n/', $csv) ?: []));
comprobar('CSV de inventario: cabecera y una fila por recurso', count($lineas) === 1 + (int) $db->selectOne('SELECT COUNT(*) AS n FROM recursos WHERE campana_id = ?', [$A])['n'] && str_contains($lineas[0], 'Codigo'), (string) count($lineas));
comprobar('CSV de inventario: neutraliza formulas y no trae otra campana', str_contains($csv, "'=HYPERLINK") && !preg_match('/(^|,)"?=HYPERLINK/m', $csv) && substr_count($csv, 'RAD-01') === 1);
$csvP = $rec->exportarPendientesCsv($A);
comprobar('CSV de pendientes: los 3 pendientes y su responsable', count(array_filter(preg_split('/\r?\n/', $csvP) ?: [])) === 4 && str_contains($csvP, 'Pedro Vencido') && str_contains($csvP, 'Nora Asignada'));
comprobar('la exportacion deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion LIKE 'logistica.recurso.exportar%'")['n'] >= 1);

echo "=== 7. API: permisos por rol y aislamiento ===\n";

$matriz = [
    'super_admin' => [200, 201, 201],
    'admin_campana' => [200, 201, 201],
    'coordinador' => [200, 201, 201],
    'analista' => [200, 403, 403],
    'operador_call_center' => [403, 403, 403],
    'testigo' => [403, 403, 403],
    'juridico' => [403, 403, 403],
];
$n = 0;

foreach ($matriz as $rol => [$ver, $crear, $mover]) {
    ++$n;
    $g = $api($rol, 'GET', '/api/logistica/recursos');
    $p = $api($rol, 'POST', '/api/logistica/recursos', $equipo(['codigo_interno' => 'P-' . $n, 'serial' => null]));
    $mv = $api($rol, 'POST', '/api/logistica/recursos/' . $C1 . '/movimientos', ['tipo' => 'entrada', 'cantidad' => 1]);
    comprobar("permisos {$rol}: ver {$ver}, crear {$crear}, mover {$mover}", $g->status() === $ver && $p->status() === $crear && $mv->status() === $mover, $g->status() . '/' . $p->status() . '/' . $mv->status());
}

$x = $api('analista', 'GET', '/api/logistica/recursos/pendientes');
comprobar('API: pendientes (200) para quien puede ver', $x->status() === 200 && count($x->decoded()['data'] ?? []) === 3, (string) $x->status());
$RB = (int) $db->selectOne('SELECT id FROM recursos WHERE campana_id = ? LIMIT 1', [$B])['id'];
$s = [
    $api('admin_campana', 'GET', '/api/logistica/recursos/' . $RB)->status(),
    $api('admin_campana', 'PUT', '/api/logistica/recursos/' . $RB, $equipo())->status(),
    $api('admin_campana', 'POST', '/api/logistica/recursos/' . $RB . '/movimientos', ['tipo' => 'baja'])->status(),
];
comprobar('API aislamiento: ver, editar y mover un recurso de otra campana -> 404', $s === [404, 404, 404], json_encode($s));
comprobar('y el recurso de la otra campana quedo intacto', (new RecursoService())->obtener($B, $RB)['estado'] === 'disponible');
$x = $api('admin_campana', 'GET', '/api/logistica/recursos', ['q' => 'RAD-01']);
comprobar('API: listado filtrado (200) sin recursos de otra campana', $x->status() === 200 && count($x->decoded()['data']) === 1 && ($x->decoded()['meta']['total'] ?? 0) === 1);
$x = $api('admin_campana', 'PUT', '/api/logistica/recursos/' . $R2, $equipo(['nombre' => 'Celular 2', 'tipo' => 'celular', 'codigo_interno' => 'CEL-01']));
comprobar('API: editar un recurso (200)', $x->status() === 200 && ($x->decoded()['data']['nombre'] ?? '') === 'Celular 2', (string) $x->status());
$x = $app->handle(Request::create('GET', '/api/logistica/recursos', [], [], ['Accept' => 'application/json']));
comprobar('API sin autenticar -> 401', $x->status() === 401);

echo "=== 8. Web: pantallas, acta, CSRF y permisos ===\n";

$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$entrar('admin_campana');
$token = Session::token();
$web = static function (string $url, array $q = []) use ($app) {
    $partes = explode('?', $url, 2);
    parse_str($partes[1] ?? '', $c);

    return $app->handle(Request::create('GET', $partes[0], $q + $c, [], ['Accept' => 'text/html']));
};
$prestamoMov = (int) $db->selectOne("SELECT id FROM recurso_movimientos WHERE recurso_id = ? AND tipo = 'prestamo'", [$Rv])['id'];

foreach (['/logistica/recursos', '/logistica/recursos?estado=prestado', '/logistica/recursos?q=CAM', '/logistica/recursos/nuevo', '/logistica/recursos/pendientes',
    '/logistica/recursos/' . $R2, '/logistica/recursos/' . $C1, '/logistica/recursos/' . $Rv . '/editar', '/logistica/recursos/movimientos/' . $prestamoMov . '/acta'] as $url) {
    $x = $web($url);
    comprobar("web GET {$url} -> 200", $x->status() === 200, (string) $x->status());
    comprobar("web GET {$url} sin scripts en linea ni errores PHP", !preg_match('/<script(?![^>]*\bsrc=)/i', $x->content()) && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $x->content()));
}

$x = $web('/logistica/recursos/pendientes');
comprobar('web: los vencidos salen resaltados y con los dias', str_contains($x->content(), 'bg-red-50') && str_contains($x->content(), 'Vencido hace 3'));
$x = $web('/logistica/recursos/' . $R2);
comprobar('web: la ficha muestra quien lo tiene y las acciones de un prestado', str_contains($x->content(), 'Registrar devolucion') && str_contains($x->content(), 'Historial'));
$x = $web('/logistica/recursos/' . $C1);
comprobar('web: la ficha de un consumible muestra existencias y la entrega', str_contains($x->content(), 'En bodega') && str_contains($x->content(), 'Registrar entrega'));
$x = $web('/logistica/recursos/movimientos/' . $prestamoMov . '/acta');
comprobar('web: el acta trae nombre, equipo, firma y el boton de imprimir', str_contains($x->content(), 'Pedro Vencido') && str_contains($x->content(), 'MEG-01') && str_contains($x->content(), 'Firma de quien recibe') && str_contains($x->content(), 'data-imprimir') && str_contains($x->content(), 'logistica-hoja.js'));
$entradaMov = (int) $db->selectOne("SELECT id FROM recurso_movimientos WHERE recurso_id = ? AND tipo = 'entrada' LIMIT 1", [$R2])['id'];
comprobar('web: el acta de una entrada de inventario no existe (404)', $web('/logistica/recursos/movimientos/' . $entradaMov . '/acta')->status() === 404);
$movB = (int) $db->selectOne('SELECT id FROM recurso_movimientos WHERE campana_id = ? LIMIT 1', [$B])['id'];
comprobar('web: el acta de otra campana -> 404', $web('/logistica/recursos/movimientos/' . $movB . '/acta')->status() === 404);
comprobar('web: ficha y edicion de un recurso de otra campana -> 404', $web('/logistica/recursos/' . $RB)->status() === 404 && $web('/logistica/recursos/' . $RB . '/editar')->status() === 404);
$x = $web('/logistica/recursos/exportar.csv');
comprobar('web: CSV del inventario (200, text/csv, adjunto)', $x->status() === 200 && str_contains($x->headers()['Content-Type'] ?? '', 'text/csv') && str_contains($x->headers()['Content-Disposition'] ?? '', 'attachment'));
$x = $web('/logistica/recursos/pendientes.csv');
comprobar('web: CSV de pendientes (200)', $x->status() === 200 && str_contains($x->content(), 'Pedro Vencido'));

$cuerpo = ['nombre' => 'Chaleco', 'tipo' => 'chaleco', 'codigo_interno' => 'CHA-01'];
$app->handle(Request::create('POST', '/logistica/recursos', [], $cuerpo, $form));
comprobar('web: POST sin token CSRF no crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM recursos WHERE codigo_interno = 'CHA-01'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/logistica/recursos', [], $cuerpo + ['_token' => $token], $form));
comprobar('web: POST con token crea y redirige', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM recursos WHERE codigo_interno = 'CHA-01' AND campana_id = ?", [$A])['n'] === 1, (string) $x->status());
$app->handle(Request::create('POST', '/logistica/recursos', [], $cuerpo + ['_token' => $token], $form));
comprobar('web: un codigo repetido no se duplica', (int) $db->selectOne("SELECT COUNT(*) AS n FROM recursos WHERE codigo_interno = 'CHA-01'")['n'] === 1);
$cha = (int) $db->selectOne("SELECT id FROM recursos WHERE codigo_interno = 'CHA-01'")['id'];
$app->handle(Request::create('POST', '/logistica/recursos/' . $cha . '/movimientos', [], ['tipo' => 'prestamo', 'responsable_nombre' => 'Web'], $form));
comprobar('web: un movimiento sin token CSRF no se registra', $estado($cha)['estado'] === 'disponible');
$x = $app->handle(Request::create('POST', '/logistica/recursos/' . $cha . '/movimientos', [], ['_token' => $token, 'tipo' => 'prestamo', 'responsable_nombre' => 'Web', 'fecha_compromiso_devolucion' => $manana], $form));
comprobar('web: un movimiento con token se registra', $x->status() === 302 && $estado($cha)['estado'] === 'prestado');
$app->handle(Request::create('POST', '/logistica/recursos/' . $cha . '/movimientos', [], ['_token' => $token, 'tipo' => 'dano'], $form));
comprobar('web: un dano sin descripcion vuelve al formulario sin cambiar el estado', $estado($cha)['estado'] === 'prestado');
$x = $app->handle(Request::create('POST', '/logistica/recursos/' . $RB . '/movimientos', [], ['_token' => $token, 'tipo' => 'baja'], $form));
comprobar('web: mover un recurso de otra campana -> 404 y sin cambios', $x->status() === 404 && $rec->obtener($B, $RB)['estado'] === 'disponible', (string) $x->status());

$entrar('analista');
$x = $web('/logistica/recursos');
comprobar('web: el analista ve el inventario sin boton de nuevo', $x->status() === 200 && !str_contains($x->content(), '/logistica/recursos/nuevo'));
$x = $web('/logistica/recursos/' . $R2);
comprobar('web: el analista ve la ficha sin formularios de accion', $x->status() === 200 && !str_contains($x->content(), '/' . $R2 . '/movimientos'));
comprobar('web: el analista no abre el alta (403)', $web('/logistica/recursos/nuevo')->status() === 403);
$x = $app->handle(Request::create('POST', '/logistica/recursos/' . $cha . '/movimientos', [], ['_token' => Session::token(), 'tipo' => 'devolucion'], $form));
comprobar('web: el analista no registra movimientos (403)', $x->status() === 403 && $estado($cha)['estado'] === 'prestado');
$entrar('operador_call_center');
comprobar('web: el operador no ve recursos (403)', $web('/logistica/recursos')->status() === 403 && $web('/logistica/recursos/movimientos/' . $prestamoMov . '/acta')->status() === 403);
$entrar('testigo');
$x = $web('/logistica/recursos');
comprobar('web: el testigo no entra', redirigeATestigos($x) || $x->status() === 403, (string) $x->status());

echo "=== 9. Rutas y trazabilidad ===\n";

comprobar('todas las rutas de recursos exigen un permiso de logistica', (static function () use ($app): bool {
    $n = 0;

    foreach ($app->router()->routes() as $r) {
        if (str_contains($r->uri(), '/logistica/recursos')) {
            ++$n;
            $ok = false;

            foreach ($r->middlewareList() as $m) {
                $ok = $ok || str_starts_with($m, 'permission:logistica.');
            }

            if (!$ok) {
                return false;
            }
        }
    }

    return $n === 17;
})());
comprobar('ninguna ruta GET de recursos modifica datos (las escrituras son POST/PUT)', (static function () use ($app): bool {
    foreach ($app->router()->routes() as $r) {
        if (str_contains($r->uri(), '/logistica/recursos') && in_array('GET', $r->methods(), true) && preg_match('#/(movimientos|aprobar)$#', $r->uri()) === 1) {
            return false;
        }
    }

    return true;
})());
comprobar('el codigo interno es unico por campana a nivel de base de datos', (static function () use ($db, $A): bool {
    try {
        $db->affectingStatement("INSERT INTO recursos (campana_id, nombre, tipo, codigo_interno, es_consumible, cantidad_total, existencias, estado, created_at, updated_at) VALUES (?, 'Dup', 'radio', 'RAD-01', 0, 1, 1, 'disponible', NOW(), NOW())", [$A]);

        return false;
    } catch (Throwable) {
        return true;
    }
})());
comprobar('las acciones dejan auditoria (alta, prestamo, devolucion, baja)', (int) $db->selectOne("SELECT COUNT(DISTINCT accion) AS n FROM auditoria WHERE accion IN ('logistica.recurso.crear','logistica.recurso.prestamo','logistica.recurso.devolucion','logistica.recurso.baja')")['n'] === 4);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
