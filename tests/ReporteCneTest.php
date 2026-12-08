<?php

declare(strict_types=1);

/**
 * Entrega 4, parte D: libro de ingresos y gastos para el CNE (/finanzas/reporte-cne).
 *
 * Totales exactos, pendientes de completar, archivo con hash SHA-256 registrado, marcado como reportado solo con
 * accion explicita (y reversible solo por super_admin), permisos, CSRF, y la migracion 160: idempotente y aplicable
 * sobre el esquema anterior (base temporal creada desde el database/schema.sql actual, sin git).
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Donante;
use App\Models\Role;
use App\Models\User;
use App\Services\Finanzas\LibroIngresosGastosService;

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

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['reportes_cne', 'donaciones', 'donantes', 'gastos', 'topes_legales', 'campana_user', 'campanas', 'cargos_electorales', 'personal_access_tokens', 'users'] as $t) {
    $db->affectingStatement("DELETE FROM {$t}");
}
$db->exec('TRUNCATE TABLE auditoria');
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$mk = static fn (string $n, string $s): Campana => Campana::create([
    'nombre' => $n, 'slug' => $s, 'cargo_electoral_id' => $cargo->getKey(), 'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C ' . $n, 'estado' => 'activa',
]);
$campana = $mk('Campana libro', 'libro');
$otra = $mk('Otra campana', 'otra');
$idC = (int) $campana->getKey();
$idO = (int) $otra->getKey();

$n = 0;
$usuario = static function (string $rol, string $correo, Campana $c) use (&$n): User {
    $r = Role::where('name', $rol)->first();
    $u = User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N', 'last_name' => $rol,
        'document_type' => 'CC', 'document_number' => (string) (7000000000 + (++$n)), 'role_id' => $r->getKey(), 'is_active' => true,
    ]);
    $u->campanas()->attach($c->getKey(), ['role_id' => $r->getKey(), 'is_active' => 1]);

    return $u;
};
$super = $usuario('super_admin', 'super@r.test', $campana);
$admin = $usuario('admin_campana', 'admin@r.test', $campana);
$coord = $usuario('coordinador', 'coord@r.test', $campana);
$adminOtra = $usuario('admin_campana', 'admin-otra@r.test', $otra);

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $u): void {
    $_SESSION = [];
    Session::login((int) $u->getKey(), (int) User::find($u->getKey())->getAttribute('sesion_version'));
};
$ver = static function (User $u, string $ruta, array $query = []) use ($app, $entrar, $html): Response {
    $entrar($u);

    return $app->handle(Request::create('GET', $ruta, $query, [], $html));
};
$enviar = static function (User $u, string $ruta, array $campos = [], bool $sinToken = false) use ($app, $entrar, $form): Response {
    $entrar($u);
    $sinToken || $campos['_token'] = Session::token();

    return $app->handle(Request::create('POST', $ruta, [], $campos, $form));
};
$auditoria = static fn (string $a): array => $db->select('SELECT * FROM `auditoria` WHERE `accion` = ? ORDER BY `id`', [$a]);
$cuenta = static fn (string $sql, array $p = []): int => (int) $db->selectOne($sql, $p)['n'];

// ---------------------------------------------------------------------
// Datos del libro (periodo 2027-03-01 a 2027-03-31)
// ---------------------------------------------------------------------
$donanteCompleto = Donante::create(['campana_id' => $idC, 'tipo' => 'persona_natural', 'documento' => '1010', 'tipo_documento' => 'CC', 'nombres' => 'Ana', 'apellidos' => 'Completa']);
$donanteJuridico = Donante::create(['campana_id' => $idC, 'tipo' => 'persona_juridica', 'nit' => '900123456', 'razon_social' => 'Empresa SAS']);
$donanteSinDoc = Donante::create(['campana_id' => $idC, 'tipo' => 'persona_natural', 'nombres' => 'Sin', 'apellidos' => 'Documento']);

$donacion = static function (Donante $d, string $estado, float $monto, string $fecha, string $tipo, ?string $comprobante, string $moneda = 'COP') use ($db, $admin, $idC): int {
    $db->insert(
        'INSERT INTO `donaciones` (`campana_id`,`donante_id`,`registrado_por_id`,`monto`,`moneda`,`tipo`,`fecha_donacion`,`fecha_registro`,`numero_comprobante`,`estado`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())',
        [$idC, $d->getKey(), $admin->getKey(), $monto, $moneda, $tipo, $fecha, $fecha, $comprobante, $estado]
    );

    return (int) $db->selectOne('SELECT MAX(`id`) AS i FROM `donaciones`')['i'];
};
$gasto = static function (string $estado, float $monto, string $fecha, string $categoria, ?string $proveedor, ?string $nit, ?string $factura, ?string $pago, string $moneda = 'COP') use ($db, $admin, $idC): int {
    $db->insert(
        'INSERT INTO `gastos` (`campana_id`,`responsable_id`,`monto`,`moneda`,`fecha_gasto`,`fecha_registro`,`categoria`,`descripcion`,`proveedor`,`nit_proveedor`,`numero_factura`,`metodo_pago`,`estado`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())',
        [$idC, $admin->getKey(), $monto, $moneda, $fecha, $fecha, $categoria, 'Descripcion ' . $categoria, $proveedor, $nit, $factura, $pago, $estado]
    );

    return (int) $db->selectOne('SELECT MAX(`id`) AS i FROM `gastos`')['i'];
};

$d1 = $donacion($donanteCompleto, 'confirmada', 100000, '2027-03-05', 'transferencia', 'TR-1');
$d2 = $donacion($donanteJuridico, 'confirmada', 250000.50, '2027-03-10', 'cheque', 'CH-9');
$d3 = $donacion($donanteSinDoc, 'confirmada', 40000, '2027-03-12', 'efectivo', null);
$donacion($donanteCompleto, 'pendiente', 999999, '2027-03-15', 'transferencia', 'X');
$donacion($donanteCompleto, 'rechazada', 888888, '2027-03-16', 'transferencia', 'Y');
$donacion($donanteCompleto, 'confirmada', 777777, '2027-04-02', 'transferencia', 'Z');
$donacion($donanteCompleto, 'confirmada', 5000, '2027-03-20', 'transferencia', 'US', 'USD');

$g1 = $gasto('aprobado', 300000, '2027-03-02', 'eventos', 'Proveedor 1', '800111', 'F-1', 'transferencia');
$g2 = $gasto('pagado', 200000.25, '2027-03-03', 'eventos', 'Proveedor 2', '800222', 'F-2', 'cheque');
$g3 = $gasto('aprobado', 50000, '2027-03-04', 'publicidad', null, null, null, null);
$gasto('pendiente', 123456, '2027-03-05', 'logistica', 'P', '1', 'F', 'efectivo');
$gasto('rechazado', 654321, '2027-03-06', 'logistica', 'P', '1', 'F', 'efectivo');
$gasto('aprobado', 111111, '2027-05-01', 'eventos', 'P', '1', 'F', 'efectivo');
$gasto('aprobado', 9000, '2027-03-07', 'eventos', 'P', '1', 'F', 'efectivo', 'USD');

$ordenados = static function (array $ids): array {
    sort($ids);

    return $ids;
};
$servicio = new LibroIngresosGastosService();
$libro = $servicio->construir($idC, '2027-03-01', '2027-03-31');

echo "=== 1. Totales y subtotales exactos ===\n";

comprobar('ingresos: 100000 + 250000.50 + 40000 = 390000.50', $libro['totales']['ingresos'] === 390000.5 && $libro['totales']['cantidad_ingresos'] === 3, json_encode($libro['totales']));
comprobar('gastos: 300000 + 200000.25 + 50000 = 550000.25', $libro['totales']['gastos'] === 550000.25 && $libro['totales']['cantidad_gastos'] === 3);
comprobar('saldo = ingresos - gastos = -159999.75', $libro['totales']['saldo'] === -159999.75);
comprobar('subtotal por categoria: eventos 500000.25 (2) y publicidad 50000 (1)',
    $libro['subtotales_gastos']['eventos']['total'] === 500000.25 && $libro['subtotales_gastos']['eventos']['cantidad'] === 2 && $libro['subtotales_gastos']['publicidad']['total'] === 50000.0);
comprobar('subtotal de ingresos por forma de pago', $libro['subtotales_ingresos']['transferencia']['total'] === 100000.0 && $libro['subtotales_ingresos']['cheque']['total'] === 250000.5 && $libro['subtotales_ingresos']['efectivo']['total'] === 40000.0);
comprobar('pendientes, rechazados, otras monedas y fuera de periodo NO entran', $libro['excluidos']['gastos_pendientes'] === 1 && $libro['excluidos']['gastos_rechazados'] === 1
    && $libro['excluidos']['donaciones_pendientes'] === 1 && $libro['excluidos']['donaciones_rechazadas'] === 1 && $libro['excluidos']['otras_monedas'] === 2, json_encode($libro['excluidos']));
comprobar('los ids incluidos son exactamente los del periodo', $ordenados($libro['ids']['gastos']) === [$g1, $g2, $g3] && $ordenados($libro['ids']['donaciones']) === [$d1, $d2, $d3], json_encode($libro['ids']));
comprobar('un periodo sin movimientos da cero', $servicio->construir($idC, '2030-01-01', '2030-01-31')['totales']['saldo'] === 0.0);
comprobar('otra campana no ve nada de esta', $servicio->construir($idO, '2027-03-01', '2027-03-31')['totales']['ingresos'] === 0.0);

echo "=== 2. Pendientes de completar ===\n";

$porId = [];
foreach ($libro['pendientes_de_completar'] as $p) {
    $porId[$p['tipo'] . ':' . $p['id']] = $p['faltantes'];
}
comprobar('hay exactamente 2 pendientes (la donacion sin documento y el gasto sin datos)', count($porId) === 2, json_encode(array_keys($porId)));
comprobar('la donacion sin documento ni comprobante pide identificacion y soporte', isset($porId['ingreso:' . $d3]) && count($porId['ingreso:' . $d3]) === 2);
comprobar('el gasto sin proveedor pide proveedor, NIT, factura y forma de pago', isset($porId['gasto:' . $g3]) && count($porId['gasto:' . $g3]) === 4);
comprobar('los registros completos no aparecen', !isset($porId['ingreso:' . $d1]) && !isset($porId['gasto:' . $g1]));
comprobar('la correspondencia con el CNE viene VACIA (no se inventan codigos)', $libro['correspondencia_vacia'] === true
    && array_filter((array) Config::get('reporte_cne.correspondencia_gastos'), static fn ($v) => trim((string) $v) !== '') === []
    && array_filter((array) Config::get('reporte_cne.correspondencia_ingresos'), static fn ($v) => trim((string) $v) !== '') === []);

echo "=== 3. Permisos y CSRF ===\n";

$pedido = ['desde' => '2027-03-01', 'hasta' => '2027-03-31', 'tipo' => 'parcial', 'formato' => 'csv'];
comprobar('coordinador: 403 en la pantalla', $ver($coord, '/finanzas/reporte-cne')->status() === 403);
comprobar('admin: 200', $ver($admin, '/finanzas/reporte-cne')->status() === 200);
$rev = $enviar($coord, '/finanzas/reporte-cne', $pedido);
comprobar('coordinador no genera (403, sin filas)', $rev->status() === 403 && $cuenta('SELECT COUNT(*) AS n FROM `reportes_cne`') === 0);
$enviar($admin, '/finanzas/reporte-cne', $pedido, true);
comprobar('sin token CSRF no genera', $cuenta('SELECT COUNT(*) AS n FROM `reportes_cne`') === 0);
foreach ([['formato' => 'exe'], ['tipo' => 'inventado'], ['desde' => '2027-04-01', 'hasta' => '2027-03-01'], ['desde' => 'no-fecha']] as $malo) {
    $enviar($admin, '/finanzas/reporte-cne', $malo + $pedido);
}
comprobar('formato, tipo, periodo invertido y fecha invalida se rechazan', $cuenta('SELECT COUNT(*) AS n FROM `reportes_cne`') === 0);

echo "=== 4. Vista previa ===\n";

$prev = $ver($admin, '/finanzas/reporte-cne', ['desde' => '2027-03-01', 'hasta' => '2027-03-31']);
comprobar('la vista previa muestra los pendientes', $prev->status() === 200 && str_contains($prev->content(), 'Pendientes de completar antes de reportar (2)'));
comprobar('declara que NO es el formato oficial de Cuentas Claras', str_contains($prev->content(), 'Cuentas Claras'));
comprobar('no hay boton de marcar antes de generar', !str_contains($prev->content(), 'Marcar como reportados'));

echo "=== 5. Generar en CSV, Excel y PDF ===\n";

$generados = [];
foreach (['csv', 'xlsx', 'pdf'] as $f) {
    $r = $enviar($admin, '/finanzas/reporte-cne', ['formato' => $f] + $pedido);
    $fila = $db->selectOne('SELECT * FROM `reportes_cne` WHERE `formato` = ? ORDER BY `id` DESC LIMIT 1', [$f]);
    $generados[$f] = $fila;
    $ruta = $fila === null ? '' : $base . '/storage/' . $fila['archivo_ruta'];
    comprobar("{$f}: se genera, el archivo existe y su SHA-256 coincide con el registrado",
        $fila !== null && is_file($ruta) && hash_file('sha256', $ruta) === $fila['archivo_hash'] && strlen((string) $fila['archivo_hash']) === 64 && (int) $fila['archivo_bytes'] === filesize($ruta),
        $r->status() . ' ' . substr($r->content(), 0, 120));
    comprobar("{$f}: queda registrado con periodo, totales, usuario y sin marcar", $fila !== null && (int) $fila['generado_por_id'] === (int) $admin->getKey()
        && $fila['fecha_inicio_periodo'] === '2027-03-01' && (float) $fila['monto_total_donaciones'] === 390000.5 && (float) $fila['monto_total_gastos'] === 550000.25 && $fila['marcado_at'] === null);
}
comprobar('generar NO marca nada como reportado', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 0 && $cuenta('SELECT COUNT(*) AS n FROM `donaciones` WHERE `reportada_cne` = 1') === 0);
comprobar('queda auditada la generacion', count($auditoria('finanzas.libro_generado')) === 3);

$csv = (string) file_get_contents($base . '/storage/' . $generados['csv']['archivo_ruta']);
comprobar('el CSV trae los totales exactos y el aviso de que no es formato oficial', str_contains($csv, '390000.50') && str_contains($csv, '550000.25') && str_contains($csv, 'NO es el formato oficial'));
comprobar('el CSV sin la opcion no incluye la columna de codigo', !str_contains($csv, 'Codigo/concepto CNE'));
comprobar('el xlsx es un zip valido (PK)', str_starts_with((string) file_get_contents($base . '/storage/' . $generados['xlsx']['archivo_ruta']), 'PK'));
comprobar('el pdf es un PDF valido', str_starts_with((string) file_get_contents($base . '/storage/' . $generados['pdf']['archivo_ruta']), '%PDF'));

$enviar($admin, '/finanzas/reporte-cne', ['tipo' => 'final', 'incluir_codigo' => '1'] + $pedido);
$conCodigo = $db->selectOne("SELECT * FROM `reportes_cne` WHERE `tipo` = 'final' ORDER BY `id` DESC LIMIT 1");
$csvCodigo = (string) file_get_contents($base . '/storage/' . $conCodigo['archivo_ruta']);
comprobar('con la opcion, el CSV incluye la columna "por diligenciar"', str_contains($csvCodigo, 'Codigo/concepto CNE (por diligenciar)') && (int) $conCodigo['incluye_codigo_cne'] === 1);

echo "=== 6. Descarga ===\n";

$idCsv = (int) $generados['csv']['id'];
$entrar($admin);
$d = $app->handle(Request::create('GET', '/finanzas/reporte-cne/' . $idCsv . '/descargar', [], [], $html));
comprobar('el admin descarga su libro (200, attachment, mismo contenido)', $d->status() === 200 && str_contains((string) ($d->headers()['Content-Disposition'] ?? ''), 'attachment') && $d->content() === $csv);
comprobar('la descarga queda auditada', count($auditoria('finanzas.libro_descargado')) === 1);
$ajeno = $ver($adminOtra, '/finanzas/reporte-cne/' . $idCsv . '/descargar');
comprobar('el admin de OTRA campana no puede descargarlo', $ajeno->status() !== 200 && !str_contains($ajeno->content(), '390000.50'));
$ajenoLista = $ver($adminOtra, '/finanzas/reporte-cne');
comprobar('ni lo ve en su historial', !str_contains($ajenoLista->content(), (string) $generados['csv']['archivo_hash']));
comprobar('un coordinador no descarga (403)', $ver($coord, '/finanzas/reporte-cne/' . $idCsv . '/descargar')->status() === 403);

$rutaCsv = $base . '/storage/' . $generados['csv']['archivo_ruta'];
file_put_contents($rutaCsv, $csv . "\nmanipulado");
$d = $ver($admin, '/finanzas/reporte-cne/' . $idCsv . '/descargar');
comprobar('un archivo alterado no se entrega (hash distinto) y se audita', $d->status() !== 200 && count($auditoria('finanzas.libro_alterado')) === 1);
file_put_contents($rutaCsv, $csv);
comprobar('restaurado, vuelve a descargarse', $ver($admin, '/finanzas/reporte-cne/' . $idCsv . '/descargar')->status() === 200);

echo "=== 7. Marcar como reportados (accion explicita y separada) ===\n";

$lista = $ver($admin, '/finanzas/reporte-cne');
comprobar('el historial ofrece "Marcar como reportados los 6 registros de este reporte"', str_contains($lista->content(), 'Marcar como reportados los 6 registros de este reporte'));
comprobar('el boton exige confirmacion en el navegador', str_contains($lista->content(), 'data-confirmar'));
$r = $enviar($coord, '/finanzas/reporte-cne/' . $idCsv . '/marcar');
comprobar('un coordinador no marca (403)', $r->status() === 403 && $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 0);
$enviar($admin, '/finanzas/reporte-cne/' . $idCsv . '/marcar', [], true);
comprobar('sin token CSRF no marca', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 0);
$enviar($adminOtra, '/finanzas/reporte-cne/' . $idCsv . '/marcar');
comprobar('el admin de otra campana no marca libros ajenos', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 0);

$enviar($admin, '/finanzas/reporte-cne/' . $idCsv . '/marcar');
comprobar('marca exactamente los 3 gastos y las 3 donaciones del libro', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1 AND `reporte_cne_id` = ?', [$idCsv]) === 3
    && $cuenta('SELECT COUNT(*) AS n FROM `donaciones` WHERE `reportada_cne` = 1 AND `reporte_cne_id` = ?', [$idCsv]) === 3);
comprobar('NO toca los de fuera del periodo, pendientes, rechazados ni otra moneda', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 0') === 4
    && $cuenta('SELECT COUNT(*) AS n FROM `donaciones` WHERE `reportada_cne` = 0') === 4);
$fm = $db->selectOne('SELECT * FROM `gastos` WHERE `id` = ?', [$g1]);
comprobar('el gasto queda con numero de reporte LIBRO-id y fecha', $fm['numero_reporte_cne'] === 'LIBRO-' . $idCsv && $fm['fecha_reporte_cne'] !== null);
$rep = $db->selectOne('SELECT * FROM `reportes_cne` WHERE `id` = ?', [$idCsv]);
comprobar('el libro registra quien y cuando marco, y cuantos', $rep['marcado_at'] !== null && (int) $rep['marcado_por_id'] === (int) $admin->getKey() && (int) $rep['marcados_gastos'] === 3 && (int) $rep['marcados_donaciones'] === 3);
comprobar('queda auditado', count($auditoria('finanzas.libro_marcado_reportado')) === 1);
$enviar($admin, '/finanzas/reporte-cne/' . $idCsv . '/marcar');
comprobar('marcar dos veces el mismo libro no duplica nada', count($auditoria('finanzas.libro_marcado_reportado')) === 1);

$idXlsx = (int) $generados['xlsx']['id'];
$enviar($admin, '/finanzas/reporte-cne/' . $idXlsx . '/marcar');
comprobar('un segundo libro con los mismos registros no se los quita al primero', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reporte_cne_id` = ?', [$idXlsx]) === 0
    && $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reporte_cne_id` = ?', [$idCsv]) === 3);

echo "=== 8. Revertir la marca (solo super_admin) ===\n";

$enviar($admin, '/finanzas/reporte-cne/' . $idCsv . '/desmarcar', ['motivo' => 'Me equivoque de periodo']);
comprobar('el admin_campana NO puede revertir (403)', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 3);
$enviar($super, '/finanzas/reporte-cne/' . $idCsv . '/desmarcar', ['motivo' => '']);
comprobar('el super_admin necesita un motivo', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 3);
$enviar($super, '/finanzas/reporte-cne/' . $idCsv . '/desmarcar', ['motivo' => 'Periodo equivocado, se genera de nuevo'], true);
comprobar('sin token CSRF no revierte', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 3);
$enviar($super, '/finanzas/reporte-cne/' . $idCsv . '/desmarcar', ['motivo' => 'Periodo equivocado, se genera de nuevo']);
comprobar('el super_admin revierte: los registros quedan sin reportar y sin rastro de la marca',
    $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 0
    && $cuenta('SELECT COUNT(*) AS n FROM `donaciones` WHERE `reportada_cne` = 1') === 0
    && $db->selectOne('SELECT `numero_reporte_cne` AS x FROM `gastos` WHERE `id` = ?', [$g1])['x'] === null);
$rep = $db->selectOne('SELECT * FROM `reportes_cne` WHERE `id` = ?', [$idCsv]);
comprobar('el libro guarda quien, cuando y por que revirtio', $rep['desmarcado_at'] !== null && (int) $rep['desmarcado_por_id'] === (int) $super->getKey() && str_contains((string) $rep['desmarcado_motivo'], 'Periodo equivocado'));
$aud = $auditoria('finanzas.libro_desmarcado_reportado');
comprobar('queda auditado con el motivo', count($aud) === 1 && str_contains((string) $aud[0]['datos'], 'Periodo equivocado'));
$enviar($admin, '/finanzas/reporte-cne/' . $idCsv . '/marcar');
comprobar('despues de revertir, se puede volver a marcar', $cuenta('SELECT COUNT(*) AS n FROM `gastos` WHERE `reportado_cne` = 1') === 3);

// Limpieza de los archivos generados por esta prueba.
foreach ($db->select('SELECT `archivo_ruta` FROM `reportes_cne`') as $f) {
    $ruta = $base . '/storage/' . $f['archivo_ruta'];
    is_file($ruta) && unlink($ruta);
}

echo "=== 9. Migracion 160: idempotente y sobre el esquema anterior ===\n";

$cfg = (array) Config::get('database.connections.mysql');
$nombreTmp = 'gestion_campanas_admin_mig_test';
$pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['host'], (int) $cfg['port']), (string) $cfg['username'], (string) $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$dividir = static function (string $sql): array {
    $out = [];
    $act = '';
    $q = null;
    $len = strlen($sql);

    for ($i = 0; $i < $len; ++$i) {
        $c = $sql[$i];

        if ($q !== null) {
            $act .= $c;

            if ($c === '\\' && $q !== '`' && $i + 1 < $len) {
                $act .= $sql[++$i];
            } elseif ($c === $q) {
                $q = null;
            }

            continue;
        }

        if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
            $fin = strpos($sql, '*/', $i + 2);
            $i = $fin === false ? $len : $fin + 1;
            $act .= ' ';

            continue;
        }

        if (($c === '-' && ($sql[$i + 1] ?? '') === '-') || $c === '#') {
            $fin = strpos($sql, "\n", $i);
            $i = $fin === false ? $len : $fin;
            $act .= "\n";

            continue;
        }

        if ($c === '\'' || $c === '"' || $c === '`') {
            $q = $c;
            $act .= $c;

            continue;
        }

        if ($c === ';') {
            trim($act) !== '' && $out[] = trim($act);
            $act = '';

            continue;
        }

        $act .= $c;
    }

    trim($act) !== '' && $out[] = trim($act);

    return $out;
};
$correr = static function (PDO $pdo, string $archivo) use ($dividir): void {
    foreach ($dividir((string) file_get_contents($archivo)) as $s) {
        $pdo->query($s)->closeCursor();
    }
};

// Esquema de partida: el database/schema.sql ACTUAL (independiente de git); mas abajo se QUITA explicitamente lo que anade
// la migracion 160 (la reversion documentada en su cabecera) para simular una instalacion anterior.
$anterior = (string) file_get_contents($base . '/database/schema.sql');
$tieneGit = str_contains($anterior, 'CREATE TABLE');
comprobar('se leyo el schema.sql actual', $tieneGit);

if ($tieneGit) {
    $pdo->exec("DROP DATABASE IF EXISTS `{$nombreTmp}`");
    $pdo->exec("CREATE DATABASE `{$nombreTmp}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$nombreTmp}`");

    try {
        $tmpSchema = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'schema_anterior_' . getmypid() . '.sql';
        file_put_contents($tmpSchema, $anterior);
        $correr($pdo, $tmpSchema);
        unlink($tmpSchema);

        // Quitar lo que anade la migracion 160 (cada sentencia se ignora si esa parte ya no existe).
        foreach ([
            'ALTER TABLE `gastos` DROP FOREIGN KEY `gastos_reporte_cne_id_foreign`',
            'ALTER TABLE `gastos` DROP INDEX `gastos_reporte_cne_id_index`',
            'ALTER TABLE `gastos` DROP COLUMN `reporte_cne_id`',
            'ALTER TABLE `donaciones` DROP FOREIGN KEY `donaciones_reporte_cne_id_foreign`',
            'ALTER TABLE `donaciones` DROP INDEX `donaciones_reporte_cne_id_index`',
            'ALTER TABLE `donaciones` DROP COLUMN `reporte_cne_id`',
            'ALTER TABLE `reportes_cne` DROP FOREIGN KEY `reportes_cne_marcado_por_foreign`',
            'ALTER TABLE `reportes_cne` DROP FOREIGN KEY `reportes_cne_desmarcado_por_foreign`',
            'ALTER TABLE `topes_legales` DROP FOREIGN KEY `topes_legales_actualizado_por_foreign`',
        ] as $sentencia) {
            try {
                $pdo->exec($sentencia);
            } catch (Throwable) {
            }
        }

        foreach ([
            'reportes_cne' => ['formato', 'archivo_hash', 'archivo_bytes', 'archivo_ruta', 'incluye_codigo_cne', 'resumen', 'ids_incluidos', 'marcado_at', 'marcado_por_id', 'marcados_gastos', 'marcados_donaciones', 'desmarcado_at', 'desmarcado_por_id', 'desmarcado_motivo'],
            'topes_legales' => ['fuente_normativa', 'fecha_fuente', 'actualizado_por_id'],
            'users' => ['debe_cambiar_password', 'sesion_version', 'password_changed_at'],
        ] as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                try {
                    $pdo->exec("ALTER TABLE `{$tabla}` DROP COLUMN `{$columna}`");
                } catch (Throwable) {
                }
            }
        }

        $pdo->exec("INSERT INTO `roles` (`name`, `display_name`, `permissions`, `created_at`, `updated_at`) VALUES ('admin_campana', 'Admin', JSON_ARRAY('campana.view'), NOW(), NOW())");

        $existe = static fn (string $tabla, string $col): bool => (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '{$tabla}' AND column_name = '{$col}'"
        )->fetchColumn() === 1;
        $conteos = static fn (): array => [
            (int) $pdo->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()')->fetchColumn(),
            (int) $pdo->query("SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_type = 'FOREIGN KEY'")->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE()')->fetchColumn(),
        ];

        comprobar('el esquema anterior NO tiene aun las columnas nuevas', !$existe('users', 'sesion_version') && !$existe('reportes_cne', 'archivo_hash') && !$existe('topes_legales', 'fuente_normativa'));

        $pdo->exec("INSERT INTO `users` (`email`,`password`,`first_name`,`last_name`,`document_type`,`document_number`,`role_id`,`is_active`,`created_at`,`updated_at`) SELECT 'previo@m.test','x','A','B','CC','1',`id`,1,NOW(),NOW() FROM `roles` LIMIT 1");

        $migracion = $base . '/database/migrations/2026_12_08_160_administracion_finanzas.sql';
        $correr($pdo, $migracion);
        comprobar('la migracion 160 se aplica sobre el esquema anterior', $existe('users', 'sesion_version') && $existe('users', 'debe_cambiar_password') && $existe('reportes_cne', 'archivo_hash')
            && $existe('reportes_cne', 'ids_incluidos') && $existe('gastos', 'reporte_cne_id') && $existe('donaciones', 'reporte_cne_id') && $existe('topes_legales', 'fuente_normativa') && $existe('topes_legales', 'fecha_fuente'));
        comprobar('los datos previos siguen y el valor por omision es seguro', (int) $pdo->query("SELECT COUNT(*) FROM `users` WHERE `email` = 'previo@m.test' AND `debe_cambiar_password` = 0 AND `sesion_version` = 1")->fetchColumn() === 1);
        comprobar('crea los 3 permisos nuevos', (int) $pdo->query("SELECT COUNT(*) FROM `permissions` WHERE `name` IN ('usuarios.manage','finanzas.topes','finanzas.reporte_cne')")->fetchColumn() === 3);
        comprobar('y los agrega a admin_campana', (int) $pdo->query("SELECT JSON_CONTAINS(`permissions`, '\"usuarios.manage\"') FROM `roles` WHERE `name` = 'admin_campana'")->fetchColumn() === 1);

        $antes = $conteos();
        $correr($pdo, $migracion);
        $correr($pdo, $migracion);
        comprobar('aplicarla dos veces mas no cambia columnas, claves foraneas ni indices (idempotente)', $conteos() === $antes, json_encode([$antes, $conteos()]));
        comprobar('ni duplica permisos ni el permiso en el rol', (int) $pdo->query("SELECT COUNT(*) FROM `permissions` WHERE `name` = 'usuarios.manage'")->fetchColumn() === 1
            && (int) $pdo->query("SELECT JSON_LENGTH(`permissions`) FROM `roles` WHERE `name` = 'admin_campana'")->fetchColumn() === 4);
    } catch (Throwable $e) {
        comprobar('migracion sobre esquema anterior sin errores', false, $e->getMessage());
    } finally {
        $pdo->exec("DROP DATABASE IF EXISTS `{$nombreTmp}`");
    }

    comprobar('la base temporal se elimino', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '{$nombreTmp}'")->fetchColumn() === 0);
}

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla === 0 ? 0 : 1);
