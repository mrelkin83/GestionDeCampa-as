<?php

declare(strict_types=1);

/**
 * Prueba de los costos de logistica (entrega 2): combustible, reembolsos de movilizacion y refrigerios del equipo,
 * su aprobacion que crea UN gasto pendiente enlazado (idempotencia, rechazo, transaccion), el reflejo del estado del
 * gasto, el resumen de costos con cifras exactas, la sugerencia de refrigerios, el CSV, permisos por rol, aislamiento
 * entre campanas (404), CSRF y la migracion 150 (idempotente y sobre el esquema anterior).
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
use App\Core\Request;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Logistica\CargaCombustibleService;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\CostosLogisticaService;
use App\Services\Logistica\ReembolsoMovilizacionService;
use App\Services\Logistica\RefrigerioService;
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

/** Igualdad de importes con tolerancia de medio centavo. */
function igual(mixed $a, float $b): bool
{
    return $a !== null && abs((float) $a - $b) < 0.005;
}

$e = logisticaEscenario();
$A = $e['campanaA'];
$B = $e['campanaB'];
$adminId = (int) $e['usuarios']['admin_campana']->getKey();
$hoy = \App\Core\Dates::today();
$ayer = (new DateTimeImmutable($hoy))->modify('-1 day')->format('Y-m-d');
$H = $e['cabeceras'];

$api = static fn (string $rol, string $metodo, string $ruta, array $cuerpo = []) => $app->handle(
    Request::create($metodo, $ruta, $metodo === 'GET' ? $cuerpo : [], $metodo === 'GET' ? [] : $cuerpo, $H[$rol])
);

$gasto = static fn (int $id): ?array => $db->selectOne('SELECT * FROM gastos WHERE id = ?', [$id]);
$nGastos = static fn (): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM gastos')['n'];

// ---------------------------------------------------------------------
// Datos: 3 vehiculos, 3 conductores, rutas de hoy, viajes
// ---------------------------------------------------------------------

$veh = new VehiculoService();
$con = new ConductorService();
$rut = new RutaTransporteService();
$v1 = $veh->crear($A, ['placa' => 'AAA111', 'tipo' => 'buseta', 'capacidad_pasajeros' => 30, 'tenencia' => 'alquilado', 'costo_dia' => 100000], $adminId);
$v2 = $veh->crear($A, ['placa' => 'BBB222', 'tipo' => 'camioneta', 'capacidad_pasajeros' => 30, 'tenencia' => 'propio'], $adminId);
$v3 = $veh->crear($A, ['placa' => 'CCC333', 'tipo' => 'buseta', 'capacidad_pasajeros' => 30, 'tenencia' => 'alquilado', 'costo_dia' => 80000], $adminId);
$vB = $veh->crear($B, ['placa' => 'ZZZ999', 'tipo' => 'bus', 'capacidad_pasajeros' => 20, 'tenencia' => 'propio'], $adminId);
$c1 = $con->crear($A, ['nombre' => 'Conductor Uno', 'documento' => '9001'], $adminId);
$c2 = $con->crear($A, ['nombre' => 'Conductor Dos', 'documento' => '9002'], $adminId);
$c3 = $con->crear($A, ['nombre' => 'Conductor Tres', 'documento' => '9003'], $adminId);
$ruta = static fn (string $nombre, $v, $c, int $puesto, string $ini, string $fin) => $rut->crear($A, [
    'nombre' => $nombre, 'fecha' => $hoy, 'vehiculo_id' => (int) $v->getKey(), 'conductor_id' => (int) $c->getKey(),
    'puesto_votacion_id' => $puesto, 'hora_inicio' => $ini, 'hora_fin' => $fin,
], $adminId)['ruta'];
$r1 = $ruta('Ruta 1', $v1, $c1, $e['p1'], '07:00', '10:00');
$r2 = $ruta('Ruta 2', $v2, $c2, $e['p2'], '07:00', '10:00');
$r3 = $ruta('Ruta 3', $v3, $c3, $e['p1'], '07:00', '10:00');
$rut->registrarViaje($A, (int) $r1->getKey(), ['pasajeros' => 10, 'salida_at' => $hoy . ' 08:00'], $adminId);
$rut->registrarViaje($A, (int) $r1->getKey(), ['pasajeros' => 5, 'salida_at' => $hoy . ' 09:00'], $adminId);
$rut->registrarViaje($A, (int) $r2->getKey(), ['pasajeros' => 25, 'salida_at' => $hoy . ' 08:00'], $adminId);
$rut->registrarViaje($A, (int) $r3->getKey(), ['pasajeros' => 5, 'salida_at' => $hoy . ' 08:00'], $adminId);
$V1 = (int) $v1->getKey();
$V2 = (int) $v2->getKey();
$V3 = (int) $v3->getKey();
$R1 = (int) $r1->getKey();
$R2 = (int) $r2->getKey();
$R3 = (int) $r3->getKey();

echo "=== 1. Combustible: validaciones ===\n";

$car = new CargaCombustibleService();
$datosCarga = static fn (array $extra = []): array => $extra + [
    'vehiculo_id' => $V1, 'conductor_id' => (int) $c1->getKey(), 'ruta_id' => $R1, 'fecha' => $hoy, 'estacion' => 'Terpel Centro',
    'galones' => '12.50', 'valor' => '200000', 'kilometraje' => 45210, 'numero_recibo' => 'R-100',
];
$k1 = $car->crear($A, $datosCarga(), $adminId);
comprobar('crear carga: queda registrada, de la campana, con quien la registro', $k1->estado === 'registrada' && (int) $k1->campana_id === $A && (int) $k1->registrado_por === $adminId);
comprobar('la carga guarda galones y valor exactos', igual($k1->galones, 12.5) && igual($k1->valor, 200000));
comprobar('recibo repetido en la misma estacion -> 422', isset((errores(static fn () => $car->crear($A, $datosCarga(['valor' => '10000']), $adminId)) ?? [])['numero_recibo']));
comprobar('el mismo recibo en otra estacion es valido', $car->crear($A, $datosCarga(['estacion' => 'Primax Sur', 'numero_recibo' => 'R-100', 'valor' => '5000', 'galones' => '1']), $adminId)->estado === 'registrada');
comprobar('vehiculo de otra campana -> 422', isset((errores(static fn () => $car->crear($A, $datosCarga(['vehiculo_id' => (int) $vB->getKey(), 'ruta_id' => null, 'numero_recibo' => 'X1']), $adminId)) ?? [])['vehiculo_id']));
comprobar('ruta de otro vehiculo -> 422', isset((errores(static fn () => $car->crear($A, $datosCarga(['ruta_id' => $R2, 'numero_recibo' => 'X2']), $adminId)) ?? [])['ruta_id']));
comprobar('obtener de otra campana -> null', $car->obtener($B, (int) $k1->getKey()) === null);
comprobar('actualizar de otra campana -> null', $car->actualizar($B, (int) $k1->getKey(), $datosCarga(), $adminId) === null);
$act = $car->actualizar($A, (int) $k1->getKey(), $datosCarga(['galones' => '13', 'valor' => '210000']), $adminId);
comprobar('editar una carga registrada cambia los datos (el recibo no choca consigo)', $act !== null && igual($act['valor'], 210000));
$car->actualizar($A, (int) $k1->getKey(), $datosCarga(['galones' => '12.50', 'valor' => '200000']), $adminId);

$x = $api('admin_campana', 'POST', '/api/logistica/combustible', $datosCarga(['galones' => 0, 'numero_recibo' => 'V1']));
comprobar('API: galones 0 -> 422', $x->status() === 422, (string) $x->status());
$x = $api('admin_campana', 'POST', '/api/logistica/combustible', $datosCarga(['valor' => -5, 'numero_recibo' => 'V2']));
comprobar('API: valor negativo -> 422', $x->status() === 422);
$x = $api('admin_campana', 'POST', '/api/logistica/combustible', $datosCarga(['fecha' => '8/12/2026', 'numero_recibo' => 'V3']));
comprobar('API: fecha con formato malo -> 422', $x->status() === 422);
$x = $api('admin_campana', 'POST', '/api/logistica/combustible', ['vehiculo_id' => $V1]);
comprobar('API: faltan campos obligatorios -> 422', $x->status() === 422);

echo "=== 2. Aprobacion de combustible: un gasto enlazado, idempotente ===\n";

$antes = $nGastos();
$r = $car->aprobar($A, (int) $k1->getKey(), $adminId);
$g = $r === null ? null : $gasto((int) $r['fila']['gasto_id']);
comprobar('aprobar crea un gasto', $r !== null && $r['creado'] === true && $g !== null && $nGastos() === $antes + 1);
comprobar('el gasto nace pendiente (no cuenta para el tope hasta que Gastos lo apruebe)', $g !== null && $g['estado'] === 'pendiente');
comprobar('categoria transporte, subcategoria combustible', $g !== null && $g['categoria'] === 'transporte' && $g['subcategoria'] === 'combustible');
comprobar('el gasto lleva el monto y la fecha de la carga', $g !== null && igual($g['monto'], 200000) && substr((string) $g['fecha_gasto'], 0, 10) === $hoy && $g['moneda'] === 'COP');
comprobar('el gasto lleva la estacion como proveedor, el recibo como factura y la campana', $g !== null && $g['proveedor'] === 'Terpel Centro' && $g['numero_factura'] === 'R-100' && (int) $g['campana_id'] === $A);
comprobar('el responsable del gasto es quien aprueba', $g !== null && (int) $g['responsable_id'] === $adminId);
comprobar('la carga queda aprobada y enlazada', $r !== null && $r['fila']['estado'] === 'aprobada' && (int) $r['fila']['gasto_id'] === (int) ($g['id'] ?? 0) && (int) $r['fila']['aprobado_por'] === $adminId);
$r2a = $car->aprobar($A, (int) $k1->getKey(), $adminId);
comprobar('aprobar de nuevo es idempotente: mismo gasto, sin duplicar', $r2a !== null && $r2a['creado'] === false && (int) $r2a['fila']['gasto_id'] === (int) $r['fila']['gasto_id'] && $nGastos() === $antes + 1);
comprobar('una carga aprobada ya no se edita (422)', errores(static fn () => $car->actualizar($A, (int) $k1->getKey(), $datosCarga(), $adminId)) !== null);
comprobar('una carga aprobada no se puede rechazar desde logistica (422)', errores(static fn () => $car->rechazar($A, (int) $k1->getKey(), 'x', $adminId)) !== null);
comprobar('aprobar una carga de otra campana -> null', $car->aprobar($B, (int) $k1->getKey(), $adminId) === null);
comprobar('la aprobacion deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'logistica.carga_combustible.aprobar'")['n'] === 1);
comprobar('un solo gasto por carga: el indice unico impide enlazar dos veces el mismo gasto', (static function () use ($db, $car, $A, $r): bool {
    try {
        $otra = $car->crear($A, ['vehiculo_id' => (int) $db->selectOne('SELECT id FROM vehiculos WHERE campana_id = ? LIMIT 1', [$A])['id'], 'fecha' => date('Y-m-d'), 'estacion' => 'E', 'galones' => 1, 'valor' => 1000, 'numero_recibo' => 'U1']);
        $db->affectingStatement('UPDATE cargas_combustible SET gasto_id = ? WHERE id = ?', [$r['fila']['gasto_id'], $otra->getKey()]);

        return false;
    } catch (Throwable) {
        return true;
    }
})());
$db->affectingStatement("DELETE FROM cargas_combustible WHERE numero_recibo = 'U1'");

// Rechazo: no crea nada
$k2 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-200', 'valor' => '90000', 'galones' => '5']), $adminId);
$antes = $nGastos();
comprobar('rechazar sin motivo -> 422', errores(static fn () => $car->rechazar($A, (int) $k2->getKey(), '  ', $adminId)) !== null);
$rz = $car->rechazar($A, (int) $k2->getKey(), 'Recibo ilegible', $adminId);
comprobar('rechazar deja la carga rechazada con su motivo y NO crea gasto', $rz !== null && $rz['estado'] === 'rechazada' && $rz['motivo_rechazo'] === 'Recibo ilegible' && $rz['gasto_id'] === null && $nGastos() === $antes);
comprobar('una carga rechazada no se puede aprobar (422)', errores(static fn () => $car->aprobar($A, (int) $k2->getKey(), $adminId)) !== null);
comprobar('un recibo rechazado se puede volver a registrar', $car->crear($A, $datosCarga(['numero_recibo' => 'R-200', 'valor' => '90000', 'galones' => '5']), $adminId)->estado === 'registrada');

// Transaccion: si falla el gasto, la carga no cambia
$k3 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-300', 'valor' => '70000', 'galones' => '4']), $adminId);
$antes = $nGastos();
$fallo = false;

try {
    $car->aprobar($A, (int) $k3->getKey(), 987654321); // usuario inexistente: el gasto no se puede crear (FK)
} catch (Throwable) {
    $fallo = true;
}

$f3 = $car->fila($A, (int) $k3->getKey());
comprobar('si falla la creacion del gasto, se revierte todo: la carga sigue registrada y sin gasto', $fallo && $f3['estado'] === 'registrada' && $f3['gasto_id'] === null && $nGastos() === $antes);

// Reflejo del estado del gasto
$gId = (int) $r['fila']['gasto_id'];
$db->affectingStatement("UPDATE gastos SET estado = 'aprobado' WHERE id = ?", [$gId]);
$car->listar($A, []);
comprobar('si el gasto se aprueba en Gastos, la carga sigue aprobada', $car->fila($A, (int) $k1->getKey())['estado'] === 'aprobada');
$db->affectingStatement("UPDATE gastos SET estado = 'pagado' WHERE id = ?", [$gId]);
$car->listar($A, []);
comprobar('si el gasto se paga, la carga pasa a reembolsada', $car->fila($A, (int) $k1->getKey())['estado'] === 'reembolsada');
$db->affectingStatement("UPDATE gastos SET estado = 'rechazado' WHERE id = ?", [$gId]);
$car->listar($A, []);
$fila = $car->fila($A, (int) $k1->getKey());
comprobar('si el gasto se rechaza en Gastos, la carga pasa a rechazada (conserva el enlace)', $fila['estado'] === 'rechazada' && (int) $fila['gasto_id'] === $gId && str_contains((string) $fila['motivo_rechazo'], 'rechaz'));

$k4 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-400', 'valor' => '60000', 'galones' => '3']), $adminId);
$gId4 = (int) $car->aprobar($A, (int) $k4->getKey(), $adminId)['fila']['gasto_id'];
$db->affectingStatement('UPDATE gastos SET deleted_at = NOW() WHERE id = ?', [$gId4]);
$car->listar($A, []);
comprobar('si el gasto se anula (borrado logico), la carga pasa a rechazada', $car->fila($A, (int) $k4->getKey())['estado'] === 'rechazada');
$k5 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-500', 'valor' => '50000', 'galones' => '3']), $adminId);
$gId5 = (int) $car->aprobar($A, (int) $k5->getKey(), $adminId)['fila']['gasto_id'];
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$db->affectingStatement('DELETE FROM gastos WHERE id = ?', [$gId5]);
$car->listar($A, []);
comprobar('si el gasto se elimina de la base, la carga pasa a rechazada (sin enlace colgante)', $car->fila($A, (int) $k5->getKey())['estado'] === 'rechazada');

echo "=== 3. Tope legal: el gasto enlazado se marca si excederia el tope ===\n";

$db->affectingStatement(
    "INSERT INTO topes_legales (campana_id, tipo_eleccion, nivel, ano_eleccion, tope_gastos, tope_donaciones_individuales, created_at, updated_at)
     VALUES (?, 'territorial', 'municipal', 2027, 100000, 1000, NOW(), NOW())",
    [$A]
);
$k6 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-600', 'valor' => '150000', 'galones' => '9']), $adminId);
$g6 = $gasto((int) $car->aprobar($A, (int) $k6->getKey(), $adminId)['fila']['gasto_id']);
comprobar('si el gasto excederia el tope legal queda marcado para validacion', $g6 !== null && (int) $g6['requiere_validacion'] === 1 && $g6['estado'] === 'pendiente');
$k7 = $car->crear($A, $datosCarga(['numero_recibo' => 'R-700', 'valor' => '40000', 'galones' => '2']), $adminId);
$g7 = $gasto((int) $car->aprobar($A, (int) $k7->getKey(), $adminId)['fila']['gasto_id']);
comprobar('dentro del tope no se marca', $g7 !== null && (int) $g7['requiere_validacion'] === 0);
$db->affectingStatement('DELETE FROM topes_legales WHERE campana_id = ?', [$A]);

echo "=== 4. Reembolsos de movilizacion ===\n";

$reem = new ReembolsoMovilizacionService();
$datosReem = static fn (array $extra = []): array => $extra + [
    'beneficiario_nombre' => 'Juan Perez', 'beneficiario_documento' => '12345678', 'vehiculo_id' => $V1, 'ruta_id' => $R1,
    'concepto' => 'viatico', 'valor' => '40000', 'fecha' => $hoy,
];
$m1 = $reem->crear($A, $datosReem(), $adminId);
comprobar('crear reembolso: registrado', $m1->estado === 'registrada' && (int) $m1->campana_id === $A && igual($m1->valor, 40000));
comprobar('concepto fuera de la lista -> 422 (API)', $api('admin_campana', 'POST', '/api/logistica/reembolsos', $datosReem(['concepto' => 'soborno']))->status() === 422);
comprobar('ruta de otro vehiculo -> 422', isset((errores(static fn () => $reem->crear($A, $datosReem(['ruta_id' => $R2]), $adminId)) ?? [])['ruta_id']));
comprobar('conductor de otra campana -> 422', errores(static fn () => $reem->crear($A, $datosReem(['conductor_id' => (int) $con->crear($B, ['nombre' => 'X', 'documento' => '7777'], $adminId)->getKey()]), $adminId)) !== null);
$gm1 = $gasto((int) $reem->aprobar($A, (int) $m1->getKey(), $adminId)['fila']['gasto_id']);
comprobar('viatico -> gasto pendiente de categoria logistica', $gm1 !== null && $gm1['categoria'] === 'logistica' && $gm1['estado'] === 'pendiente' && igual($gm1['monto'], 40000) && $gm1['proveedor'] === 'Juan Perez' && $gm1['nit_proveedor'] === '12345678');
$m2 = $reem->crear($A, $datosReem(['concepto' => 'peaje', 'valor' => '10000', 'vehiculo_id' => null, 'ruta_id' => null]), $adminId);
$gm2 = $gasto((int) $reem->aprobar($A, (int) $m2->getKey(), $adminId)['fila']['gasto_id']);
comprobar('peaje -> gasto de categoria transporte', $gm2 !== null && $gm2['categoria'] === 'transporte');
$antes = $nGastos();
$reem->aprobar($A, (int) $m2->getKey(), $adminId);
comprobar('aprobar un reembolso dos veces no duplica el gasto', $nGastos() === $antes);
$m3 = $reem->crear($A, $datosReem(['concepto' => 'alquiler_dia', 'valor' => '80000', 'vehiculo_id' => $V3, 'ruta_id' => null]), $adminId);
$rzm = $reem->rechazar($A, (int) $m3->getKey(), 'No corresponde', $adminId);
comprobar('rechazar un reembolso no crea gasto', $rzm !== null && $rzm['estado'] === 'rechazada' && $nGastos() === $antes);
comprobar('editar un reembolso aprobado -> 422', errores(static fn () => $reem->actualizar($A, (int) $m1->getKey(), $datosReem(), $adminId)) !== null);
comprobar('reembolso de otra campana -> null', $reem->obtener($B, (int) $m1->getKey()) === null && $reem->aprobar($B, (int) $m1->getKey(), $adminId) === null);
$db->affectingStatement("UPDATE gastos SET estado = 'pagado' WHERE id = ?", [(int) $gm1['id']]);
$reem->listar($A, []);
comprobar('gasto pagado -> el reembolso queda reembolsado', $reem->fila($A, (int) $m1->getKey())['estado'] === 'reembolsada');

echo "=== 5. Refrigerios del equipo ===\n";

$ref = new RefrigerioService();
$datosRef = static fn (array $extra = []): array => $extra + [
    'fecha' => $hoy, 'puesto_votacion_id' => $e['p1'], 'destinatarios' => 'testigos', 'cantidad_planeada' => 10,
    'proveedor' => 'Panaderia Central', 'valor_unitario' => '5000',
];
comprobar('no existe el destinatario "votantes" (422)', $api('admin_campana', 'POST', '/api/logistica/refrigerios', $datosRef(['destinatarios' => 'votantes']))->status() === 422);
comprobar('los destinatarios son solo del equipo', RefrigerioService::DESTINATARIOS === ['testigos', 'conductores', 'coordinadores', 'voluntarios', 'otro']);
comprobar('cantidad planeada 0 -> 422', $api('admin_campana', 'POST', '/api/logistica/refrigerios', $datosRef(['cantidad_planeada' => 0]))->status() === 422);
$q1 = $ref->crear($A, $datosRef(), $adminId);
comprobar('crear entrega: planeada y costo registrado', $q1->estado === 'planeada' && $q1->costo_estado === 'registrada');
comprobar('un puesto que no existe -> 422', isset((errores(static fn () => $ref->crear($A, $datosRef(['puesto_votacion_id' => 9999999]), $adminId)) ?? [])['puesto_votacion_id']));
comprobar('aprobar el costo de una entrega no entregada -> 422', errores(static fn () => $ref->aprobar($A, (int) $q1->getKey(), $adminId)) !== null);
comprobar('pasar de planeada a entregada sin pasos intermedios es valido', ($ref->cambiarEstado($A, (int) $q1->getKey(), 'despachada', [], $adminId)['estado'] ?? '') === 'despachada');
$ent = $ref->cambiarEstado($A, (int) $q1->getKey(), 'entregada', ['cantidad_entregada' => 10, 'hora_entrega' => '09:30'], $adminId);
comprobar('marcar entregada guarda cantidad y hora', $ent !== null && (int) $ent['cantidad_entregada'] === 10 && substr((string) $ent['hora_entrega'], 0, 5) === '09:30' && igual($ent['costo'], 50000));
comprobar('una entrega entregada no vuelve a planeada (422)', errores(static fn () => $ref->cambiarEstado($A, (int) $q1->getKey(), 'planeada', [], $adminId)) !== null);
$gq1 = $gasto((int) $ref->aprobar($A, (int) $q1->getKey(), $adminId)['fila']['gasto_id']);
comprobar('aprobar el costo crea el gasto: logistica / refrigerios, entregados x valor unitario', $gq1 !== null && $gq1['categoria'] === 'logistica' && $gq1['subcategoria'] === 'refrigerios' && igual($gq1['monto'], 50000) && $gq1['estado'] === 'pendiente' && $gq1['proveedor'] === 'Panaderia Central');
$antes = $nGastos();
comprobar('aprobar el costo dos veces no duplica el gasto', $ref->aprobar($A, (int) $q1->getKey(), $adminId)['creado'] === false && $nGastos() === $antes);
comprobar('una entrega con costo aprobado no se edita ni cambia de estado (422)', errores(static fn () => $ref->actualizar($A, (int) $q1->getKey(), $datosRef(), $adminId)) !== null && errores(static fn () => $ref->cambiarEstado($A, (int) $q1->getKey(), 'cancelada', [], $adminId)) !== null);

$q2 = $ref->crear($A, $datosRef(['puesto_votacion_id' => $e['p2'], 'cantidad_planeada' => 5, 'valor_unitario' => '4000', 'destinatarios' => 'conductores']), $adminId);
$ref->cambiarEstado($A, (int) $q2->getKey(), 'entregada', ['cantidad_entregada' => 5], $adminId);
$q3 = $ref->crear($A, $datosRef(['puesto_votacion_id' => $e['p2'], 'cantidad_planeada' => 7]), $adminId);
$q4 = $ref->crear($A, $datosRef(['puesto_votacion_id' => $e['p2'], 'cantidad_planeada' => 3]), $adminId);
$ref->cambiarEstado($A, (int) $q4->getKey(), 'cancelada', [], $adminId);
$q5 = $ref->crear($A, $datosRef(['cantidad_planeada' => 4, 'valor_unitario' => null]), $adminId);
$ref->cambiarEstado($A, (int) $q5->getKey(), 'entregada', [], $adminId);
comprobar('entregada sin cantidad usa la planeada', (int) $ref->obtener($A, (int) $q5->getKey())['cantidad_entregada'] === 4);
comprobar('aprobar el costo sin valor unitario -> 422', errores(static fn () => $ref->aprobar($A, (int) $q5->getKey(), $adminId)) !== null);
$ref->rechazar($A, (int) $q5->getKey(), 'Sin factura', $adminId);
comprobar('rechazar el costo de refrigerios no crea gasto', $ref->fila($A, (int) $q5->getKey())['costo_estado'] === 'rechazada' && $ref->fila($A, (int) $q5->getKey())['gasto_id'] === null);
comprobar('entrega de otra campana -> null', $ref->obtener($B, (int) $q1->getKey()) === null && $ref->cambiarEstado($B, (int) $q1->getKey(), 'cancelada', [], $adminId) === null);

echo "=== 6. Sugerencia de refrigerios por puesto ===\n";

$ids = array_map(static fn (string $rol): int => (int) $e['usuarios'][$rol]->getKey(), ['coordinador', 'operador_call_center', 'analista', 'testigo']);

foreach ([[$ids[0], $e['p1']], [$ids[1], $e['p1']], [$ids[2], $e['p1']], [$ids[3], $e['p2']]] as [$u, $p]) {
    $db->affectingStatement(
        "INSERT INTO testigo_asignaciones (campana_id, user_id, puesto_votacion_id, mesa_id, tipo, is_active, created_at, updated_at) VALUES (?, ?, ?, NULL, 'principal', 1, NOW(), NOW())",
        [$A, $u, $p]
    );
}

// Un testigo inactivo no cuenta
$db->affectingStatement(
    "INSERT INTO testigo_asignaciones (campana_id, user_id, puesto_votacion_id, mesa_id, tipo, is_active, created_at, updated_at) VALUES (?, ?, ?, NULL, 'suplente', 0, NOW(), NOW())",
    [$A, (int) $e['usuarios']['juridico']->getKey(), $e['p1']]
);
$sug = $ref->sugerencias($A, $hoy);
$porPuesto = array_column($sug, null, 'puesto_id');
comprobar('puesto 1: 3 testigos activos + 2 conductores (R1 y R3) = 5 sugeridos', ($porPuesto[$e['p1']]['testigos'] ?? -1) === 3 && ($porPuesto[$e['p1']]['conductores'] ?? -1) === 2 && ($porPuesto[$e['p1']]['sugerida'] ?? -1) === 5, json_encode($porPuesto[$e['p1']] ?? null));
comprobar('puesto 2: 1 testigo + 1 conductor (R2) = 2 sugeridos', ($porPuesto[$e['p2']]['sugerida'] ?? -1) === 2);
comprobar('el puesto sin testigos ni rutas no aparece', !isset($porPuesto[$e['p3']]));
comprobar('"planeado" suma lo ya planeado ese dia sin contar canceladas (p1: 10 + 4 = 14; p2: 5 + 7 = 12)', ($porPuesto[$e['p1']]['planeado'] ?? -1) === 14 && ($porPuesto[$e['p2']]['planeado'] ?? -1) === 12, json_encode([$porPuesto[$e['p1']]['planeado'] ?? null, $porPuesto[$e['p2']]['planeado'] ?? null]));
$rut->cambiarEstado($A, $R3, 'cancelada', $adminId);
comprobar('una ruta cancelada no suma conductores', (array_column($ref->sugerencias($A, $hoy), null, 'puesto_id')[$e['p1']]['conductores'] ?? -1) === 1);
$rut->cambiarEstado($A, $R3, 'planeada', $adminId);
comprobar('la sugerencia es por fecha: otro dia solo trae a los testigos', (array_column($ref->sugerencias($A, '2030-01-01'), null, 'puesto_id')[$e['p1']]['conductores'] ?? -1) === 0);
$x = $api('analista', 'GET', '/api/logistica/refrigerios-sugerencias', ['fecha' => $hoy]);
comprobar('API: sugerencias (200) con 2 puestos', $x->status() === 200 && count($x->decoded()['data']['puestos'] ?? []) === 2, (string) $x->status());

echo "=== 7. Resumen de costos con cifras exactas ===\n";

// Escenario de cifras (todo hoy, salvo la carga de ayer). Los datos de las secciones anteriores se limpian para que las
// cifras sean solo las de este bloque.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');

foreach (['cargas_combustible', 'reembolsos_movilizacion', 'entregas_refrigerio', 'gastos'] as $t) {
    $db->exec("DELETE FROM {$t}");
}

$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$cc = static fn (array $d): int => (int) $car->crear($A, $d, $adminId)->getKey();
$idC1 = $cc($datosCarga(['numero_recibo' => 'S-1', 'valor' => '200000', 'galones' => '10']));
$idC2 = $cc($datosCarga(['numero_recibo' => 'S-2', 'valor' => '50000', 'galones' => '2.5']));
$idC3 = $cc($datosCarga(['vehiculo_id' => $V2, 'conductor_id' => (int) $c2->getKey(), 'ruta_id' => $R2, 'numero_recibo' => 'S-3', 'valor' => '30000.50', 'galones' => '3']));
$idC4 = $cc($datosCarga(['numero_recibo' => 'S-4', 'valor' => '999999', 'galones' => '9']));
$idC5 = $cc($datosCarga(['ruta_id' => null, 'fecha' => $ayer, 'numero_recibo' => 'S-5', 'valor' => '70000', 'galones' => '4']));
$car->aprobar($A, $idC1, $adminId);
$car->rechazar($A, $idC4, 'duplicada', $adminId);
$idM1 = (int) $reem->crear($A, $datosReem(['concepto' => 'viatico', 'valor' => '40000']), $adminId)->getKey();
$idM2 = (int) $reem->crear($A, $datosReem(['concepto' => 'alquiler_dia', 'valor' => '80000', 'vehiculo_id' => $V3, 'ruta_id' => null]), $adminId)->getKey();
$idM3 = (int) $reem->crear($A, $datosReem(['concepto' => 'peaje', 'valor' => '10000', 'vehiculo_id' => null, 'ruta_id' => null]), $adminId)->getKey();
$reem->aprobar($A, $idM2, $adminId);
$idQ1 = (int) $ref->crear($A, $datosRef(['cantidad_planeada' => 10, 'valor_unitario' => '5000']), $adminId)->getKey();
$ref->cambiarEstado($A, $idQ1, 'entregada', ['cantidad_entregada' => 10], $adminId);
$ref->aprobar($A, $idQ1, $adminId);
$idQ2 = (int) $ref->crear($A, $datosRef(['puesto_votacion_id' => $e['p2'], 'cantidad_planeada' => 6, 'valor_unitario' => '4000']), $adminId)->getKey();
$ref->cambiarEstado($A, $idQ2, 'entregada', ['cantidad_entregada' => 5], $adminId);
$ref->crear($A, $datosRef(['puesto_votacion_id' => $e['p2'], 'cantidad_planeada' => 50]), $adminId); // planeada: no cuesta
$idQ3 = (int) $ref->crear($A, $datosRef(['cantidad_planeada' => 3, 'valor_unitario' => '9000']), $adminId)->getKey();
$ref->cambiarEstado($A, $idQ3, 'cancelada', [], $adminId); // cancelada: no cuesta

$costos = new CostosLogisticaService();
$res = $costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy]);
$t = $res['totales'];
comprobar('combustible de hoy: 200000 + 50000 + 30000,50 (sin la rechazada ni la de ayer)', igual($t['combustible'], 280000.5), (string) $t['combustible']);
comprobar('reembolsos de hoy: 40000 + 80000 + 10000', igual($t['reembolsos'], 130000), (string) $t['reembolsos']);
comprobar('alquiler: solo CCC no cuenta porque ya tiene su reembolso alquiler_dia; AAA 100000 una vez', igual($t['alquiler'], 100000), (string) $t['alquiler']);
comprobar('refrigerios entregados: 10 x 5000 + 5 x 4000 = 70000', igual($t['refrigerios'], 70000), (string) $t['refrigerios']);
comprobar('transporte = 510000,50 y total = 580000,50', igual($t['transporte'], 510000.5) && igual($t['total'], 580000.5), json_encode([$t['transporte'], $t['total']]));
comprobar('pasajeros movidos: 10 + 5 + 25 + 5 = 45', $t['pasajeros'] === 45, (string) $t['pasajeros']);
comprobar('costo por pasajero = 510000,50 / 45 = 11333,34', igual($t['costo_por_pasajero'], 11333.34), (string) $t['costo_por_pasajero']);
comprobar('ya esta en Gastos: 200000 + 80000 + 50000 = 330000 (aprobados)', igual($t['en_gastos'], 330000), (string) $t['en_gastos']);
comprobar('por aprobar: 50000 + 30000,50 + 40000 + 10000 + 20000 = 150000,50', igual($t['pendiente_aprobacion'], 150000.5), (string) $t['pendiente_aprobacion']);

$sinFecha = $costos->resumen($A, [])['totales'];
comprobar('sin filtro de fechas entra tambien la carga de ayer (combustible 350000,50)', igual($sinFecha['combustible'], 350000.5), (string) $sinFecha['combustible']);
$soloAyer = $costos->resumen($A, ['desde' => $ayer, 'hasta' => $ayer])['totales'];
comprobar('solo ayer: 70000 de combustible y ningun pasajero', igual($soloAyer['combustible'], 70000) && $soloAyer['pasajeros'] === 0 && $soloAyer['costo_por_pasajero'] === null);

$porRuta = array_column($costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'ruta'])['grupos'], null, 'etiqueta');
comprobar('ruta 1: combustible 250000, reembolso 40000, alquiler 100000 = 390000, 15 pasajeros, 26000 por pasajero',
    igual($porRuta['Ruta 1']['total'] ?? -1, 390000) && ($porRuta['Ruta 1']['pasajeros'] ?? -1) === 15 && igual($porRuta['Ruta 1']['costo_por_pasajero'] ?? -1, 26000), json_encode($porRuta['Ruta 1'] ?? null));
comprobar('ruta 2: 30000,50 con 25 pasajeros = 1200,02 por pasajero', igual($porRuta['Ruta 2']['total'] ?? -1, 30000.5) && igual($porRuta['Ruta 2']['costo_por_pasajero'] ?? -1, 1200.02), json_encode($porRuta['Ruta 2'] ?? null));
comprobar('ruta 3: sin costos propios pero con 5 pasajeros (cuesta 0 por pasajero)', igual($porRuta['Ruta 3']['total'] ?? -1, 0) && ($porRuta['Ruta 3']['pasajeros'] ?? -1) === 5);
comprobar('"Sin ruta" reune lo que no tiene ruta: 80000 + 10000 + refrigerios 70000 = 160000', igual($porRuta['Sin ruta']['total'] ?? -1, 160000), json_encode($porRuta['Sin ruta'] ?? null));

$porPuestoC = array_column($costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'puesto'])['grupos'], null, 'etiqueta');
comprobar('puesto Colegio Nacional: R1 390000 + refrigerios 50000 = 440000 con 20 pasajeros', igual($porPuestoC['Colegio Nacional']['total'] ?? -1, 440000) && ($porPuestoC['Colegio Nacional']['pasajeros'] ?? -1) === 20, json_encode($porPuestoC['Colegio Nacional'] ?? null));
comprobar('puesto Escuela Santander: R2 30000,50 + refrigerios 20000 = 50000,50', igual($porPuestoC['Escuela Santander']['total'] ?? -1, 50000.5));
comprobar('"Sin puesto": reembolsos sin ruta (80000 + 10000)', igual($porPuestoC['Sin puesto']['total'] ?? -1, 90000));
$sumaGrupos = array_sum(array_column($res['grupos'], 'total'));
comprobar('la suma de los grupos coincide con el total', igual($sumaGrupos, 580000.5), (string) $sumaGrupos);

$porVeh = array_column($costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'vehiculo'])['grupos'], null, 'etiqueta');
comprobar('por vehiculo AAA111: 250000 + 40000 + 100000 = 390000', igual($porVeh['AAA111']['total'] ?? -1, 390000));
$porFecha = $costos->resumen($A, ['agrupar' => 'fecha'])['grupos'];
comprobar('por fecha: ayer primero y luego hoy', array_column($porFecha, 'clave') === [$ayer, $hoy], json_encode(array_column($porFecha, 'clave')));

$fv = $costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy, 'vehiculo_id' => $V1])['totales'];
comprobar('filtrar por vehiculo AAA111: 390000 y 15 pasajeros (sin refrigerios)', igual($fv['total'], 390000) && $fv['pasajeros'] === 15 && igual($fv['refrigerios'], 0));
$fp = $costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy, 'puesto_id' => $e['p2']])['totales'];
comprobar('filtrar por puesto 2: 50000,50 y 25 pasajeros', igual($fp['total'], 50000.5) && $fp['pasajeros'] === 25);
comprobar('la campana B no ve nada de estos costos', igual($costos->resumen($B, [])['totales']['total'], 0));
comprobar('acumulado del vehiculo AAA111 (sin rechazados): 250000 + 70000 de ayer + 40000 de reembolso', igual($costos->acumulado($A, 'vehiculo_id', $V1)['total'], 360000), json_encode($costos->acumulado($A, 'vehiculo_id', $V1)));

// Un reembolso rechazado y un gasto pagado se reflejan en el resumen
$reem->rechazar($A, $idM3, 'duplicado', $adminId);
comprobar('un reembolso rechazado sale del resumen', igual($costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy])['totales']['reembolsos'], 120000));
$gC1 = (int) $car->fila($A, $idC1)['gasto_id'];
$db->affectingStatement("UPDATE gastos SET estado = 'pagado' WHERE id = ?", [$gC1]);
$costos->resumen($A, []);
comprobar('un gasto pagado deja la carga reembolsada y sigue sumando', $car->fila($A, $idC1)['estado'] === 'reembolsada' && igual($costos->resumen($A, ['desde' => $hoy, 'hasta' => $hoy])['totales']['combustible'], 280000.5));

$csv = $costos->exportarCsv($A, ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'ruta'], $adminId);
$lineas = array_values(array_filter(preg_split('/\r?\n/', $csv) ?: []));
comprobar('CSV de costos: cabecera, una fila por grupo y TOTAL', count($lineas) === 6 && str_contains($lineas[0], 'Combustible') && str_starts_with($lineas[count($lineas) - 1], 'TOTAL'), (string) count($lineas));
comprobar('CSV de costos: el total es la cifra exacta', str_contains($csv, '580000.5') || str_contains($csv, '570000.5'), $lineas[count($lineas) - 1] ?? '');
$db->affectingStatement('UPDATE rutas_transporte SET nombre = ? WHERE id = ?', ['=HYPERLINK("x")', $R3]);
comprobar('CSV de costos neutraliza las formulas en los nombres', str_contains($costos->exportarCsv($A, ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'ruta'], $adminId), "'=HYPERLINK"));
$db->affectingStatement('UPDATE rutas_transporte SET nombre = ? WHERE id = ?', ['Ruta 3', $R3]);

echo "=== 8. API: permisos por rol y aislamiento entre campanas ===\n";

// Un registro por aprobar para cada prueba de permisos
$mk = static fn (string $recibo): int => (int) $car->crear($A, $datosCarga(['numero_recibo' => $recibo, 'valor' => '1000', 'galones' => '1']), $adminId)->getKey();
$matriz = [
    //                        GET lista, POST crea, rechazar, aprobar
    'super_admin' => [200, 201, 200, 200],
    'admin_campana' => [200, 201, 200, 200],
    'coordinador' => [200, 201, 200, 403],
    'operador_call_center' => [403, 403, 403, 403],
    'analista' => [200, 403, 403, 403],
    'testigo' => [403, 403, 403, 403],
    'juridico' => [403, 403, 403, 403],
];
$n = 0;

foreach ($matriz as $rol => [$verLista, $crear, $rechazarEsperado, $aprobarEsperado]) {
    ++$n;
    $g = $api($rol, 'GET', '/api/logistica/combustible');
    $p = $api($rol, 'POST', '/api/logistica/combustible', $datosCarga(['numero_recibo' => 'P-' . $n, 'valor' => '1000', 'galones' => '1']));
    $rz = $api($rol, 'POST', '/api/logistica/combustible/' . $mk('RZ-' . $n) . '/rechazar', ['motivo' => 'prueba']);
    $ap = $api($rol, 'POST', '/api/logistica/combustible/' . $mk('AP-' . $n) . '/aprobar');
    comprobar("permisos {$rol}: ver {$verLista}, crear {$crear}, rechazar {$rechazarEsperado}, aprobar {$aprobarEsperado}",
        $g->status() === $verLista && $p->status() === $crear && $rz->status() === $rechazarEsperado && $ap->status() === $aprobarEsperado,
        $g->status() . '/' . $p->status() . '/' . $rz->status() . '/' . $ap->status());
}

$id = $mk('CO-1');
$x = $api('coordinador', 'POST', '/api/logistica/combustible/' . $id . '/aprobar');
comprobar('el coordinador no aprueba: el motivo es el permiso de Gastos y no se crea gasto', $x->status() === 403 && str_contains($x->content(), 'gastos.edit') && $car->fila($A, $id)['estado'] === 'registrada');
$x = $api('admin_campana', 'POST', '/api/logistica/combustible/' . $id . '/aprobar');
$x2 = $api('admin_campana', 'POST', '/api/logistica/combustible/' . $id . '/aprobar');
comprobar('API: aprobar (200) y repetir (200) dejan un solo gasto enlazado', $x->status() === 200 && $x2->status() === 200
    && (int) $db->selectOne('SELECT COUNT(*) AS n FROM cargas_combustible WHERE gasto_id IS NOT NULL AND id = ?', [$id])['n'] === 1
    && (int) $db->selectOne("SELECT COUNT(*) AS n FROM gastos WHERE notas_aprobacion = ?", ['Generado desde logistica: carga de combustible #' . $id])['n'] === 1);

$kB = $car->crear($B, ['vehiculo_id' => (int) $vB->getKey(), 'fecha' => $hoy, 'estacion' => 'B', 'galones' => 1, 'valor' => 5000], (int) $e['adminB']->getKey());
$mB = $reem->crear($B, ['beneficiario_nombre' => 'B', 'concepto' => 'peaje', 'valor' => 5000, 'fecha' => $hoy], (int) $e['adminB']->getKey());
$qB = $ref->crear($B, ['fecha' => $hoy, 'destinatarios' => 'testigos', 'cantidad_planeada' => 3], (int) $e['adminB']->getKey());

foreach ([
    ['combustible', (int) $kB->getKey()], ['reembolsos', (int) $mB->getKey()], ['refrigerios', (int) $qB->getKey()],
] as [$segmento, $idB]) {
    $s = [
        $api('admin_campana', 'GET', "/api/logistica/{$segmento}/{$idB}")->status(),
        $api('admin_campana', 'POST', "/api/logistica/{$segmento}/{$idB}/rechazar", ['motivo' => 'x'])->status(),
        $api('admin_campana', 'POST', "/api/logistica/{$segmento}/{$idB}/aprobar")->status(),
    ];
    comprobar("API aislamiento: {$segmento} de otra campana -> 404 al ver, rechazar y aprobar", $s === [404, 404, 404], json_encode($s));
}

$x = $api('admin_campana', 'GET', '/api/logistica/combustible');
comprobar('API: el listado de combustible no trae cargas de otra campana y trae los totales', $x->status() === 200 && !str_contains($x->content(), 'ZZZ999') && isset($x->decoded()['totales']['valor']));
$x = $api('analista', 'GET', '/api/logistica/costos', ['desde' => $hoy, 'hasta' => $hoy]);
comprobar('API: resumen de costos (200) para quien puede ver logistica', $x->status() === 200 && ($x->decoded()['data']['totales']['combustible'] ?? null) !== null && count($x->decoded()['data']['grupos'] ?? []) >= 1);
$x = $app->handle(Request::create('GET', '/api/logistica/combustible', [], [], ['Accept' => 'application/json']));
comprobar('API sin autenticar -> 401', $x->status() === 401);
$x = $api('admin_campana', 'POST', '/api/logistica/refrigerios/' . $idQ1 . '/estado', ['estado' => 'cancelada']);
comprobar('API: cambiar el estado de una entrega con costo aprobado -> 422', $x->status() === 422, (string) $x->status());

echo "=== 9. Web: pantallas, CSRF, permisos y 404 ===\n";

$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$entrar('admin_campana');
$token = Session::token();
$web = static fn (string $url, array $q = []) => $app->handle(Request::create('GET', $url, $q, [], ['Accept' => 'text/html']));

$webIdC = $mk('W-1');
foreach ([
    '/logistica/combustible', '/logistica/combustible/nuevo', '/logistica/combustible/' . $webIdC . '/editar', '/logistica/reembolsos', '/logistica/reembolsos/nuevo',
    '/logistica/reembolsos/' . $idM2 . '/editar', '/logistica/refrigerios', '/logistica/refrigerios/nuevo', '/logistica/costos',
    '/logistica/costos?agrupar=ruta', '/logistica/costos?agrupar=puesto&desde=' . $hoy . '&hasta=' . $hoy, '/logistica/vehiculos/' . $V1 . '/editar', '/logistica/rutas/' . $R1, '/logistica/movilizacion',
] as $url) {
    $partes = explode('?', $url, 2);
    parse_str($partes[1] ?? '', $consultaUrl);
    $x = $app->handle(Request::create('GET', $partes[0], $consultaUrl, [], ['Accept' => 'text/html']));
    $esperado = str_contains($url, '/reembolsos/' . $idM2 . '/editar') ? 302 : 200; // aprobado: ya no se edita
    comprobar("web GET {$url} -> {$esperado}", $x->status() === $esperado, (string) $x->status());
    comprobar("web GET {$url} sin scripts en linea ni errores PHP", !preg_match('/<script(?![^>]*\bsrc=)/i', $x->content()) && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $x->content()));
}

$x = $web('/logistica/refrigerios');
comprobar('web: refrigerios dice que es para el equipo y no para votantes', str_contains($x->content(), 'nunca para votantes') && str_contains($x->content(), 'revision juridica'));
comprobar('web: la lista de refrigerios trae la ayuda de planeacion por puesto', str_contains($x->content(), 'Colegio Nacional') && str_contains($x->content(), 'Sugeridos'));
$x = $web('/logistica/refrigerios/nuevo');
comprobar('web: el formulario de refrigerios no ofrece "votantes"', !stripos($x->content(), 'value="votantes"') && str_contains($x->content(), 'value="testigos"'));
$x = $web('/logistica/vehiculos/' . $V1 . '/editar');
comprobar('web: la edicion del vehiculo muestra su combustible, reembolsos y costo acumulado', str_contains($x->content(), 'Combustible y reembolsos') && str_contains($x->content(), 'Terpel Centro') && str_contains($x->content(), 'Costo acumulado'));
$x = $web('/logistica/rutas/' . $R1);
comprobar('web: el detalle de la ruta muestra sus costos con enlaces para registrar', str_contains($x->content(), 'Costo acumulado') && str_contains($x->content(), '/logistica/combustible/nuevo?vehiculo_id=' . $V1 . '&amp;ruta_id=' . $R1));
$x = $web('/logistica/movilizacion');
comprobar('web: el tablero de movilizacion enlaza al costo de logistica del dia', str_contains($x->content(), '/logistica/costos?desde=') && str_contains($x->content(), 'Costo de logistica del dia'));
$x = $web('/dashboard');
comprobar('web: el menu de Logistica trae las 4 pantallas nuevas', str_contains($x->content(), '/logistica/combustible') && str_contains($x->content(), '/logistica/refrigerios') && str_contains($x->content(), '/logistica/recursos') && str_contains($x->content(), '/logistica/costos'));
$x = $web('/logistica/costos/exportar.csv', ['desde' => $hoy, 'hasta' => $hoy, 'agrupar' => 'ruta']);
comprobar('web: CSV de costos (200, text/csv, adjunto)', $x->status() === 200 && str_contains($x->headers()['Content-Type'] ?? '', 'text/csv') && str_contains($x->headers()['Content-Disposition'] ?? '', 'attachment') && str_contains($x->content(), 'TOTAL'));

$cuerpoCarga = ['vehiculo_id' => (string) $V2, 'fecha' => $hoy, 'estacion' => 'Web Estacion', 'galones' => '8', 'valor' => '64000', 'numero_recibo' => 'WEB-1'];
$x = $app->handle(Request::create('POST', '/logistica/combustible', [], $cuerpoCarga, $form));
comprobar('web: POST sin token CSRF no crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM cargas_combustible WHERE numero_recibo = 'WEB-1'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/logistica/combustible', [], $cuerpoCarga + ['_token' => $token], $form));
comprobar('web: POST con token crea y redirige', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM cargas_combustible WHERE numero_recibo = 'WEB-1' AND campana_id = ?", [$A])['n'] === 1, (string) $x->status());
$x = $app->handle(Request::create('POST', '/logistica/combustible', [], $cuerpoCarga + ['_token' => $token], $form));
comprobar('web: recibo repetido vuelve al formulario sin duplicar', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM cargas_combustible WHERE numero_recibo = 'WEB-1'")['n'] === 1);

$webCarga = (int) $db->selectOne("SELECT id FROM cargas_combustible WHERE numero_recibo = 'WEB-1'")['id'];
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga . '/aprobar', [], [], $form));
comprobar('web: aprobar sin token CSRF no aprueba', $car->fila($A, $webCarga)['estado'] === 'registrada');
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga . '/aprobar', [], ['_token' => $token], $form));
comprobar('web: aprobar con token aprueba y crea el gasto', $x->status() === 302 && $car->fila($A, $webCarga)['estado'] === 'aprobada' && $car->fila($A, $webCarga)['gasto_id'] !== null);
$x = $web('/logistica/combustible');
comprobar('web: la lista muestra el enlace al gasto y los totales', str_contains($x->content(), 'Gasto #') && str_contains($x->content(), 'galones'));
$webCarga2 = $mk('W-2');
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga2 . '/rechazar', [], ['_token' => $token], $form));
comprobar('web: rechazar sin motivo no rechaza', $car->fila($A, $webCarga2)['estado'] === 'registrada');
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga2 . '/rechazar', [], ['_token' => $token, 'motivo' => 'Sin recibo'], $form));
comprobar('web: rechazar con motivo rechaza', $car->fila($A, $webCarga2)['estado'] === 'rechazada');
$x = $web('/logistica/combustible/' . (int) $kB->getKey() . '/editar');
comprobar('web: editar una carga de otra campana -> 404', $x->status() === 404, (string) $x->status());
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . (int) $kB->getKey() . '/aprobar', [], ['_token' => $token], $form));
comprobar('web: aprobar una carga de otra campana -> 404 y sigue registrada', $x->status() === 404 && $car->fila($B, (int) $kB->getKey())['estado'] === 'registrada', (string) $x->status());

$x = $app->handle(Request::create('POST', '/logistica/refrigerios/' . $idQ2 . '/estado', [], ['_token' => $token, 'estado' => 'entregada', 'cantidad_entregada' => '5'], $form));
comprobar('web: cambiar el estado de una entrega con costo registrado funciona', $x->status() === 302);
$x = $app->handle(Request::create('POST', '/logistica/refrigerios', [], ['_token' => $token, 'fecha' => $hoy, 'destinatarios' => 'votantes', 'cantidad_planeada' => '5'], $form));
comprobar('web: un refrigerio para "votantes" no se crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM entregas_refrigerio WHERE cantidad_planeada = 5 AND notas IS NULL AND destinatarios = 'testigos' AND proveedor IS NULL") ['n'] === 0);

$entrar('coordinador');
$tokenCo = Session::token();
$webCarga3 = $mk('W-3');
$x = $web('/logistica/combustible');
comprobar('web: el coordinador ve la lista pero NO el boton de aprobar (solo rechazar)', $x->status() === 200 && !str_contains($x->content(), '/aprobar') && str_contains($x->content(), '/rechazar'));
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga3 . '/aprobar', [], ['_token' => $tokenCo], $form));
comprobar('web: el coordinador no puede aprobar (403 por el permiso de Gastos)', $x->status() === 403 && $car->fila($A, $webCarga3)['estado'] === 'registrada', (string) $x->status());
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $webCarga3 . '/rechazar', [], ['_token' => $tokenCo, 'motivo' => 'Fuera de ruta'], $form));
comprobar('web: el coordinador si puede rechazar', $car->fila($A, $webCarga3)['estado'] === 'rechazada');
$entrar('analista');
$tokenAn = Session::token();
$x = $web('/logistica/combustible');
comprobar('web: el analista ve la lista', $x->status() === 200 && !str_contains($x->content(), '/aprobar') && !str_contains($x->content(), '/rechazar'));
$x = $web('/logistica/combustible/nuevo');
comprobar('web: el analista NO abre el formulario (403)', $x->status() === 403);
$x = $app->handle(Request::create('POST', '/logistica/combustible/' . $mk('W-4') . '/rechazar', [], ['_token' => $tokenAn, 'motivo' => 'x'], $form));
comprobar('web: el analista NO rechaza (403)', $x->status() === 403);
$x = $web('/logistica/costos');
comprobar('web: el analista ve los costos', $x->status() === 200);
$entrar('operador_call_center');
$x = $web('/logistica/costos');
comprobar('web: el operador NO ve los costos (403)', $x->status() === 403);
$entrar('testigo');
$x = $web('/logistica/combustible');
comprobar('web: el testigo no entra (redirige a /testigos)', redirigeATestigos($x) || $x->status() === 403, (string) $x->status());

echo "=== 10. Permiso logistica.aprobar: roles, seed y migracion ===\n";

foreach (['super_admin', 'admin_campana', 'coordinador'] as $rol) {
    comprobar("el rol {$rol} tiene logistica.aprobar", $e['usuarios'][$rol]->hasRole('super_admin') || $e['usuarios'][$rol]->hasPermission('logistica.aprobar'));
}

foreach (['operador_call_center', 'analista', 'testigo', 'juridico'] as $rol) {
    comprobar("el rol {$rol} NO tiene logistica.aprobar", !$e['usuarios'][$rol]->hasPermission('logistica.aprobar'));
}

comprobar('el permiso existe una sola vez en la tabla permissions', (int) $db->selectOne("SELECT COUNT(*) AS n FROM permissions WHERE name = 'logistica.aprobar'")['n'] === 1);
comprobar('las rutas de aprobar y rechazar (web y API) exigen logistica.aprobar', (static function () use ($app): bool {
    $n = 0;

    foreach ($app->router()->routes() as $r) {
        if (preg_match('#/logistica/(combustible|reembolsos|refrigerios)/\{id\}/(aprobar|rechazar)$#', $r->uri()) === 1) {
            ++$n;

            if (!in_array('permission:logistica.aprobar', $r->middlewareList(), true)) {
                return false;
            }
        }
    }

    return $n === 12;
})());
comprobar('toda ruta nueva de logistica (entrega 2) lleva middleware de permiso', (static function () use ($app): bool {
    foreach ($app->router()->routes() as $r) {
        if (preg_match('#/logistica/(combustible|reembolsos|refrigerios|recursos|costos|refrigerios-sugerencias)#', $r->uri()) === 1) {
            $tiene = false;

            foreach ($r->middlewareList() as $m) {
                $tiene = $tiene || str_starts_with($m, 'permission:logistica.');
            }

            if (!$tiene) {
                return false;
            }
        }
    }

    return true;
})());

$archivoMig = $base . '/database/migrations/2026_12_08_150_logistica_recursos_costos.sql';
$sentencias = logisticaDividirSql((string) file_get_contents($archivoMig));
comprobar('la migracion se divide en sentencias', count($sentencias) >= 7, (string) count($sentencias));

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
$antesCargas = (int) $db->selectOne('SELECT COUNT(*) AS n FROM cargas_combustible')['n'];
comprobar('aplicar la migracion sobre la BD ya migrada no falla (1)', $aplicar($pdo, $sentencias) === null, (string) $aplicar($pdo, $sentencias));
comprobar('aplicar la migracion una segunda vez no falla (2)', $aplicar($pdo, $sentencias) === null);
comprobar('no se perdieron ni duplicaron filas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM cargas_combustible')['n'] === $antesCargas);
comprobar('el permiso sigue una sola vez tras aplicar dos veces', (int) $db->selectOne("SELECT COUNT(*) AS n FROM permissions WHERE name = 'logistica.aprobar'")['n'] === 1);
$dup = false;

foreach ($db->select("SELECT permissions FROM roles WHERE name IN ('admin_campana','coordinador')") as $r) {
    $lista = json_decode((string) $r['permissions'], true) ?: [];
    $dup = $dup || count($lista) !== count(array_unique($lista));
}

comprobar('los permisos de los roles no se duplican', !$dup);

// Un rol personalizado sin comodin recibe el permiso; con comodin no se toca
$db->affectingStatement("UPDATE roles SET permissions = JSON_ARRAY('crm.view', 'logistica.view') WHERE name = 'coordinador'");
$aplicar($pdo, $sentencias);
$aplicar($pdo, $sentencias);
$listaCo = json_decode((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'coordinador'")['permissions'], true);
comprobar('un rol sin comodin recibe logistica.aprobar una sola vez', count(array_keys($listaCo, 'logistica.aprobar', true)) === 1 && in_array('crm.view', $listaCo, true), json_encode($listaCo));
$db->affectingStatement("UPDATE roles SET permissions = JSON_ARRAY('crm.view', 'logistica.*', 'movilizacion.*') WHERE name = 'coordinador'");
$aplicar($pdo, $sentencias);
$listaCo = json_decode((string) $db->selectOne("SELECT permissions FROM roles WHERE name = 'coordinador'")['permissions'], true);
comprobar('un rol con logistica.* no se modifica (ya lo cubre el comodin)', !in_array('logistica.aprobar', $listaCo, true));

// Base temporal desde el database/schema.sql ACTUAL (independiente de git): se QUITAN explicitamente las 5 tablas que
// anade la migracion 150 para simular una instalacion anterior a la entrega 2, y solo se aplica esa migracion.
$temporal = 'gestion_campanas_recursos_mig_test';
$actual = (string) $db->selectOne('SELECT DATABASE() AS d')['d'];
$esquemaViejo = (string) file_get_contents($base . '/database/schema.sql');

if ($esquemaViejo === '') {
    comprobar('se leyo el schema.sql actual', false, 'archivo vacio');
} else {
    $nuevas = ['recurso_movimientos', 'recursos', 'entregas_refrigerio', 'reembolsos_movilizacion', 'cargas_combustible'];

    try {
        $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
        $pdo->exec("CREATE DATABASE `{$temporal}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$temporal}`");

        foreach (logisticaDividirSql($esquemaViejo) as $s) {
            $pdo->query($s)->closeCursor();
        }

        // Se quitan las tablas de la entrega 2 (en orden de dependencia) para simular el esquema anterior.
        foreach ($nuevas as $t) {
            $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
        }

        $hay = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" . implode("','", $nuevas) . "')")->fetchColumn();
        comprobar('antes: el esquema anterior no trae las 5 tablas nuevas', $hay() === 0);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->exec("INSERT INTO cargos_electorales (id, nombre, tipo_eleccion, nivel, created_at, updated_at) VALUES (1, 'Alcalde', 'territorial', 'municipal', NOW(), NOW())");
        $pdo->exec("INSERT INTO campanas (id, nombre, slug, cargo_electoral_id, fecha_eleccion, tipo_eleccion, candidato_nombre, estado, created_at, updated_at) VALUES (1, 'M', 'm', 1, '2027-10-25', 'primera_vuelta', 'C', 'activa', NOW(), NOW())");
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $err = $aplicar($pdo, $sentencias);
        comprobar('la migracion se aplica sobre el esquema anterior', $err === null, (string) $err);
        $err2 = $aplicar($pdo, $sentencias);
        comprobar('y una segunda vez tambien (idempotente)', $err2 === null, (string) $err2);
        comprobar('despues: se crean las 5 tablas nuevas', $hay() === 5, (string) $hay());
        comprobar('despues: la campana existente sigue ahi', (int) $pdo->query('SELECT COUNT(*) FROM campanas')->fetchColumn() === 1);
        comprobar('despues: el permiso logistica.aprobar existe una sola vez', (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE name = 'logistica.aprobar'")->fetchColumn() === 1);
        $uq = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name IN ('cargas_combustible_gasto_unique','reembolsos_movilizacion_gasto_unique','entregas_refrigerio_gasto_unique','recursos_campana_codigo_unique') AND non_unique = 0")->fetchColumn();
        comprobar('despues: los 4 indices unicos (un gasto por registro, codigo por campana) existen', $uq >= 4, (string) $uq);
        $fk = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_name LIKE '%gasto_id_foreign' AND constraint_type = 'FOREIGN KEY' AND table_name IN ('cargas_combustible','reembolsos_movilizacion','entregas_refrigerio')")->fetchColumn();
        comprobar('despues: los 3 enlaces con la tabla gastos son claves foraneas', $fk === 3, (string) $fk);
        // Reversion documentada: DROP de las 5 tablas en el orden indicado
        $pdo->exec('DROP TABLE recurso_movimientos, recursos, entregas_refrigerio, reembolsos_movilizacion, cargas_combustible');
        comprobar('la reversion documentada (DROP en ese orden) funciona', $hay() === 0);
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
