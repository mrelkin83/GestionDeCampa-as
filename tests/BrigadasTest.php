<?php

declare(strict_types=1);

/**
 * Puerta a puerta (entrega 3): territorios, registro de visitas con reglas de privacidad, alcance del brigadista,
 * pantalla "Mi brigada", tablero de avance con cifras exactas, CSV, CSRF, aislamiento entre campanas y rendimiento
 * con 100.000 visitas.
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
use App\Services\Brigadas\AvanceBrigadasService;
use App\Services\Brigadas\EquipoService;
use App\Services\Brigadas\TerritorioService;
use App\Services\Brigadas\VisitaService;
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

/** Errores de validacion de un bloque (o null si no fallo). */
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
$u1 = (int) $e['brigadistas']['b1']->getKey();
$u2 = (int) $e['brigadistas']['b2']->getKey();
$hoy = \App\Core\Dates::today();

$vol = new VoluntarioService();
$equ = new EquipoService();
$ter = new TerritorioService();
$vis = new VisitaService();
$ava = new AvanceBrigadasService();

// Dos equipos; b1 es voluntario del equipo 1 y b2 del equipo 2.
$eq1 = $equ->crear($A, ['nombre' => 'Equipo Norte', 'tipo' => 'puerta_a_puerta'], $adminId);
$eq2 = $equ->crear($A, ['nombre' => 'Equipo Sur', 'tipo' => 'puerta_a_puerta'], $adminId);
$eqB = $equ->crear($B, ['nombre' => 'Equipo Ajeno', 'tipo' => 'puerta_a_puerta'], $adminId);
$datosVol = static fn (string $doc, int $user): array => ['nombre' => "Brig {$doc}", 'documento' => $doc, 'user_id' => $user, 'habilidades' => ['brigadista'], 'autoriza_datos' => true, 'consentimiento_medio' => 'formulario_web'];
$vb1 = $vol->crear($A, $datosVol('9001', $u1), $adminId);
$vb2 = $vol->crear($A, $datosVol('9002', $u2), $adminId);
$equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vb1->getKey(), null, null);
$equ->agregarMiembro($A, (int) $eq2->getKey(), (int) $vb2->getKey(), null, null);

echo "=== 1. Territorios: CRUD, validaciones y aislamiento ===\n";

$t1 = $ter->crear($A, ['nombre' => 'Barrio Centro', 'barrio' => 'Centro', 'municipio_id' => $e['m1'], 'viviendas_estimadas' => 100, 'equipo_id' => (int) $eq1->getKey()], $adminId);
$t2 = $ter->crear($A, ['nombre' => 'Barrio Sur', 'barrio' => 'Sur', 'municipio_id' => $e['m1'], 'viviendas_estimadas' => 50, 'equipo_id' => (int) $eq2->getKey()], $adminId);
$tB = $ter->crear($B, ['nombre' => 'Barrio Ajeno', 'viviendas_estimadas' => 10, 'equipo_id' => (int) $eqB->getKey()], $adminId);
comprobar('crear: queda pendiente, en la campana y con sus viviendas', $t1->estado === 'pendiente' && (int) $t1->campana_id === $A && (int) $t1->viviendas_estimadas === 100);
comprobar('un equipo de otra campana no se puede asignar (422)', errores(static fn () => $ter->crear($A, ['nombre' => 'X', 'equipo_id' => (int) $eqB->getKey()], $adminId)) !== null);
comprobar('un responsable de otra campana no se acepta (422)', errores(static fn () => $ter->crear($A, ['nombre' => 'X', 'responsable_voluntario_id' => (int) $vol->crear($B, $datosVol('9900', 0) + ['user_id' => null], $adminId)->getKey()], $adminId)) !== null);
comprobar('sin nombre -> 422 (reglas del formulario)', (static function () use ($ter): bool {
    try {
        \App\Core\Validator::make(['nombre' => ''], $ter->reglas())->validate();
    } catch (ValidationException) {
        return true;
    }

    return false;
})());
comprobar('un municipio inexistente se rechaza', errores(static fn () => $ter->crear($A, ['nombre' => 'Z', 'municipio_id' => 999999], $adminId)) !== null);
comprobar('actualizar cambia los datos sin tocar el estado', ($ter->actualizar($A, (int) $t2->getKey(), ['nombre' => 'Barrio Sur', 'viviendas_estimadas' => 50, 'barrio' => 'Sur 2'], $adminId)?->barrio === 'Sur 2') && $ter->obtener($A, (int) $t2->getKey())->estado === 'pendiente');
comprobar('actualizar un territorio de otra campana -> null', $ter->actualizar($A, (int) $tB->getKey(), ['nombre' => 'Hack'], $adminId) === null);
comprobar('obtener de otra campana -> null', $ter->obtener($A, (int) $tB->getKey()) === null);
comprobar('cambiar el estado de otro de campana -> null', $ter->cambiarEstado($A, (int) $tB->getKey(), 'terminado') === null);
comprobar('estado invalido -> 422', errores(static fn () => $ter->cambiarEstado($A, (int) $t1->getKey(), 'eterno')) !== null);
comprobar('el listado filtra por equipo y no trae otra campana', $ter->listar($A, ['equipo_id' => (int) $eq1->getKey()])['meta']['total'] === 1 && $ter->listar($A, [])['meta']['total'] === 2);

echo "=== 2. Alcance: el brigadista solo ve los territorios de sus equipos ===\n";

comprobar('b1 trabaja el territorio de su equipo', $ter->idsDelUsuario($A, $u1) === [(int) $t1->getKey()]);
comprobar('b2 trabaja el del suyo', $ter->idsDelUsuario($A, $u2) === [(int) $t2->getKey()]);
comprobar('un usuario sin ficha de voluntario no tiene territorios', $ter->idsDelUsuario($A, $adminId) === []);
comprobar('Mi brigada lista solo los de b1', array_column($ter->paraBrigadista($A, $u1, false), 'id') !== [] && array_map('intval', array_column($ter->paraBrigadista($A, $u1, false), 'id')) === [(int) $t1->getKey()]);
comprobar('con alcance completo lista todos', count($ter->paraBrigadista($A, $adminId, true)) === 2);
$ter->actualizar($A, (int) $t2->getKey(), ['nombre' => 'Barrio Sur', 'responsable_voluntario_id' => (int) $vb1->getKey()], $adminId);
comprobar('ser RESPONSABLE de un territorio tambien da acceso', count($ter->idsDelUsuario($A, $u1)) === 2);
$ter->actualizar($A, (int) $t2->getKey(), ['nombre' => 'Barrio Sur', 'responsable_voluntario_id' => null], $adminId);
$equ->quitarMiembro($A, (int) $eq1->getKey(), (int) $db->selectOne('SELECT id FROM equipo_miembros WHERE equipo_id = ? AND voluntario_id = ?', [$eq1->getKey(), $vb1->getKey()])['id']);
comprobar('al salir del equipo pierde el acceso al instante', $ter->idsDelUsuario($A, $u1) === []);
$equ->agregarMiembro($A, (int) $eq1->getKey(), (int) $vb1->getKey(), null, null);
comprobar('al volver lo recupera', $ter->idsDelUsuario($A, $u1) === [(int) $t1->getKey()]);

echo "=== 3. Visitas: registro, privacidad y consentimiento ===\n";

$reg = static fn (int $terr, int $user, array $datos, bool $todo = false) => $vis->registrar($A, $terr, $user, $vis->validar($datos), $todo);
$n1 = (int) $t1->getKey();
$n2 = (int) $t2->getKey();
$votantes0 = (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes')['n'];

$r = $reg($n1, $u1, ['direccion' => 'Calle 1 # 1-1', 'resultado' => 'contactado']);
comprobar('registrar: queda con fecha y hora del SERVIDOR y el voluntario', $r !== null && !$r['duplicada'] && $r['visita']->fecha !== null && substr((string) $db->selectOne('SELECT fecha FROM visitas_puerta WHERE id = ?', [$r['visita']->getKey()])['fecha'], 0, 10) === $hoy && (int) $r['visita']->voluntario_id === (int) $vb1->getKey());
comprobar('la primera visita pasa el territorio a en_curso', $ter->obtener($A, $n1)->estado === 'en_curso');
comprobar('un contactado SIN autorizacion solo suma el conteo: no hay ficha', $r['ficha'] === null && $r['visita']->votante_id === null && (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes')['n'] === $votantes0);
comprobar('deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'brigadas.visita_registrar'")['n'] === 1);

// Aunque el telefono mande datos personales, sin la casilla de autorizacion no se guardan.
$r = $reg($n1, $u1, ['direccion' => 'Calle 1 # 1-1', 'resultado' => 'ausente', 'documento' => '9100', 'primer_nombre' => 'Fantasma', 'primer_apellido' => 'Sin Permiso', 'celular' => '3000000000']);
comprobar('datos personales SIN autorizacion se ignoran: no se crea ninguna persona', (int) $db->selectOne('SELECT COUNT(*) AS n FROM votantes')['n'] === $votantes0 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM votantes WHERE documento = '9100'")['n'] === 0);
comprobar('intencion de voto SIN autorizacion -> 422 y no se guarda la visita', isset(errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'contactado', 'intencion_voto' => 'a_favor']))['intencion_voto']) && (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle 9'")['n'] === 0);
comprobar('intencion con autorizacion de datos pero SIN la de datos sensibles -> 422', isset(errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'contactado', 'autoriza_datos' => '1', 'documento' => '9101', 'primer_nombre' => 'A', 'primer_apellido' => 'B', 'intencion_voto' => 'a_favor']))['intencion_voto']));
comprobar('"sin_definir" no es un dato sensible y se acepta', $reg($n1, $u1, ['direccion' => 'Calle 5 # 5-5', 'resultado' => 'volver', 'intencion_voto' => 'sin_definir']) !== null);
comprobar('autorizacion con un resultado distinto de contactado -> 422', isset(errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'ausente', 'autoriza_datos' => '1', 'documento' => '9101', 'primer_nombre' => 'A', 'primer_apellido' => 'B']))['autoriza_datos']));
comprobar('autorizacion sin documento y nombres -> 422', errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'contactado', 'autoriza_datos' => '1'])) !== null);
comprobar('resultado inexistente -> 422', errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'hablo'])) !== null);
comprobar('sin direccion -> 422', errores(static fn () => $reg($n1, $u1, ['direccion' => '', 'resultado' => 'ausente'])) !== null);
comprobar('ubicacion fuera de rango -> 422', errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 9', 'resultado' => 'ausente', 'lat' => '95', 'lng' => '10'])) !== null);
comprobar('nada de lo rechazado se guardo', (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle 9'")['n'] === 0);

// Con autorizacion explicita: ficha en el CRM con medio "puerta_a_puerta".
$r = $reg($n1, $u1, ['direccion' => 'Calle 6 # 6-6', 'resultado' => 'contactado', 'autoriza_datos' => '1', 'tipo_documento' => 'CC', 'documento' => '9201', 'primer_nombre' => 'Rosa', 'primer_apellido' => 'Autorizada', 'celular' => '3011234567']);
$ficha = $db->selectOne("SELECT * FROM votantes WHERE documento = '9201' AND campana_id = ?", [$A]);
comprobar('con autorizacion: crea la ficha con consentimiento fecha + medio puerta_a_puerta', $r['ficha'] === 'creada' && $ficha !== null && $ficha['consentimiento_medio'] === 'puerta_a_puerta' && $ficha['consentimiento_fecha'] !== null, json_encode($ficha));
comprobar('sin marcar comunicaciones: NO acepta comunicaciones y sin intencion de voto', (int) $ficha['acepta_comunicaciones'] === 0 && (int) $ficha['consentimiento_sensibles'] === 0 && $ficha['intencion_voto'] === 'sin_definir');
comprobar('la visita queda enlazada a la ficha y marcada como ficha creada', (int) $r['visita']->votante_id === (int) $ficha['id'] && (int) $r['visita']->ficha_creada === 1);
comprobar('la ficha toma el barrio y el municipio del territorio', $ficha['barrio'] === 'Centro' && (int) $ficha['municipio_id'] === $e['m1']);

$r = $reg($n1, $u1, ['direccion' => 'Calle 7 # 7-7', 'resultado' => 'contactado', 'autoriza_datos' => '1', 'autoriza_comunicaciones' => '1', 'autoriza_sensibles' => '1', 'intencion_voto' => 'a_favor', 'documento' => '9202', 'primer_nombre' => 'Pedro', 'primer_apellido' => 'Completo']);
$f2 = $db->selectOne("SELECT * FROM votantes WHERE documento = '9202'");
comprobar('con TODAS las autorizaciones guarda comunicaciones, datos sensibles e intencion', $f2 !== null && (int) $f2['acepta_comunicaciones'] === 1 && (int) $f2['consentimiento_sensibles'] === 1 && $f2['intencion_voto'] === 'a_favor', json_encode($f2));

// Ficha existente: no se duplica y no se revoca nada.
$cont0 = (int) $f2['numero_contactos'];
$r = $reg($n1, $u1, ['direccion' => 'Calle 7 # 7-7', 'resultado' => 'contactado', 'autoriza_datos' => '1', 'documento' => '9202', 'primer_nombre' => 'Otro', 'primer_apellido' => 'Nombre']);
$f2b = $db->selectOne("SELECT * FROM votantes WHERE documento = '9202'");
comprobar('misma persona: se reutiliza la ficha (no duplica) y no se pisa su nombre', $r['ficha'] === 'actualizada' && (int) $db->selectOne("SELECT COUNT(*) AS n FROM votantes WHERE documento = '9202'")['n'] === 1 && $f2b['primer_nombre'] === 'Pedro' && (int) $r['visita']->ficha_creada === 0);
comprobar('no marcar la casilla de comunicaciones NO revoca la autorizacion anterior', (int) $f2b['acepta_comunicaciones'] === 1 && (int) $f2b['consentimiento_sensibles'] === 1 && $f2b['intencion_voto'] === 'a_favor');
comprobar('suma un contacto al historial de la ficha', (int) $f2b['numero_contactos'] === $cont0 + 1);
// La misma cedula en otra campana es otra persona.
comprobar('la ficha de otra campana con la misma cedula no se toca', (int) $db->selectOne("SELECT COUNT(*) AS n FROM votantes WHERE documento = '9202' AND campana_id = ?", [$B]) ['n'] === 0);

// Reintentos
$uid = 'cli-0001-abcdef';
$a = $reg($n1, $u1, ['direccion' => 'Calle 8 # 8-8', 'resultado' => 'rechazo', 'cliente_uid' => $uid]);
$b = $reg($n1, $u1, ['direccion' => 'Calle 8 # 8-8', 'resultado' => 'rechazo', 'cliente_uid' => $uid]);
comprobar('un reintento con el mismo cliente_uid NO duplica', !$a['duplicada'] && $b['duplicada'] && (int) $a['visita']->getKey() === (int) $b['visita']->getKey() && (int) $db->selectOne('SELECT COUNT(*) AS n FROM visitas_puerta WHERE cliente_uid = ?', [$uid])['n'] === 1);
comprobar('el mismo cliente_uid de OTRO usuario se rechaza', isset(errores(static fn () => $reg($n2, $u2, ['direccion' => 'Calle 8', 'resultado' => 'rechazo', 'cliente_uid' => $uid]))['cliente_uid']));
comprobar('un cliente_uid con caracteres raros -> 422', errores(static fn () => $reg($n1, $u1, ['direccion' => 'Calle 8', 'resultado' => 'rechazo', 'cliente_uid' => "x'; DROP"])) !== null);

// Alcance
comprobar('b1 NO puede registrar en el territorio del otro equipo (404)', $reg($n2, $u1, ['direccion' => 'Calle 1', 'resultado' => 'ausente']) === null);
comprobar('b2 NO puede registrar en el de b1 (404)', $reg($n1, $u2, ['direccion' => 'Calle 1', 'resultado' => 'ausente']) === null);
comprobar('nadie registra en un territorio de OTRA campana (404), ni con alcance completo', $reg((int) $tB->getKey(), $adminId, ['direccion' => 'Calle 1', 'resultado' => 'ausente'], true) === null);
comprobar('con alcance completo (brigadas.manage) se registra en cualquier territorio de la campana', $reg($n2, $adminId, ['direccion' => 'Calle Admin 1', 'resultado' => 'contactado'], true) !== null);
comprobar('un territorio inexistente -> 404', $reg(999999, $u1, ['direccion' => 'Calle 1', 'resultado' => 'ausente']) === null);
$ter->cambiarEstado($A, $n2, 'terminado');
comprobar('un territorio terminado rechaza visitas (422)', errores(static fn () => $reg($n2, $adminId, ['direccion' => 'Calle Admin 2', 'resultado' => 'ausente'], true)) !== null);
comprobar('y no aparece en Mi brigada', !in_array($n2, array_map('intval', array_column($ter->paraBrigadista($A, $adminId, true), 'id')), true));
$ter->cambiarEstado($A, $n2, 'en_curso');

echo "=== 4. Tablero: cifras exactas ===\n";

// Estado actual del territorio 1 (Calle 1 x2 [contactado, ausente], Calle 5 volver, Calle 6 contactado+ficha, Calle 7 x2 contactado
// [una ficha], Calle 8 rechazo) y del 2 (Calle Admin 1 contactado).
$r1 = $reg($n1, $u1, ['direccion' => 'Calle 4', 'resultado' => 'direccion_invalida']);
$r2 = $reg($n1, $u1, ['direccion' => 'Calle 2 # 2-2', 'resultado' => 'ausente']);
$res = $ava->resumen($A, [], 0);
$p = [];

foreach ($res['por_territorio'] as $t) {
    $p[(int) $t['territorio_id']] = $t;
}

// Territorio 1: visitas -> C1 contactado, C1 ausente, C5 volver, C6 contactado, C7 contactado, C7 contactado, C8 rechazo, C4 invalida, C2 ausente = 9
comprobar('territorio 1: 9 visitas', $p[$n1]['visitas'] === 9, (string) $p[$n1]['visitas']);
comprobar('territorio 1: 3 contactados con ficha de 2 nuevas -> contactados = 4', $p[$n1]['contactados'] === 4, (string) $p[$n1]['contactados']);
comprobar('territorio 1: 2 ausentes, 1 rechazo, 1 volver, 1 invalida', $p[$n1]['ausentes'] === 2 && $p[$n1]['rechazos'] === 1 && $p[$n1]['volver'] === 1 && $p[$n1]['invalidas'] === 1, json_encode($p[$n1]));
comprobar('territorio 1: 2 fichas nuevas con consentimiento', $p[$n1]['fichas_nuevas'] === 2);
comprobar('territorio 1: viviendas visitadas = direcciones distintas SIN contar las invalidas (C1,C2,C5,C6,C7,C8 = 6)', $p[$n1]['viviendas_visitadas'] === 6, (string) $p[$n1]['viviendas_visitadas']);
comprobar('territorio 1: cobertura 6 de 100 = 6,0 %', abs((float) $p[$n1]['cobertura_pct'] - 6.0) < 0.001, (string) $p[$n1]['cobertura_pct']);
comprobar('territorio 1: ritmo = 9 visitas en 1 dia', $p[$n1]['dias_con_visitas'] === 1 && abs((float) $p[$n1]['ritmo_por_dia'] - 9.0) < 0.001);
comprobar('territorio 2: 1 visita, 1 vivienda, 2,0 % de 50', $p[$n2]['visitas'] === 1 && $p[$n2]['viviendas_visitadas'] === 1 && abs((float) $p[$n2]['cobertura_pct'] - 2.0) < 0.001, json_encode($p[$n2]));
comprobar('totales: 10 visitas, 7 viviendas, 150 estimadas', $res['totales']['visitas'] === 10 && $res['totales']['viviendas_visitadas'] === 7 && $res['totales']['viviendas_estimadas'] === 150, json_encode($res['totales']));
comprobar('totales: cobertura 7/150 = 4,7 %', abs((float) $res['totales']['cobertura_pct'] - round(7 / 150 * 100, 1)) < 0.001, (string) $res['totales']['cobertura_pct']);
comprobar('por equipo: Norte 9 visitas, Sur 1', (static function () use ($res, $eq1, $eq2): bool {
    $m = [];

    foreach ($res['por_equipo'] as $q) {
        $m[(int) $q['equipo_id']] = $q['visitas'];
    }

    return ($m[(int) $eq1->getKey()] ?? -1) === 9 && ($m[(int) $eq2->getKey()] ?? -1) === 1;
})());
$hoyFila = array_values(array_filter($res['ritmo_diario'], static fn ($d) => $d['fecha'] === $hoy))[0] ?? null;
comprobar('ritmo diario: hoy 10 visitas y 2 fichas nuevas; los demas dias en cero', $hoyFila !== null && $hoyFila['visitas'] === 10 && $hoyFila['fichas_nuevas'] === 2 && array_sum(array_column($res['ritmo_diario'], 'visitas')) === 10, json_encode($res['ritmo_diario']));
$solo = $ava->resumen($A, ['equipo_id' => (int) $eq2->getKey()], 0);
comprobar('filtro por equipo: solo su territorio y sus 1 visita', count($solo['por_territorio']) === 1 && $solo['totales']['visitas'] === 1);
comprobar('filtro por fechas futuras: cero visitas', $ava->resumen($A, ['desde' => date('Y-m-d', strtotime('+2 days'))], 0)['totales']['visitas'] === 0);
comprobar('el tablero de B no incluye nada de A', $ava->resumen($B, [], 0)['totales']['visitas'] === 0 && count($ava->resumen($B, [], 0)['por_territorio']) === 1);
$csv = $ava->exportarCsv($A, [], $adminId);
comprobar('CSV: BOM, territorios, totales y ritmo', str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, 'Barrio Centro') && str_contains($csv, 'Por equipo') && str_contains($csv, 'Ritmo por dia') && !str_contains($csv, 'Barrio Ajeno'));
comprobar('CSV: deja auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'brigadas.exportar_avance'")['n'] === 1);
comprobar('contador del dia de b1', $vis->contadorDelDia($A, $u1)['total'] === 9 && $vis->contadorDelDia($A, $u1)['contactado'] === 4);
comprobar('ultimas visitas de b1 (nunca de otro)', count($vis->ultimasDelUsuario($A, $u1)) >= 8 && count($vis->ultimasDelUsuario($A, $u2)) === 0);

echo "=== 5. Web: Mi brigada (JSON), CSRF, 404 y permisos ===\n";

$form = ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'];
$get = static function (string $url, string $accept = 'text/html') use ($app) {
    $partes = explode('?', $url, 2);
    parse_str($partes[1] ?? '', $query);

    return $app->handle(Request::create('GET', $partes[0], $query, [], ['Accept' => $accept]));
};
$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$entrarBrig = static function (string $clave) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['brigadistas'][$clave]->getKey());
};
$limpio = static fn (string $c): bool => !preg_match('/<script(?![^>]*\bsrc=)/i', $c) && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $c);

$entrarBrig('b1');
$token = Session::token();
$x = $get('/brigadas/mi-brigada');
comprobar('Mi brigada abre y muestra SOLO el territorio de b1', $x->status() === 200 && str_contains($x->content(), 'Barrio Centro') && !str_contains($x->content(), 'Barrio Sur') && $limpio($x->content()), (string) $x->status());
comprobar('Mi brigada dice que no funciona sin conexion', stripos($x->content(), 'necesita conexi') !== false);
$x = $get('/brigadas/mi-brigada/resumen', 'application/json');
comprobar('resumen JSON: contador del dia', $x->status() === 200 && ($x->decoded()['data']['contador']['total'] ?? null) === 9, $x->status() . ' ' . substr($x->content(), 0, 150));

$url = '/brigadas/mi-brigada/territorios/' . $n1 . '/visitas';
$cuerpo = ['direccion' => 'Calle Web 1', 'resultado' => 'ausente', 'cliente_uid' => 'web-uid-0001'];
$x = $app->handle(Request::create('POST', $url, [], $cuerpo, $form));
comprobar('POST sin token CSRF no registra', $x->status() !== 201 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle Web 1'")['n'] === 0, (string) $x->status());
$x = $app->handle(Request::create('POST', $url, [], $cuerpo, $form + ['X-CSRF-Token' => $token]));
comprobar('POST con X-CSRF-Token registra (201) y devuelve el contador', $x->status() === 201 && ($x->decoded()['data']['contador']['total'] ?? null) === 10, $x->status() . ' ' . substr($x->content(), 0, 200));
$x = $app->handle(Request::create('POST', $url, [], $cuerpo + ['_token' => $token], $form));
comprobar('el reenvio con el mismo uid responde 200 "duplicada" y no duplica', $x->status() === 200 && ($x->decoded()['data']['duplicada'] ?? null) === true && (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle Web 1'")['n'] === 1, $x->status() . '');
$x = $app->handle(Request::create('POST', $url, [], ['direccion' => 'Calle Web 2', 'resultado' => 'contactado', 'intencion_voto' => 'a_favor', '_token' => $token], $form));
comprobar('intencion sin autorizacion por la web -> 422', $x->status() === 422 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle Web 2'")['n'] === 0, $x->status() . '');
$x = $app->handle(Request::create('POST', '/brigadas/mi-brigada/territorios/' . $n2 . '/visitas', [], ['direccion' => 'Calle Web 3', 'resultado' => 'ausente', '_token' => $token], $form));
comprobar('el territorio de OTRO equipo -> 404 y no registra', $x->status() === 404 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM visitas_puerta WHERE direccion = 'Calle Web 3'")['n'] === 0, (string) $x->status());
$x = $app->handle(Request::create('POST', '/brigadas/mi-brigada/territorios/' . (int) $tB->getKey() . '/visitas', [], ['direccion' => 'Calle Web 4', 'resultado' => 'ausente', '_token' => $token], $form));
comprobar('el territorio de OTRA campana -> 404', $x->status() === 404);

// Lo que el brigadista NO puede abrir
foreach (['/brigadas/avance', '/brigadas/avance/exportar', '/brigadas/territorios', '/brigadas/territorios/nuevo', '/brigadas/territorios/' . $n1] as $u) {
    $x = $get($u);
    comprobar("brigadista GET {$u}: no entra (redirige a Mi brigada)", $x->status() === 302 && ($x->headers()['Location'] ?? '') === '/brigadas/mi-brigada', (string) $x->status());
}

$x = $app->handle(Request::create('POST', '/brigadas/territorios', [], ['nombre' => 'Intruso', '_token' => $token], $form));
comprobar('brigadista POST /brigadas/territorios -> 403 y no crea', $x->status() === 403 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM territorios_brigada WHERE nombre = 'Intruso'")['n'] === 0);

// Permisos por rol: [tablero, datos JSON, exportar, lista territorios, formulario nuevo, Mi brigada]
$esperado = [
    'super_admin' => [200, 200, 200, 200, 200, 200],
    'admin_campana' => [200, 200, 200, 200, 200, 200],
    'coordinador' => [200, 200, 200, 200, 200, 200],
    'analista' => [200, 200, 200, 200, 403, 403],
    'operador_call_center' => [403, 403, 403, 403, 403, 403],
    'juridico' => [403, 403, 403, 403, 403, 403],
];

foreach ($esperado as $rol => $ok) {
    $entrar($rol);
    $r = [
        $get('/brigadas/avance')->status(), $get('/brigadas/avance/datos', 'application/json')->status(), $get('/brigadas/avance/exportar')->status(),
        $get('/brigadas/territorios')->status(), $get('/brigadas/territorios/nuevo')->status(), $get('/brigadas/mi-brigada')->status(),
    ];
    // Los roles con brigadas.* (comodin) tambien entran a Mi brigada, con alcance completo; analista y los demas no.
    comprobar("permisos {$rol}: " . implode('/', $ok), $r === $ok, implode('/', $r));
}

$entrar('analista');
$x = $app->handle(Request::create('POST', '/brigadas/territorios', [], ['nombre' => 'Analista', '_token' => Session::token()], $form));
comprobar('analista no puede crear territorios (403)', $x->status() === 403);

// Gestion completa
$entrar('admin_campana');
$token = Session::token();
$h = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];

foreach (['/brigadas/avance', '/brigadas/territorios', '/brigadas/territorios/nuevo', '/brigadas/territorios/' . $n1, '/brigadas/territorios/' . $n1 . '/editar'] as $u) {
    $x = $get($u);
    comprobar("web GET {$u} -> 200 sin scripts en linea ni errores PHP", $x->status() === 200 && $limpio($x->content()), (string) $x->status());
}

$x = $get('/brigadas/avance');
comprobar('el tablero muestra los nombres de territorios y equipos', str_contains($x->content(), 'Barrio Centro') && str_contains($x->content(), 'Equipo Norte'));
$x = $get('/brigadas/avance/datos', 'application/json');
comprobar('datos JSON: mismas cifras que el servicio', $x->status() === 200 && ($x->decoded()['data']['totales']['visitas'] ?? null) === 11, $x->status() . ' ' . substr($x->content(), 0, 150));
$x = $get('/brigadas/avance/exportar?equipo_id=' . (int) $eq1->getKey());
comprobar('CSV por web: adjunto con el filtro aplicado', $x->status() === 200 && str_contains((string) ($x->headers()['Content-Disposition'] ?? ''), '.csv') && str_contains($x->content(), 'Barrio Centro') && !str_contains($x->content(), 'Barrio Sur'));

$x = $app->handle(Request::create('POST', '/brigadas/territorios', [], ['nombre' => 'Web Territorio', 'viviendas_estimadas' => '30'], $h));
comprobar('web: POST sin token CSRF no crea', (int) $db->selectOne("SELECT COUNT(*) AS n FROM territorios_brigada WHERE nombre = 'Web Territorio'")['n'] === 0);
$x = $app->handle(Request::create('POST', '/brigadas/territorios', [], ['nombre' => 'Web Territorio', 'viviendas_estimadas' => '30', '_token' => $token], $h));
comprobar('web: POST con token crea y redirige', $x->status() === 302 && (int) $db->selectOne("SELECT COUNT(*) AS n FROM territorios_brigada WHERE nombre = 'Web Territorio' AND campana_id = ?", [$A])['n'] === 1);
$idW = (int) $db->selectOne("SELECT id FROM territorios_brigada WHERE nombre = 'Web Territorio'")['id'];
$x = $app->handle(Request::create('POST', '/brigadas/territorios/' . $idW . '/estado', [], ['estado' => 'terminado', '_token' => $token], $h));
comprobar('web: cambiar estado', $x->status() === 302 && $db->selectOne('SELECT estado FROM territorios_brigada WHERE id = ?', [$idW])['estado'] === 'terminado');

foreach (['/brigadas/territorios/' . (int) $tB->getKey(), '/brigadas/territorios/' . (int) $tB->getKey() . '/editar'] as $u) {
    comprobar("web: {$u} de OTRA campana -> 404", $get($u)->status() === 404);
}

$x = $app->handle(Request::create('POST', '/brigadas/territorios/' . (int) $tB->getKey() . '/estado', [], ['estado' => 'terminado', '_token' => $token], $h));
comprobar('web: cambiar el estado de un territorio de otra campana -> 404 y no cambia', $x->status() === 404 && $db->selectOne('SELECT estado FROM territorios_brigada WHERE id = ?', [$tB->getKey()])['estado'] === 'pendiente');

echo "=== 6. Rendimiento: 100.000 visitas ===\n";

$campanaP = (int) $db->insert(
    "INSERT INTO campanas (nombre, slug, cargo_electoral_id, fecha_eleccion, tipo_eleccion, candidato_nombre, estado, created_at, updated_at)
     SELECT 'Campana Carga Brigadas', 'campana-carga-brigadas', cargo_electoral_id, fecha_eleccion, tipo_eleccion, 'Candidato Carga', 'activa', NOW(), NOW() FROM campanas WHERE id = ?",
    [$A]
);
$idsP = [];

for ($i = 1; $i <= 40; ++$i) {
    $idsP[] = (int) $ter->crear($campanaP, ['nombre' => sprintf('Carga %02d', $i), 'viviendas_estimadas' => 5000, 'municipio_id' => $e['m1']], $adminId)->getKey();
}

$resultados = ['contactado', 'ausente', 'rechazo', 'volver', 'direccion_invalida'];
$inicio = microtime(true);
$total = 100000;

for ($lote = 0; $lote < $total; $lote += 1000) {
    $vals = [];
    $bind = [];

    for ($i = $lote; $i < $lote + 1000; ++$i) {
        $dia = date('Y-m-d', strtotime('-' . ($i % 30) . ' days'));
        $vals[] = '(?,?,?,?,?,?,?,?,?,?)';
        array_push($bind, $campanaP, $idsP[$i % 40], $adminId, $dia, $dia . ' 10:00:00', 'Calle ' . $i, 'calle ' . ($i % 4000), $resultados[$i % 5], (int) ($i % 5 === 0 && $i % 50 === 0), $dia . ' 10:00:00');
    }

    $db->insert('INSERT INTO visitas_puerta (campana_id, territorio_id, registrado_por, fecha, fecha_hora, direccion, direccion_clave, resultado, ficha_creada, created_at) VALUES ' . implode(',', $vals), $bind);
}

printf("  sembrado de %d visitas en %.1f s\n", $total, microtime(true) - $inicio);
comprobar('hay 100.000 visitas sembradas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM visitas_puerta WHERE campana_id = ?', [$campanaP])['n'] === $total);

$ava->resumen($campanaP, [], 0); // calienta
$tiempos = [];

for ($i = 0; $i < 7; ++$i) {
    $t0 = microtime(true);
    $resP = $ava->resumen($campanaP, [], 0);
    $tiempos[] = microtime(true) - $t0;
}

sort($tiempos);
$mediana = $tiempos[(int) floor(count($tiempos) / 2)];
printf("  tablero con 100.000 visitas: mediana %.3f s (min %.3f, max %.3f)\n", $mediana, $tiempos[0], $tiempos[count($tiempos) - 1]);
comprobar('el tablero con 100.000 visitas responde en menos de 1 s (mediana)', $mediana < 1.0, sprintf('%.3f s', $mediana));
comprobar('y las cifras suman exacto: 100.000 visitas en 40 territorios', $resP['totales']['visitas'] === $total && count($resP['por_territorio']) === 40, (string) $resP['totales']['visitas']);
comprobar('contactados exactos (1 de cada 5)', $resP['totales']['contactados'] === 20000, (string) $resP['totales']['contactados']);

$t0 = microtime(true);
$resFiltro = $ava->resumen($campanaP, ['desde' => date('Y-m-d', strtotime('-9 days'))], 0);
printf("  con filtro de 10 dias: %.3f s\n", microtime(true) - $t0);
comprobar('el filtro por fechas tambien cuenta bien (10 de 30 dias = 33.340 visitas)', $resFiltro['totales']['visitas'] === 33340, (string) $resFiltro['totales']['visitas']);

$t0 = microtime(true);
$csvP = $ava->exportarCsv($campanaP, [], $adminId);
printf("  CSV con 100.000 visitas: %.3f s\n", microtime(true) - $t0);
comprobar('el CSV tambien sale', strlen($csvP) > 1000);

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
$db->affectingStatement('DELETE FROM visitas_puerta WHERE campana_id = ?', [$campanaP]);
$db->affectingStatement('DELETE FROM territorios_brigada WHERE campana_id = ?', [$campanaP]);
$db->affectingStatement('DELETE FROM campanas WHERE id = ?', [$campanaP]);
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

brigadasLimpiar();

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
