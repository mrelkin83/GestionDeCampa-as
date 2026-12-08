<?php

declare(strict_types=1);

/**
 * Entrega 4, parte C: topes de gasto y limites de donacion (/finanzas/topes) y su control al registrar y aprobar.
 *
 * Cifras exactas por estado (ejecutado = aprobado + pagado; comprometido = pendiente; rechazado no cuenta),
 * umbrales 80/90/100, confirmacion con motivo al superar, bloqueo duro opcional, "tope no configurado",
 * limites de donacion, permisos y CSRF.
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
use App\Services\Finanzas\ControlTopesService;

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
$campana = $mk('Con tope', 'con-tope');
$sinTope = $mk('Sin tope', 'sin-tope');
$idC = (int) $campana->getKey();
$idS = (int) $sinTope->getKey();

$n = 0;
$usuario = static function (string $rol, string $correo, Campana $c) use (&$n): User {
    $r = Role::where('name', $rol)->first();
    $u = User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N', 'last_name' => $rol,
        'document_type' => 'CC', 'document_number' => (string) (6000000000 + (++$n)), 'role_id' => $r->getKey(), 'is_active' => true,
    ]);
    $u->campanas()->attach($c->getKey(), ['role_id' => $r->getKey(), 'is_active' => 1]);

    return $u;
};

$admin = $usuario('admin_campana', 'admin@t.test', $campana);
$coord = $usuario('coordinador', 'coord@t.test', $campana);
$adminSin = $usuario('admin_campana', 'admin-sin@t.test', $sinTope);

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $u): void {
    $_SESSION = [];
    Session::login((int) $u->getKey(), (int) User::find($u->getKey())->getAttribute('sesion_version'));
};
$ver = static function (User $u, string $ruta) use ($app, $entrar, $html): Response {
    $entrar($u);

    return $app->handle(Request::create('GET', $ruta, [], [], $html));
};
$enviar = static function (User $u, string $ruta, array $campos = [], bool $sinToken = false) use ($app, $entrar, $form): Response {
    $entrar($u);
    $sinToken || $campos['_token'] = Session::token();

    return $app->handle(Request::create('POST', $ruta, [], $campos, $form));
};
$auditoria = static fn (string $a): array => $db->select('SELECT * FROM `auditoria` WHERE `accion` = ? ORDER BY `id`', [$a]);
$gasto = static function (int $camp, string $estado, float $monto, string $moneda = 'COP') use ($db, $admin): int {
    $db->insert(
        'INSERT INTO `gastos` (`campana_id`,`responsable_id`,`monto`,`moneda`,`fecha_gasto`,`fecha_registro`,`categoria`,`descripcion`,`estado`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())',
        [$camp, $admin->getKey(), $monto, $moneda, '2027-03-01', '2027-03-01', 'eventos', 'Gasto de prueba', $estado]
    );

    return (int) $db->selectOne('SELECT MAX(`id`) AS i FROM `gastos`')['i'];
};
$fixarTope = static function (int $camp, array $valores) use ($admin, $enviar): Response {
    return $enviar($admin, '/finanzas/topes', $valores);
};

$control = new ControlTopesService();

echo "=== 1. Sin tope configurado ===\n";

$c = $control->consumoGastos($idC);
comprobar('sin tope: configurado = false y nivel sin_tope', $c['configurado'] === false && $c['nivel'] === 'sin_tope' && $c['tope'] === null && $c['saldo'] === null);
$pagina = $ver($admin, '/gastos');
comprobar('la pantalla de gastos avisa "Tope no configurado" y enlaza a Topes', str_contains($pagina->content(), 'Tope no configurado') && str_contains($pagina->content(), '/finanzas/topes'));
comprobar('un gasto cualquiera se registra sin pedir confirmacion', $control->evaluarGasto($idC, 999999999.0)['supera'] === false);
$pagina = $ver($admin, '/donaciones');
comprobar('la pantalla de donaciones avisa "no configurado"', str_contains($pagina->content(), 'no configurado'));

echo "=== 2. Definir topes ===\n";

comprobar('un coordinador no abre /finanzas/topes (403)', $ver($coord, '/finanzas/topes')->status() === 403);
comprobar('el admin si (200)', $ver($admin, '/finanzas/topes')->status() === 200);
$r = $enviar($coord, '/finanzas/topes', ['tope_gastos' => '1000']);
comprobar('un coordinador no guarda topes (403)', $r->status() === 403 && $db->selectOne('SELECT COUNT(*) AS n FROM `topes_legales`')['n'] == 0);
$r = $enviar($admin, '/finanzas/topes', ['tope_gastos' => '1000'], true);
comprobar('sin token CSRF no se guarda', $db->selectOne('SELECT COUNT(*) AS n FROM `topes_legales`')['n'] == 0);
$r = $enviar($admin, '/finanzas/topes', ['tope_gastos' => '1000000']);
comprobar('un valor sin fuente normativa se rechaza', $db->selectOne('SELECT COUNT(*) AS n FROM `topes_legales`')['n'] == 0);
$r = $enviar($admin, '/finanzas/topes', ['tope_gastos' => '-5', 'fuente_normativa' => 'x']);
comprobar('un valor negativo se rechaza', $db->selectOne('SELECT COUNT(*) AS n FROM `topes_legales`')['n'] == 0);
$r = $enviar($admin, '/finanzas/topes', ['tope_gastos' => '1000000', 'tope_donaciones_individuales' => '200000', 'limite_efectivo' => '50000', 'fuente_normativa' => 'Resolucion de prueba 001 de 2027, art. 1', 'fecha_fuente' => '2027-01-15']);
$t = $db->selectOne('SELECT * FROM `topes_legales` WHERE `campana_id` = ?', [$idC]);
comprobar('con fuente y fecha se guarda', $r->status() === 302 && $t !== null && (float) $t['tope_gastos'] === 1000000.0 && (float) $t['tope_donaciones_individuales'] === 200000.0
    && (float) $t['limite_efectivo'] === 50000.0 && str_contains((string) $t['fuente_normativa'], 'Resolucion de prueba') && $t['fecha_fuente'] === '2027-01-15' && (int) $t['actualizado_por_id'] === (int) $admin->getKey());
$camp = $db->selectOne('SELECT `tope_gastos`, `tope_donaciones_individuales` FROM `campanas` WHERE `id` = ?', [$idC]);
comprobar('copia los valores a la campana (compatibilidad con la API)', (float) $camp['tope_gastos'] === 1000000.0 && (float) $camp['tope_donaciones_individuales'] === 200000.0);
comprobar('queda auditado con antes y despues', count($auditoria('finanzas.topes_actualizados')) === 1);
$r = $enviar($admin, '/finanzas/topes', ['tope_gastos' => '1000000', 'tope_donaciones_individuales' => '200000', 'limite_efectivo' => '50000', 'fuente_normativa' => 'Resolucion de prueba 001 de 2027, art. 1', 'fecha_fuente' => '2027-01-15']);
comprobar('guardar lo mismo no duplica la auditoria', count($auditoria('finanzas.topes_actualizados')) === 1);
comprobar('el tope de la campana B (sin tope) no se toco', $db->selectOne('SELECT COUNT(*) AS n FROM `topes_legales` WHERE `campana_id` = ?', [$idS])['n'] == 0);

echo "=== 3. Consumo con cifras exactas por estado ===\n";

$gastoAprobado = $gasto($idC, 'aprobado', 300000);
$gasto($idC, 'pagado', 200000);
$gasto($idC, 'pendiente', 100000);
$gasto($idC, 'rechazado', 900000);
$gasto($idC, 'reportado_cne', 50000);
$gasto($idC, 'aprobado', 777000, 'USD');
$gasto($idS, 'aprobado', 5000000);
$c = $control->consumoGastos($idC);
comprobar('ejecutado = aprobado + pagado + reportado = 550000', $c['ejecutado'] === 550000.0, (string) $c['ejecutado']);
comprobar('comprometido = pendiente = 100000', $c['comprometido'] === 100000.0, (string) $c['comprometido']);
comprobar('el rechazado y otras monedas no cuentan', $c['total'] === 650000.0 && $c['otras_monedas'] === 1, $c['total'] . ' / ' . $c['otras_monedas']);
comprobar('porcentaje 65 % y saldo 350000', $c['porcentaje'] === 65.0 && $c['saldo'] === 350000.0 && $c['nivel'] === 'normal');
comprobar('desglose por estado exacto', $c['por_estado']['aprobado']['total'] === 300000.0 && $c['por_estado']['pagado']['cantidad'] === 1 && $c['por_estado']['rechazado']['total'] === 900000.0);
comprobar('los gastos de otra campana no se mezclan', $control->consumoGastos($idS)['ejecutado'] === 5000000.0 && $control->consumoGastos($idS)['configurado'] === false);

echo "=== 4. Umbrales 80 / 90 / 100 ===\n";

comprobar('nivelDe: 79.99 normal, 80 aviso, 89.99 aviso, 90 critico, 99.99 critico, 100 tope, 100.01 excedido',
    ControlTopesService::nivelDe(79.99) === 'normal' && ControlTopesService::nivelDe(80.0) === 'aviso' && ControlTopesService::nivelDe(89.99) === 'aviso'
    && ControlTopesService::nivelDe(90.0) === 'critico' && ControlTopesService::nivelDe(99.99) === 'critico' && ControlTopesService::nivelDe(100.0) === 'tope' && ControlTopesService::nivelDe(100.01) === 'excedido');
$e = $control->evaluarGasto($idC, 150000);
comprobar('un gasto que lleva a 80 % cruza a aviso y no supera', $e['porcentaje'] === 80.0 && $e['nivel'] === 'aviso' && $e['supera'] === false && $e['cruza_nivel'] === true);
$e = $control->evaluarGasto($idC, 250000);
comprobar('a 90 %: critico', $e['porcentaje'] === 90.0 && $e['nivel'] === 'critico');
$e = $control->evaluarGasto($idC, 350000);
comprobar('exactamente 100 %: tope alcanzado, NO supera', $e['porcentaje'] === 100.0 && $e['nivel'] === 'tope' && $e['supera'] === false);
$e = $control->evaluarGasto($idC, 350000.01);
comprobar('un centavo mas: excedido y supera', $e['nivel'] === 'excedido' && $e['supera'] === true);

$gastoPend = $gasto($idC, 'pendiente', 150000);
$pagina = $ver($admin, '/gastos');
comprobar('la banda del tablero muestra aviso al pasar del 80 %', str_contains($pagina->content(), 'data-banda-tope="aviso"') && str_contains($pagina->content(), '80'));
$db->affectingStatement("UPDATE `gastos` SET `estado` = 'rechazado' WHERE `id` = ?", [$gastoPend]);

echo "=== 5. Confirmacion con motivo al superar ===\n";

$altaGasto = static fn (array $extra = []): array => $extra + ['categoria' => 'eventos', 'descripcion' => 'Evento grande', 'monto' => '400000', 'fecha_gasto' => '2027-03-02'];
$cuantos = static fn (): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM `gastos` WHERE `campana_id` = ?', [$idC])['n'];
$antes = $cuantos();
$r = $enviar($admin, '/gastos', $altaGasto());
comprobar('superar el tope sin confirmar: no se registra', $cuantos() === $antes && $r->status() === 302);
$r = $enviar($admin, '/gastos', $altaGasto(['confirmar_exceso' => '1', 'motivo_exceso' => 'corto']));
comprobar('confirmar con motivo demasiado corto: no se registra', $cuantos() === $antes);
$r = $enviar($admin, '/gastos', $altaGasto(['motivo_exceso' => 'Motivo suficientemente largo']));
comprobar('motivo sin marcar la confirmacion: no se registra', $cuantos() === $antes);
$r = $enviar($admin, '/gastos', $altaGasto(['confirmar_exceso' => '1', 'motivo_exceso' => 'Cierre de campana autorizado por el gerente']));
$nuevo = $db->selectOne('SELECT * FROM `gastos` WHERE `campana_id` = ? ORDER BY `id` DESC LIMIT 1', [$idC]);
comprobar('confirmado con motivo: se registra, pendiente y marcado para validacion', $cuantos() === $antes + 1 && $nuevo['estado'] === 'pendiente' && (int) $nuevo['requiere_validacion'] === 1 && str_contains((string) $nuevo['observaciones_validacion'], 'Cierre de campana'));
$aud = $auditoria('finanzas.gasto_excede_tope');
comprobar('queda auditado con el motivo', count($aud) === 1 && str_contains((string) $aud[0]['datos'], 'Cierre de campana autorizado'));

// Aprobar con el total ya por encima del tope exige lo mismo.
$total = $control->consumoGastos($idC);
comprobar('el total quedo por encima del tope (excedido)', $total['nivel'] === 'excedido', (string) $total['porcentaje']);
$aprobar = static fn (int $id, array $extra = []): Response => $enviar($admin, '/gastos/' . $id . '/resolver', ['accion' => 'aprobar'] + $extra);
$r = $aprobar((int) $nuevo['id']);
comprobar('aprobar sobre el tope sin confirmar: sigue pendiente', $db->selectOne('SELECT `estado` FROM `gastos` WHERE `id` = ?', [$nuevo['id']])['estado'] === 'pendiente');
$r = $aprobar((int) $nuevo['id'], ['confirmar_exceso' => '1', 'motivo_exceso' => 'Aprobado por direccion en comite']);
comprobar('aprobar confirmado con motivo: queda aprobado y auditado', $db->selectOne('SELECT `estado` FROM `gastos` WHERE `id` = ?', [$nuevo['id']])['estado'] === 'aprobado' && count($auditoria('finanzas.gasto_aprobado_sobre_tope')) === 1);
$cache = $db->selectOne('SELECT * FROM `topes_legales` WHERE `campana_id` = ?', [$idC]);
comprobar('el cache de topes_legales se sincroniza con el mismo calculo (ejecutado 950000 = 95 %: alerta 90, no excedido)',
    abs((float) $cache['total_gastos_actual'] - $control->consumoGastos($idC)['ejecutado']) < 0.01 && (float) $cache['total_gastos_actual'] === 950000.0
    && (int) $cache['alerta_80_porciento'] === 1 && (int) $cache['alerta_90_porciento'] === 1 && (int) $cache['alerta_excedido'] === 0, json_encode($cache));
$r = $enviar($coord, '/gastos/' . $gastoAprobado . '/resolver', ['accion' => 'rechazar']);
comprobar('un coordinador no resuelve gastos', $db->selectOne('SELECT `estado` FROM `gastos` WHERE `id` = ?', [$gastoAprobado])['estado'] === 'aprobado');

echo "=== 6. Bloqueo duro ===\n";

Config::set('finanzas.bloqueo_duro', true);
comprobar('bloqueoDuro() lee la configuracion', ControlTopesService::bloqueoDuro() === true);
$antes = $cuantos();
$r = $enviar($admin, '/gastos', $altaGasto(['confirmar_exceso' => '1', 'motivo_exceso' => 'Aun con motivo y confirmacion']));
comprobar('con bloqueo duro NO se registra ni confirmando', $cuantos() === $antes);
comprobar('el bloqueo queda auditado', count($auditoria('finanzas.gasto_bloqueado')) >= 1);
$d = $control->decidirExceso(true, true, 'Motivo valido de sobra', 'Supera.');
comprobar('decidirExceso devuelve bloquear', $d['decision'] === 'bloquear');
Config::set('finanzas.bloqueo_duro', false);
comprobar('sin bloqueo duro: confirmar + motivo permite', $control->decidirExceso(true, true, 'Motivo valido de sobra', 'x')['decision'] === 'confirmado'
    && $control->decidirExceso(true, false, 'Motivo valido de sobra', 'x')['decision'] === 'confirmar'
    && $control->decidirExceso(false, false, '', 'x')['decision'] === 'permitir');

echo "=== 7. Donaciones frente a sus limites ===\n";

$donante = Donante::create(['campana_id' => $idC, 'tipo' => 'persona_natural', 'documento' => '111', 'tipo_documento' => 'CC', 'nombres' => 'Dona', 'apellidos' => 'Nte']);
$donante2 = Donante::create(['campana_id' => $idC, 'tipo' => 'persona_natural', 'documento' => '222', 'tipo_documento' => 'CC', 'nombres' => 'Otro', 'apellidos' => 'Donante']);
$dona = static function (Donante $d, string $estado, float $monto, string $tipo = 'transferencia') use ($db, $admin, $idC): void {
    $db->insert(
        'INSERT INTO `donaciones` (`campana_id`,`donante_id`,`registrado_por_id`,`monto`,`moneda`,`tipo`,`fecha_donacion`,`fecha_registro`,`estado`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())',
        [$idC, $d->getKey(), $admin->getKey(), $monto, 'COP', $tipo, '2027-03-05', '2027-03-05', $estado]
    );
};
$dona($donante, 'confirmada', 150000);
$dona($donante, 'pendiente', 400000);   // no cuenta para el acumulado
$dona($donante2, 'confirmada', 20000);
$e = $control->evaluarDonacion($idC, (int) $donante->getKey(), 'transferencia', 50000);
comprobar('150000 confirmados + 50000 = 200000 = 100 %: NO supera', $e['supera'] === false && $e['acumulado_donante'] === 150000.0 && $e['porcentaje'] === 100.0);
$e = $control->evaluarDonacion($idC, (int) $donante->getKey(), 'transferencia', 50001);
comprobar('un peso mas: supera el limite individual', $e['supera'] === true && $e['excesos'][0]['tipo'] === 'individual');
$e = $control->evaluarDonacion($idC, (int) $donante2->getKey(), 'efectivo', 60000);
comprobar('efectivo 60000 > 50000 supera el limite en efectivo aunque el acumulado quepa', $e['supera'] === true && $e['excesos'][0]['tipo'] === 'efectivo');
$e = $control->evaluarDonacion($idC, (int) $donante2->getKey(), 'transferencia', 60000);
comprobar('la misma suma por transferencia no cae en el limite de efectivo', $e['supera'] === false);
$cd = $control->consumoDonaciones($idC);
comprobar('consumo: mayor donante 75 %, nivel normal; confirmado 170000, pendiente 400000', $cd['porcentaje_mayor_donante'] === 75.0 && $cd['confirmado'] === 170000.0 && $cd['pendiente'] === 400000.0, json_encode([$cd['porcentaje_mayor_donante'], $cd['confirmado'], $cd['pendiente']]));
comprobar('sin tope en la otra campana: limite no configurado', $control->consumoDonaciones($idS)['configurado'] === false && $control->evaluarDonacion($idS, 1, 'efectivo', 1e9)['supera'] === false);

$donarWeb = static fn (Donante $d, string $monto, array $extra = []): Response => $enviar($admin, '/donaciones', $extra + [
    'donante_id' => (string) $d->getKey(), 'tipo' => 'transferencia', 'monto' => $monto, 'fecha_donacion' => '2027-03-06',
]);
$cuantasDon = static fn (): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM `donaciones` WHERE `campana_id` = ?', [$idC])['n'];
$antes = $cuantasDon();
$donarWeb($donante, '60000');
comprobar('web: donacion que supera el limite individual sin confirmar no se registra', $cuantasDon() === $antes);
$donarWeb($donante, '60000', ['confirmar_exceso' => '1', 'motivo_exceso' => 'Donante autoriza y el gerente lo acepta']);
$nueva = $db->selectOne('SELECT * FROM `donaciones` WHERE `campana_id` = ? ORDER BY `id` DESC LIMIT 1', [$idC]);
comprobar('confirmada con motivo se registra, marcada para validacion', $cuantasDon() === $antes + 1 && (int) $nueva['excede_tope_individual'] === 1 && (int) $nueva['requiere_validacion'] === 1);
comprobar('queda auditada', count($auditoria('finanzas.donacion_excede_limite')) === 1);
$antes = $cuantasDon();
Config::set('finanzas.bloqueo_duro', true);
$donarWeb($donante, '60000', ['confirmar_exceso' => '1', 'motivo_exceso' => 'Donante autoriza y el gerente lo acepta']);
Config::set('finanzas.bloqueo_duro', false);
comprobar('con bloqueo duro la donacion sobre el limite se rechaza', $cuantasDon() === $antes);

$pagina = $ver($admin, '/finanzas/topes');
comprobar('/finanzas/topes muestra consumo de gastos, donaciones y la fuente', $pagina->status() === 200 && str_contains($pagina->content(), 'Donaciones frente a sus limites') && str_contains($pagina->content(), 'Resolucion de prueba'));
$pagina = $ver($admin, '/donaciones');
comprobar('/donaciones muestra la banda de limites', str_contains($pagina->content(), 'data-banda-donaciones'));

echo "=== 8. Admin de la campana sin tope no ve ni toca el de otra ===\n";

$p = $ver($adminSin, '/finanzas/topes');
comprobar('el admin de la otra campana ve su pantalla sin tope y sin la fuente ajena', $p->status() === 200 && !str_contains($p->content(), 'Resolucion de prueba'));
$enviar($adminSin, '/finanzas/topes', ['tope_gastos' => '5000', 'fuente_normativa' => 'Fuente propia B']);
comprobar('guarda en SU campana y no en la otra', (float) $db->selectOne('SELECT `tope_gastos` AS t FROM `topes_legales` WHERE `campana_id` = ?', [$idS])['t'] === 5000.0
    && (float) $db->selectOne('SELECT `tope_gastos` AS t FROM `topes_legales` WHERE `campana_id` = ?', [$idC])['t'] === 1000000.0);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla === 0 ? 0 : 1);
