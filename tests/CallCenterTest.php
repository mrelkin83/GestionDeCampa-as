<?php

declare(strict_types=1);

/**
 * Call center: cola "Siguiente llamada", resultados, supervision, permisos y migracion 180.
 *
 *  1. Elegibilidad: consentimiento vigente, telefono, baja de llamada, canales preferidos, segmento y filtros.
 *  2. Asignacion: una sola llamada abierta por operador, horario, expiracion, campana pausada/fuera de fechas.
 *  3. Resultados: reintentos con espera, maximo de intentos, volver a llamar con fecha, terminales, baja telefonica.
 *  4. Concurrencia: 4 procesos reales pidiendo llamadas a la vez no reciben a la misma persona.
 *  5. Pantallas web: permisos, CSRF, aislamiento por campana, datos minimos, CSP.
 *  6. Supervision: cifras exactas y CSV sin telefonos salvo crm.export.
 *  7. Migracion 180: idempotente y aplicable sobre el esquema anterior (sin git).
 *
 * Usa la BD de pruebas privada:  export DB_TEST_DATABASE=gestion_campanas_cc_test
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
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Segmento;
use App\Models\Votante;
use App\Services\BajaComunicacionService;
use App\Services\CallCenter\CampanaLlamadasService;
use App\Services\CallCenter\ColaLlamadasService;
use App\Services\CallCenter\GuionLlamadaService;
use App\Services\CallCenter\SupervisionLlamadasService;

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
$u = array_map(static fn ($x): int => (int) $x->getKey(), $e['usuarios']);
$op = $u['operador_call_center'];
$op2 = $u['coordinador'];
$adminId = $u['admin_campana'];
$t0 = new DateTimeImmutable('2026-12-08 10:00:00');
$en = static fn (string $mod): DateTimeImmutable => $t0->modify($mod);

$cola = new ColaLlamadasService();
$camp = new CampanaLlamadasService();
$guiones = new GuionLlamadaService();
$bajas = new BajaComunicacionService();

$persona = static function (int $campana, string $clave, array $extra = []) use ($e): int {
    static $n = 100;
    ++$n;

    return (int) Votante::forceCreate($extra + [
        'campana_id' => $campana, 'documento' => '80000' . $n, 'tipo_documento' => 'CC', 'primer_nombre' => ucfirst($clave),
        'primer_apellido' => 'Llamada', 'estado' => 'activo', 'telefono' => '3200' . $n . '0', 'celular' => '3200' . $n . '0',
        'email' => $clave . $n . '@ejemplo.test', 'acepta_comunicaciones' => 1, 'consentimiento_fecha' => '2026-01-01 10:00:00',
        'consentimiento_medio' => 'formulario_web', 'barrio' => 'Centro',
    ])->getKey();
};
$activa = static function (int $campana, array $datos = []) use ($camp, $adminId): array {
    $c = $camp->crear($campana, $datos + ['nombre' => 'Llamadas ' . uniqid()], $adminId);
    $camp->cambiarEstado($campana, (int) $c['id'], 'activa');

    return (array) $camp->obtener($campana, (int) $c['id']);
};
$vaciar = static function () use ($db): void {
    $db->exec('DELETE FROM llamadas');
    $db->exec('DELETE FROM campanas_llamadas');
};

echo "=== 1. Elegibilidad ===\n";

$ok = $persona($A, 'ok');
$sin = $persona($A, 'sin', ['acepta_comunicaciones' => 0, 'consentimiento_fecha' => null]);
$revocado = $persona($A, 'revocado', ['consentimiento_fecha' => null, 'consentimiento_revocado_fecha' => '2026-02-01 00:00:00']);
$sinTel = $persona($A, 'sintel', ['telefono' => null, 'celular' => null]);
$bajaLlamada = $persona($A, 'bajallamada');
$bajaSms = $persona($A, 'bajasms');
$noLlamada = $persona($A, 'nollamada', ['canales_preferidos' => json_encode(['email'])]);
$siLlamada = $persona($A, 'sillamada', ['canales_preferidos' => json_encode(['llamada', 'sms'])]);
$fallecido = $persona($A, 'fallecido', ['estado' => 'fallecido']);
$otraCampana = $persona($B, 'deb');
$bajas->registrar($bajaLlamada, 'llamada', 'llamada', null, $adminId);
$bajas->registrar($bajaSms, 'sms', 'sms', 'STOP');
$cl = $activa($A);
$elegibles = static function (array $cl) use ($db, $cola, $t0): array {
    [$donde, $bind] = $cola->condiciones($cl, $t0->format('Y-m-d H:i:s'), true);

    return array_map('intval', array_column($db->select("SELECT v.id FROM votantes v WHERE {$donde} ORDER BY v.id", $bind), 'id'));
};
$e1 = $elegibles($cl);
comprobar('entran quien tiene consentimiento, telefono y acepta llamadas', in_array($ok, $e1, true) && in_array($siLlamada, $e1, true));
comprobar('no entra quien no autorizo, revoco, no tiene telefono o esta fallecido', array_intersect($e1, [$sin, $revocado, $sinTel, $fallecido]) === []);
comprobar('no entra quien se dio de baja del canal llamada', !in_array($bajaLlamada, $e1, true));
comprobar('no entra quien prefiere solo correo', !in_array($noLlamada, $e1, true));
comprobar('una baja solo de SMS NO saca a la persona de las llamadas', in_array($bajaSms, $e1, true));
comprobar('no entra gente de otra campana', !in_array($otraCampana, $e1, true));

$seg = Segmento::create(['campana_id' => $A, 'created_by_id' => $adminId, 'nombre' => 'Solo ok', 'es_dinamico' => false, 'total_votantes' => 1]);
$seg->votantes()->attach([$ok]);
$clSeg = $activa($A, ['segmento_id' => $seg->getKey()]);
comprobar('un segmento limita la audiencia', $elegibles($clSeg) === [$ok], json_encode($elegibles($clSeg)));
$clFiltro = $activa($A, ['barrio' => 'NoExiste']);
comprobar('un filtro de barrio sin coincidencias deja la cola vacia', $elegibles($clFiltro) === []);
$vaciar();

echo "=== 2. Asignacion, horario y expiracion ===\n";

$vaciar();
$p1 = $persona($A, 'p1');
$p2 = $persona($A, 'p2');
$cl = $activa($A);
$clId = (int) $cl['id'];
$r = $cola->siguiente($A, $op, null, $t0);
comprobar('asigna una persona', $r['estado'] === 'asignada' && $r['llamada_id'] !== null, json_encode($r));
$r2 = $cola->siguiente($A, $op, null, $en('+1 minute'));
comprobar('si ya tiene una abierta, la reanuda y NO entrega una segunda', $r2['estado'] === 'reanudada' && $r2['llamada_id'] === $r['llamada_id'], json_encode($r2));
comprobar('hay una sola llamada abierta del operador', (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas WHERE user_id = ? AND resultado IS NULL', [$op])['n'] === 1);
$rOtro = $cola->siguiente($A, $op2, null, $t0);
$d1 = $cola->detalleParaOperador($A, $op, (int) $r['llamada_id']);
$d2 = $cola->detalleParaOperador($A, $op2, (int) $rOtro['llamada_id']);
comprobar('otro operador recibe a OTRA persona', $rOtro['estado'] === 'asignada' && (int) $d1['votante_id'] !== (int) $d2['votante_id']);
comprobar('un operador no ve la llamada de otro', $cola->detalleParaOperador($A, $op, (int) $rOtro['llamada_id']) === null);
comprobar('ni desde otra campana', $cola->detalleParaOperador($B, $op, (int) $r['llamada_id']) === null);
comprobar('el detalle trae solo lo minimo (sin documento ni correo)', !array_key_exists('documento', $d1) && !array_key_exists('email', $d1) && isset($d1['telefono']));

// Expiracion: pasados 15 minutos sin resolver, la persona vuelve a la cola y el operador recibe otra asignacion.
$r3 = $cola->siguiente($A, $op, null, $en('+16 minutes'));
comprobar('vencida la asignacion (15 min), el operador deja de tener una abierta', $r3['estado'] !== 'reanudada', json_encode($r3));
$r4 = $cola->siguiente($A, $u['analista'], null, $en('+16 minutes'));
comprobar('y la persona vencida vuelve a estar disponible para otro operador', in_array($r4['estado'], ['asignada', 'sin_pendientes'], true), json_encode($r4));
comprobar('un vencimiento NO cuenta como intento', (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas WHERE resultado IS NOT NULL')['n'] === 0);
$vaciar();

$cl = $activa($A);
comprobar('fuera de horario (07:59) no asigna', $cola->siguiente($A, $op, null, $en('-2 hours -1 minute'))['estado'] === 'fuera_de_horario');
comprobar('a las 08:00 si', ColaLlamadasService::dentroDeHorario(new DateTimeImmutable('2026-12-08 08:00:00')));
comprobar('a las 19:59 si, a las 20:00 no', ColaLlamadasService::dentroDeHorario(new DateTimeImmutable('2026-12-08 19:59:00')) && !ColaLlamadasService::dentroDeHorario(new DateTimeImmutable('2026-12-08 20:00:00')));
Config::set('callcenter.horario_fin', '10:30');
comprobar('el horario es configurable', $cola->siguiente($A, $op, null, $en('+31 minutes'))['estado'] === 'fuera_de_horario' && $cola->siguiente($A, $op, null, $t0)['estado'] === 'asignada');
Config::set('callcenter.horario_fin', '20:00');
$vaciar();

$cl = $activa($A);
$camp->cambiarEstado($A, (int) $cl['id'], 'pausada');
comprobar('una campana de llamadas pausada no entrega', $cola->siguiente($A, $op, null, $t0)['estado'] === 'sin_campanas');
$camp->cambiarEstado($A, (int) $cl['id'], 'borrador');
comprobar('ni una en borrador', $cola->siguiente($A, $op, null, $t0)['estado'] === 'sin_campanas');
$camp->cambiarEstado($A, (int) $cl['id'], 'activa');
$camp->actualizar($A, (int) $cl['id'], ['nombre' => 'Fechas', 'fecha_inicio' => '2026-12-09', 'fecha_fin' => '2026-12-20'], $adminId);
comprobar('ni una que aun no empieza', $cola->siguiente($A, $op, null, $t0)['estado'] === 'sin_campanas');
$camp->actualizar($A, (int) $cl['id'], ['nombre' => 'Fechas', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-07'], $adminId);
comprobar('ni una que ya termino', $cola->siguiente($A, $op, null, $t0)['estado'] === 'sin_campanas');
$camp->actualizar($A, (int) $cl['id'], ['nombre' => 'Fechas', 'fecha_inicio' => '2026-12-08', 'fecha_fin' => '2026-12-08'], $adminId);
comprobar('el ultimo dia sigue vigente', $cola->siguiente($A, $op, null, $t0)['estado'] === 'asignada');
$vaciar();

echo "=== 3. Resultados, reintentos y bajas ===\n";

$vaciar();
$db->exec('DELETE FROM votantes');
$x = $persona($A, 'x');
$cl = $activa($A, ['max_intentos' => 3]);
$clId = (int) $cl['id'];
$pedir = static function (DateTimeImmutable $t, ?int $user = null) use ($cola, $A, $op): ?int {
    $r = $cola->siguiente($A, $user ?? $op, null, $t);

    return $r['estado'] === 'asignada' ? (int) $r['llamada_id'] : null;
};
$cerrar = static fn (int $id, string $res, DateTimeImmutable $t, array $extra = [], ?int $user = null): array => $cola->resolver($A, $user ?? $op, $id, ['resultado' => $res] + $extra, false, $t);

$id = $pedir($t0);
$cerrar($id, 'no_contesto', $t0);
comprobar('no contesto: espera 120 min antes de reintentar', $pedir($en('+119 minutes')) === null);
$id = $pedir($en('+121 minutes'));
comprobar('pasada la espera vuelve a la cola', $id !== null);
$cerrar($id, 'ocupado', $en('+121 minutes'));
$id = $pedir($en('+250 minutes'));
comprobar('ocupado tambien reintenta', $id !== null);
$cerrar($id, 'buzon', $en('+250 minutes'));
comprobar('al tercer intento resuelto ya no se vuelve a llamar (max_intentos = 3)', $pedir($en('+500 minutes')) === null);
comprobar('hay 3 llamadas resueltas de esa persona', (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas WHERE votante_id = ? AND resultado IS NOT NULL', [$x])['n'] === 3);
$vaciar();

// Volver a llamar con fecha.
$cl = $activa($A);
$id = $pedir($t0);
$cerrar($id, 'volver_a_llamar', $t0, ['proxima_llamada_at' => '2026-12-08 15:00']);
comprobar('volver a llamar respeta su fecha (a las 14:59 no)', $pedir($en('+299 minutes')) === null);
comprobar('a las 15:00 si', ($id = $pedir($en('+300 minutes'))) !== null);
comprobar('guarda la proxima llamada', $db->selectOne('SELECT proxima_llamada_at FROM llamadas WHERE resultado = ? LIMIT 1', ['volver_a_llamar'])['proxima_llamada_at'] === '2026-12-08 15:00:00');
$cerrar($id, 'contesto', $en('+300 minutes'));
comprobar('contesto cierra a la persona', $pedir($en('+3000 minutes')) === null);
$vaciar();

// Volver a llamar sin fecha: usa el valor por defecto (240 min).
$cl = $activa($A);
$id = $pedir($t0);
$cerrar($id, 'volver_a_llamar', $t0);
$prox = (string) $db->selectOne('SELECT proxima_llamada_at FROM llamadas WHERE id = ?', [$id])['proxima_llamada_at'];
comprobar('sin fecha se programa a 240 minutos', $prox === '2026-12-08 14:00:00', $prox);
$vaciar();

// Terminales y bajas.
$cl = $activa($A);
$id = $pedir($t0);
$r = $cerrar($id, 'numero_errado', $t0);
comprobar('numero errado cierra a la persona y NO es baja', $pedir($en('+9 hours')) === null && !$r['baja_registrada'] && !BajaComunicacionService::activa($x, 'llamada'));
$vaciar();
$db->exec('DELETE FROM contactos');
$cl = $activa($A);
$id = $pedir($t0);
$r = $cerrar($id, 'no_volver_a_llamar', $t0, ['observaciones' => 'Pidio que no lo llamen']);
comprobar('"no volver a llamar" registra baja telefonica', $r['baja_registrada'] && BajaComunicacionService::activa($x, 'llamada'));
comprobar('y la baja NO afecta al SMS ni al correo', \App\Services\ConsentimientoService::motivoDeExclusion($x, 'sms') === null);
$otraCl = $activa($A);
comprobar('la persona no vuelve en NINGUNA campana de llamadas', $pedir($en('+9 hours')) === null);
comprobar('hay un contacto del CRM tipo llamada con las notas', (int) $db->selectOne("SELECT COUNT(*) AS n FROM contactos WHERE votante_id = ? AND tipo = 'llamada' AND resultado = 'rechazado' AND notas = 'Pidio que no lo llamen'", [$x])['n'] === 1);
comprobar('queda auditado', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'callcenter.llamada_resuelta'")['n'] >= 1);
$vaciar();

// Validaciones.
$x = $persona($A, 'x');
$cl = $activa($A);
$id = $pedir($t0);
$falla1 = static function (callable $f): bool {
    try {
        $f();
    } catch (ValidationException) {
        return true;
    }

    return false;
};
comprobar('un resultado invalido se rechaza', $falla1(fn () => $cerrar($id, 'inventado', $t0)));
comprobar('una duracion no numerica se rechaza', $falla1(fn () => $cerrar($id, 'contesto', $t0, ['duracion_seg' => 'abc'])));
comprobar('una fecha de volver a llamar invalida se rechaza', $falla1(fn () => $cerrar($id, 'volver_a_llamar', $t0, ['proxima_llamada_at' => 'manana tal vez'])));
comprobar('el operador no puede cerrar la llamada de otro', $falla1(fn () => $cerrar($id, 'contesto', $t0, [], $op2)));
comprobar('transporte sin movilizacion.marcar se rechaza', $falla1(fn () => $cola->resolver($A, $op, $id, ['resultado' => 'contesto', 'necesita_transporte' => '1'], false, $t0)));
$cerrar($id, 'contesto', $t0, ['duracion_seg' => '95']);
comprobar('una llamada resuelta no se resuelve otra vez', $falla1(fn () => $cerrar($id, 'no_contesto', $t0)));
comprobar('guarda la duracion', (int) $db->selectOne('SELECT duracion_seg FROM llamadas WHERE id = ?', [$id])['duracion_seg'] === 95);
$vaciar();

// Guion: respuestas cerradas validadas y campos resueltos.
$g = $guiones->crear($A, ['titulo' => 'Guion', 'texto' => 'Hola {nombre} {apellido}, vive en {barrio}?', 'preguntas_texto' => "Piensa votar : si | no\nComentario"], $adminId);
comprobar('el guion se guarda con 2 preguntas', count($g['preguntas']) === 2 && $g['preguntas'][0]['opciones'] === ['si', 'no']);
$cl = $activa($A, ['guion_id' => $g['id']]);
$id = $pedir($t0);
$det = $cola->detalleParaOperador($A, $op, $id);
comprobar('el guion llega con los campos resueltos', str_contains((string) $det['guion_texto'], 'Hola X Llamada, vive en Centro?'), (string) $det['guion_texto']);
comprobar('una respuesta fuera de las opciones se rechaza', $falla1(fn () => $cola->resolver($A, $op, $id, ['resultado' => 'contesto', 'respuestas' => ['p1' => 'quizas']], false, $t0)));
$cola->resolver($A, $op, $id, ['resultado' => 'contesto', 'respuestas' => ['p1' => 'si', 'p2' => 'Todo bien']], false, $t0);
$guardado = json_decode((string) $db->selectOne('SELECT respuestas FROM llamadas WHERE id = ?', [$id])['respuestas'], true);
comprobar('las respuestas validas se guardan', ($guardado['p1'] ?? null) === 'si' && ($guardado['p2'] ?? null) === 'Todo bien', json_encode($guardado));
comprobar('el guion se parsea y se vuelve texto', GuionLlamadaService::preguntasATexto($g['preguntas']) === "Piensa votar : si | no\nComentario");
$vaciar();
$db->exec('DELETE FROM guiones_llamada');

echo "=== 4. Concurrencia: procesos reales a la vez ===\n";

$db->exec('DELETE FROM votantes');

for ($i = 0; $i < 60; ++$i) {
    $persona($A, 'c' . $i);
}

$cl = $activa($A);
$procs = [];
$tuberias = [];
$php = PHP_BINARY;
$env = $_ENV + $_SERVER;
$env['DB_TEST_DATABASE'] = getenv('DB_TEST_DATABASE') ?: 'gestion_campanas_cc_test';
$env = array_filter($env, 'is_string');

foreach ([$op, $op2, $u['analista'], $adminId] as $i => $usuario) {
    $cmd = [$php, $base . '/tests/CallCenterProceso.php', (string) $A, (string) $usuario, (string) $cl['id']];
    $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias[$i], $base, $env);
}

$recibidos = [];
$errores = '';

foreach ($procs as $i => $p) {
    $salida = stream_get_contents($tuberias[$i][1]);
    $errores .= stream_get_contents($tuberias[$i][2]);
    proc_close($p);
    $recibidos[$i] = array_values(array_filter(array_map('intval', explode("\n", trim($salida)))));
}

$todos = array_merge(...$recibidos);
comprobar('los 4 procesos terminaron sin errores', trim($errores) === '', substr($errores, 0, 300));
comprobar('se atendieron las 60 personas, ni una mas', count($todos) === 60, (string) count($todos));
comprobar('SIN duplicados: nadie fue entregado a dos operadores', count(array_unique($todos)) === count($todos), (string) (count($todos) - count(array_unique($todos))) . ' repetidas');
comprobar('el trabajo se repartio (mas de un operador atendio)', count(array_filter($recibidos, static fn (array $r): bool => $r !== [])) >= 2, json_encode(array_map('count', $recibidos)));
comprobar('no hay dos llamadas a la misma persona en la BD', (int) $db->selectOne('SELECT COUNT(*) AS n FROM (SELECT votante_id FROM llamadas GROUP BY votante_id HAVING COUNT(*) > 1) t')['n'] === 0);
$vaciar();
$db->exec('DELETE FROM votantes');

echo "=== 5. Pantallas web ===\n";

$a1 = $persona($A, 'web1', ['telefono' => '3111111111', 'celular' => '3111111111', 'documento' => '99000001']);
$persona($A, 'web2');
$g = $guiones->crear($A, ['titulo' => 'Guion web', 'texto' => 'Hola {nombre}', 'preguntas_texto' => 'Anima : si | no'], $adminId);
$cl = $activa($A, ['guion_id' => $g['id'], 'nombre' => 'Campana web']);
$entrar = static function (string $rol) use ($e): string {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());

    return Session::token();
};
$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'];
$get = static fn (string $ruta, array $q = []) => $app->handle(Request::create('GET', $ruta, $q, [], $html));
$post = static fn (string $ruta, array $c, string $token) => $app->handle(Request::create('POST', $ruta, [], $c + ['_token' => $token], $form));

$tok = $entrar('operador_call_center');
$x1 = $get('/callcenter');
comprobar('el operador abre Mi cola', $x1->status() === 200 && str_contains($x1->content(), 'Siguiente llamada'), (string) $x1->status());
comprobar('Mi cola no trae scripts en linea (CSP)', !preg_match('/<script(?![^>]*\bsrc=)/i', $x1->content()));
foreach (['/callcenter/campanas', '/callcenter/campanas/nueva', '/callcenter/guiones', '/callcenter/guiones/nuevo', '/callcenter/supervision', '/callcenter/supervision/exportar'] as $ruta) {
    comprobar("el operador NO entra a {$ruta} (403)", $get($ruta)->status() === 403, (string) $get($ruta)->status());
}

$sinToken = $app->handle(Request::create('POST', '/callcenter/siguiente', [], [], $form));
comprobar('"Siguiente llamada" sin token CSRF se rechaza y no asigna', $sinToken->status() !== 200 && (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas')['n'] === 0, (string) $sinToken->status());
$r = $post('/callcenter/siguiente', [], $tok);
$abierta = $cola->abiertaDe($A, $op);
comprobar('con token asigna una llamada', in_array($r->status(), [200, 302], true) && $abierta !== null, (string) $r->status());
$pantalla = $get('/callcenter');
comprobar('la pantalla muestra el nombre, el telefono con enlace tel: y el guion', str_contains($pantalla->content(), 'href="tel:') && str_contains($pantalla->content(), 'Hola ') && str_contains($pantalla->content(), 'Anima'));
comprobar('y los 7 botones de resultado', substr_count($pantalla->content(), 'name="resultado"') >= 7, (string) substr_count($pantalla->content(), 'name="resultado"'));
comprobar('no muestra el documento ni el correo', !str_contains($pantalla->content(), '@ejemplo.test') && !str_contains($pantalla->content(), '8000'));
comprobar('no ofrece exportar telefonos', !str_contains($pantalla->content(), 'Exportar'));

$sinT = $app->handle(Request::create('POST', '/callcenter/llamadas/' . $abierta['id'] . '/resultado', [], ['resultado' => 'contesto'], $form));
comprobar('el resultado sin token CSRF no se registra', (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas WHERE resultado IS NOT NULL')['n'] === 0, (string) $sinT->status());
$tokOp2 = $entrar('coordinador');
$ajena = $post('/callcenter/llamadas/' . $abierta['id'] . '/resultado', ['resultado' => 'contesto'], $tokOp2);
comprobar('otro usuario no puede cerrar la llamada de un operador', (int) $db->selectOne('SELECT COUNT(*) AS n FROM llamadas WHERE resultado IS NOT NULL')['n'] === 0);
$tok = $entrar('operador_call_center');
$ok = $post('/callcenter/llamadas/' . $abierta['id'] . '/resultado', ['resultado' => 'contesto', 'duracion_seg' => '60', 'respuestas' => ['p1' => 'si']], $tok);
comprobar('el operador registra el resultado', in_array($ok->status(), [200, 302], true) && (int) $db->selectOne("SELECT COUNT(*) AS n FROM llamadas WHERE resultado = 'contesto'")['n'] === 1, (string) $ok->status());
$resumen = $cola->resumenDelDia($A, $op);
comprobar('el resumen del dia cuenta lo suyo', $resumen['hechas'] === 1 && $resumen['contactados'] === 1 && $resumen['pendientes'] === 0, json_encode($resumen));

// Aislamiento: el admin de la campana B no ve nada de A.
$_SESSION = [];
Session::login((int) $e['adminB']->getKey());
$tokB = Session::token();
$sup = $get('/callcenter/supervision');
comprobar('el admin de otra campana ve su supervision vacia', $sup->status() === 200 && !str_contains($sup->content(), 'Campana web'), (string) $sup->status());
$cb = $camp->crear($B, ['nombre' => 'Solo de B'], (int) $e['adminB']->getKey());
$edit = $get('/callcenter/campanas/' . $cl['id'] . '/editar');
comprobar('no puede editar una campana de llamadas de A (404)', $edit->status() === 404, (string) $edit->status());
$post('/callcenter/campanas/' . $cl['id'] . '/estado', ['estado' => 'finalizada'], $tokB);
comprobar('ni cambiarle el estado', (string) $camp->obtener($A, (int) $cl['id'])['estado'] === 'activa');
$edG = $get('/callcenter/guiones/' . $g['id'] . '/editar');
comprobar('ni abrir un guion de A (404)', $edG->status() === 404, (string) $edG->status());
comprobar('y no puede crear una campana de B con un guion de A', $falla1(fn () => $camp->crear($B, ['nombre' => 'Mala', 'guion_id' => $g['id']], null)));

// Administrador: gestion completa.
$tok = $entrar('admin_campana');
foreach (['/callcenter', '/callcenter/campanas', '/callcenter/campanas/nueva', '/callcenter/guiones', '/callcenter/guiones/nuevo', '/callcenter/supervision'] as $ruta) {
    $x1 = $get($ruta);
    comprobar("el administrador abre {$ruta}", $x1->status() === 200 && !preg_match('/<script(?![^>]*\bsrc=)/i', $x1->content()) && !str_contains($x1->content(), 'Warning') && !str_contains($x1->content(), 'Notice'), (string) $x1->status());
}

$crear = $post('/callcenter/campanas', ['nombre' => 'Desde la web', 'objetivo' => 'Confirmar puesto', 'max_intentos' => '2'], $tok);
$nueva = $db->selectOne("SELECT * FROM campanas_llamadas WHERE nombre = 'Desde la web'");
comprobar('crea una campana de llamadas por la web (queda en borrador)', in_array($crear->status(), [200, 302], true) && $nueva !== null && $nueva['estado'] === 'borrador' && (int) $nueva['max_intentos'] === 2, (string) $crear->status());
$mala = $post('/callcenter/campanas', ['nombre' => '', 'max_intentos' => '99'], $tok);
comprobar('datos invalidos no crean nada', (int) $db->selectOne("SELECT COUNT(*) AS n FROM campanas_llamadas WHERE nombre = ''")['n'] === 0);
$post('/callcenter/campanas/' . $nueva['id'] . '/estado', ['estado' => 'activa'], $tok);
comprobar('la activa por la web', (string) $camp->obtener($A, (int) $nueva['id'])['estado'] === 'activa');
$gn = $post('/callcenter/guiones', ['titulo' => 'Guion nuevo', 'texto' => 'Buen dia {nombre}', 'preguntas_texto' => 'Vota : si | no'], $tok);
comprobar('crea un guion por la web', (int) $db->selectOne("SELECT COUNT(*) AS n FROM guiones_llamada WHERE titulo = 'Guion nuevo'")['n'] === 1, (string) $gn->status());

echo "=== 6. Supervision: cifras exactas y CSV ===\n";

$vaciar();
$db->exec('DELETE FROM votantes');
$db->exec('DELETE FROM contactos');
$ids = [];

for ($i = 0; $i < 10; ++$i) {
    $ids[$i] = $persona($A, 's' . $i, ['telefono' => '3155550' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'celular' => '3155550' . str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
}

$cl = $activa($A, ['nombre' => 'Supervisada', 'max_intentos' => 3]);
$clId = (int) $cl['id'];
// Operador 1: 3 contesto, 1 no_contesto, 1 volver_a_llamar, 1 no_volver_a_llamar, y 1 abierta.
$ins = static function (int $user, int $votante, ?string $res, string $asig = '2026-12-08 09:00:00', ?string $vence = null) use ($db, $A, $clId): void {
    $db->affectingStatement(
        'INSERT INTO llamadas (campana_id, campana_llamada_id, votante_id, user_id, asignada_at, asignacion_vence_at, resuelta_at, resultado, proxima_llamada_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
        [$A, $clId, $votante, $user, $asig, $vence ?? '2026-12-08 09:15:00', $res === null ? null : '2026-12-08 09:05:00', $res, $res === 'volver_a_llamar' ? '2026-12-08 18:00:00' : null]
    );
};
$ins($op, $ids[0], 'contesto');
$ins($op, $ids[1], 'contesto');
$ins($op, $ids[2], 'contesto');
$ins($op, $ids[3], 'no_contesto');
$ins($op, $ids[4], 'volver_a_llamar');
$ins($op, $ids[5], 'no_volver_a_llamar');
$ins($op, $ids[6], null, '2026-12-08 09:58:00', '2026-12-08 10:13:00');
$ins($op2, $ids[7], 'contesto');
$ins($op2, $ids[8], 'ocupado');
$sup = new SupervisionLlamadasService();
$ahoraSql = $t0->format('Y-m-d H:i:s');
$porCamp = $sup->porCampana($A, $ahoraSql);
$c = $porCamp[0];
comprobar('por campana: 9 asignadas, 8 hechas, 4 contactados, 1 baja', (int) $c['asignadas'] === 9 && (int) $c['hechas'] === 8 && (int) $c['contactados'] === 4 && (int) $c['bajas'] === 1, json_encode($c));
comprobar('por campana: 1 volver a llamar', (int) $c['volver_a_llamar'] === 1);
// Pendientes = personas que aun faltan por llamar (incluye las que esperan reintento o estan abiertas): 10 menos las 5 cerradas
// (ids 0,1,2,7 contesto y 5 baja) = ids 3,4,6,8,9. Lo que se puede asignar YA es otra cifra: solo ids[9].
comprobar('por campana: pendientes exactos = 5', (int) $c['pendientes'] === 5, (string) $c['pendientes']);
[$dondeYa, $bindYa] = $cola->condiciones($cl, $ahoraSql, true);
comprobar('y asignables en este momento = 1 (solo el nunca llamado)', (int) $db->selectOne("SELECT COUNT(*) AS n FROM votantes v WHERE {$dondeYa}", $bindYa)['n'] === 1);
$porOp = [];

foreach ($sup->porOperador($A, null, $ahoraSql) as $f) {
    $porOp[(int) $f['user_id']] = $f;
}

comprobar('operador 1: 7 asignadas, 6 hechas, 3 contactados, 1 baja, 1 volver a llamar, 1 abierta', (int) $porOp[$op]['asignadas'] === 7 && (int) $porOp[$op]['hechas'] === 6 && (int) $porOp[$op]['contactados'] === 3 && (int) $porOp[$op]['bajas'] === 1 && (int) $porOp[$op]['volver_a_llamar'] === 1 && (int) $porOp[$op]['abiertas'] === 1, json_encode($porOp[$op]));
comprobar('operador 2: 2 asignadas, 2 hechas, 1 contactado, 0 abiertas', (int) $porOp[$op2]['asignadas'] === 2 && (int) $porOp[$op2]['hechas'] === 2 && (int) $porOp[$op2]['contactados'] === 1 && (int) $porOp[$op2]['abiertas'] === 0, json_encode($porOp[$op2]));
comprobar('la suma por operador coincide con la de la campana', array_sum(array_column($porOp, 'hechas')) === (int) $c['hechas']);

$csvSin = $sup->exportarCsv($A, 'detalle', false, $adminId);
comprobar('el CSV de detalle sin permiso crm.export NO lleva telefonos', !preg_match('/31555\d{5}/', $csvSin) && !str_contains($csvSin, 'Telefono'));
$csvCon = $sup->exportarCsv($A, 'detalle', true, $adminId);
comprobar('con permiso lleva la columna Telefono', str_contains($csvCon, 'Telefono') && preg_match('/31555\d{5}/', $csvCon) === 1);
$csvRes = $sup->exportarCsv($A, 'resumen', false, $adminId);
comprobar('el resumen no lleva telefonos y trae la campana', !preg_match('/31555\d{5}/', $csvRes) && str_contains($csvRes, 'Supervisada'));
comprobar('las exportaciones quedan en auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion LIKE 'callcenter.exportar%'")['n'] >= 3);

$tok = $entrar('admin_campana');
$w = $get('/callcenter/supervision');
comprobar('la pantalla de supervision muestra las cifras', $w->status() === 200 && str_contains($w->content(), 'Supervisada'));
$w = $get('/callcenter/supervision/exportar', ['tipo' => 'detalle']);
comprobar('el CSV por la web responde text/csv', $w->status() === 200 && str_contains($w->headers()['Content-Type'] ?? '', 'text/csv'), (string) $w->status());

echo "=== 7. Migracion 180 sobre el esquema anterior (sin git) ===\n";

$archivoMig = $base . '/database/migrations/2026_12_08_180_callcenter_bajas.sql';
$sentencias = logisticaDividirSql((string) file_get_contents($archivoMig));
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
$permisos = static fn (): int => (int) $db->selectOne("SELECT COUNT(*) AS n FROM permissions WHERE name IN ('callcenter.operar','callcenter.manage')")['n'];
comprobar('la 180 se aplica dos veces sobre la BD actual sin error', $aplicar($pdo, $sentencias) === null && $aplicar($pdo, $sentencias) === null);
comprobar('los 2 permisos existen una sola vez', $permisos() === 2, (string) $permisos());
$dup = false;

foreach ($db->select("SELECT permissions FROM roles WHERE name IN ('admin_campana','coordinador','operador_call_center')") as $r) {
    $l = json_decode((string) $r['permissions'], true) ?: [];
    $dup = $dup || count($l) !== count(array_unique($l));
}

comprobar('los permisos de los roles no se duplican', !$dup);

$temporal = 'gestion_campanas_cc_mig_test';
$actual = (string) $db->selectOne('SELECT DATABASE() AS d')['d'];
$esquema = (string) file_get_contents($base . '/database/schema.sql');

try {
    $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
    $pdo->exec("CREATE DATABASE `{$temporal}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$temporal}`");

    foreach (logisticaDividirSql($esquema) as $s) {
        $pdo->query($s)->closeCursor();
    }

    // Instalacion anterior: sin las 4 tablas, sin permisos de call center.
    $pdo->exec('DROP TABLE IF EXISTS `llamadas`, `campanas_llamadas`, `guiones_llamada`, `bajas_comunicacion`');
    $pdo->exec("DELETE FROM permissions WHERE name IN ('callcenter.operar','callcenter.manage')");
    $pdo->exec("INSERT INTO roles (name, display_name, permissions, created_at, updated_at) VALUES ('operador_call_center', 'Operador', '[\"crm.view\"]', NOW(), NOW()), ('admin_campana', 'Admin', '[\"crm.*\"]', NOW(), NOW())");
    $tablas = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('llamadas','campanas_llamadas','guiones_llamada','bajas_comunicacion')")->fetchColumn();
    comprobar('el esquema de partida no trae las 4 tablas', $tablas() === 0);
    $e1 = $aplicar($pdo, $sentencias);
    comprobar('la migracion se aplica sobre el esquema anterior', $e1 === null, (string) $e1);
    comprobar('crea las 4 tablas', $tablas() === 4, (string) $tablas());
    $e2 = $aplicar($pdo, $sentencias);
    comprobar('y una segunda vez tambien (idempotente)', $e2 === null, (string) $e2);
    comprobar('los permisos quedan una sola vez', (int) $pdo->query("SELECT COUNT(*) FROM permissions WHERE name IN ('callcenter.operar','callcenter.manage')")->fetchColumn() === 2);
    $rol = json_decode((string) $pdo->query("SELECT permissions FROM roles WHERE name = 'operador_call_center'")->fetchColumn(), true);
    comprobar('el operador recibe callcenter.operar una sola vez y conserva lo que tenia', array_count_values($rol)['callcenter.operar'] === 1 && in_array('crm.view', $rol, true), json_encode($rol));
    $adm = json_decode((string) $pdo->query("SELECT permissions FROM roles WHERE name = 'admin_campana'")->fetchColumn(), true);
    comprobar('el administrador recibe callcenter.* una sola vez', array_count_values($adm)['callcenter.*'] === 1, json_encode($adm));
} catch (Throwable $ex) {
    comprobar('migracion sobre la base temporal', false, $ex->getMessage());
} finally {
    $pdo->exec("USE `{$actual}`");
    $pdo->exec("DROP DATABASE IF EXISTS `{$temporal}`");
}

comprobar('la base temporal se elimino', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '{$temporal}'")->fetchColumn() === 0);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
