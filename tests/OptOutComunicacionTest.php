<?php

declare(strict_types=1);

/**
 * Opt-out y consentimiento en TODOS los caminos de envio (Ley 1581): nadie sin consentimiento vigente recibe nada,
 * ni por el envio masivo, ni por el individual, ni por reintento/reenvio, ni por la cola y el trabajador.
 *
 *  1. Seleccion de destinatarios por canal: sin autorizacion, baja general revocada, baja del canal, fallecido,
 *     no contactable y borrado quedan fuera, con el desglose por motivo exacto.
 *  2. Resumen del envio por la API (cuantos se excluyeron y por que).
 *  3. Cola y trabajador: una baja entre el encolado y el envio frena el mensaje.
 *  4. Guarda final (MensajeriaService::entregar) con mensajes armados a mano, incluido un mensaje sin titular.
 *  5. Mensaje individual (422 con motivo) y reenvio de un fallido.
 *  6. Palabras clave de baja en el webhook de SMS y de WhatsApp (configurables, sin tildes), con baja del canal,
 *     fecha, medio, palabra y auditoria, e idempotencia.
 *  7. Correo: pie con enlace de baja firmado, pantalla de confirmacion (GET no cambia nada) y baja por POST.
 *  8. Pantalla de bajas del CRM: filtros, exportacion sin telefonos, permisos, CSRF, aislamiento y levantar una baja.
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
use App\Core\Dates;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Session;
use App\Core\Worker;
use App\Models\CampanaComunicacion;
use App\Models\Mensaje;
use App\Models\Segmento;
use App\Models\Votante;
use App\Services\BajaComunicacionService;
use App\Services\ComunicacionService;
use App\Services\ConsentimientoService;
use App\Services\EnlaceBajaService;
use App\Services\MensajeriaService;
use App\Services\ProveedorMensajeria;
use App\Services\ResultadoEnvio;

$app = App::boot($base);
$db = Database::connection();

Config::set('services.twilio.auth_token', 'token-de-prueba-twilio');
Config::set('services.whatsapp.app_secret', 'secreto-de-prueba-whatsapp');
Config::set('app.url', 'http://localhost:8000');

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

/** Proveedor doble: guarda a quien le "enviaron". NINGUNA llamada de red. */
final class ProveedorDoble implements ProveedorMensajeria
{
    /** @var list<array{destinatario: string, contenido: string}> */
    public array $enviados = [];

    public function __construct(private readonly string $canal)
    {
    }

    public function nombre(): string
    {
        return 'doble-' . $this->canal;
    }

    public function disponible(): bool
    {
        return true;
    }

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio
    {
        $this->enviados[] = ['destinatario' => $destinatario, 'contenido' => $contenido];

        return ResultadoEnvio::exito('ext-' . count($this->enviados));
    }

    /** @return list<string> */
    public function destinatarios(): array
    {
        return array_column($this->enviados, 'destinatario');
    }
}

$e = logisticaEscenario();
$A = $e['campanaA'];
$B = $e['campanaB'];
$admin = $e['usuarios']['admin_campana'];
$adminId = (int) $admin->getKey();
$H = $e['cabeceras'];
$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];

$api = static fn (string $rol, string $metodo, string $ruta, array $cuerpo = []) => $app->handle(
    Request::create($metodo, $ruta, $metodo === 'GET' ? $cuerpo : [], $metodo === 'GET' ? [] : $cuerpo, $H[$rol])
);

// ---------------------------------------------------------------------
// Titulares: 12 casos, cada uno con telefono y correo propios
// ---------------------------------------------------------------------

$v = [];
$crear = static function (string $clave, int $n, array $extra = []) use (&$v, $A): int {
    $num = str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $fila = $extra + [
        'campana_id' => $A, 'documento' => '70000000' . $num, 'tipo_documento' => 'CC',
        'primer_nombre' => ucfirst($clave), 'primer_apellido' => 'Prueba', 'estado' => 'activo',
        'telefono' => '31000000' . $num, 'celular' => '31000000' . $num,
        'email' => $clave . '@ejemplo.test', 'acepta_comunicaciones' => 1, 'consentimiento_fecha' => '2026-01-01 10:00:00',
        'consentimiento_medio' => 'formulario_web',
    ];
    $v[$clave] = (int) Votante::forceCreate($fila)->getKey();

    return $v[$clave];
};

$crear('ok', 1);
$crear('sin', 2, ['acepta_comunicaciones' => 0, 'consentimiento_fecha' => null, 'consentimiento_medio' => null]);
$crear('revocado', 3, ['consentimiento_fecha' => null, 'consentimiento_revocado_fecha' => '2026-02-01 09:00:00', 'consentimiento_revocado_medio' => 'sms']);
$crear('reconsiente', 4, ['consentimiento_fecha' => '2026-03-01 09:00:00', 'consentimiento_revocado_fecha' => '2026-02-01 09:00:00']);
$crear('bajasms', 5);
$crear('bajaemail', 6);
$crear('fallecido', 7, ['estado' => 'fallecido']);
$crear('nocontactable', 8, ['estado' => 'no_contactable']);
$crear('borrado', 9);
$crear('sincontacto', 10, ['telefono' => null, 'celular' => null, 'email' => null]);
$crear('bajallamada', 11);
$crear('bajawa', 12);
$db->affectingStatement('UPDATE votantes SET deleted_at = NOW() WHERE id = ?', [$v['borrado']]);

$bajas = new BajaComunicacionService();
$bajas->registrar($v['bajasms'], 'sms', 'sms', 'STOP');
$bajas->registrar($v['bajaemail'], 'email', 'enlace_correo');
$bajas->registrar($v['bajallamada'], 'llamada', 'llamada', null, $adminId);
$bajas->registrar($v['bajawa'], 'whatsapp', 'whatsapp', 'BAJA');

$seg = Segmento::create(['campana_id' => $A, 'created_by_id' => $adminId, 'nombre' => 'Opt-out', 'es_dinamico' => false, 'total_votantes' => 0]);
$seg->votantes()->attach(array_values($v));

$envioDe = static fn (string $canal): CampanaComunicacion => CampanaComunicacion::create([
    'campana_id' => $A, 'created_by_id' => $adminId, 'segmento_id' => $seg->getKey(), 'nombre' => 'Envio ' . $canal,
    'canal' => $canal, 'asunto' => $canal === 'email' ? 'Hola {{nombre}}' : null, 'contenido' => 'Hola {{nombre}}',
    'audiencia_tipo' => 'segmento', 'estado' => 'borrador',
]);
$servicio = new ComunicacionService();

$igual = static function (array $a, array $b): bool {
    sort($a);
    sort($b);

    return $a === $b;
};

echo "=== 1. Seleccion de destinatarios por canal ===\n";

$sms = $envioDe('sms');
$email = $envioDe('email');
$wa = $envioDe('whatsapp');
$ids = static fn (CampanaComunicacion $en): array => array_map(static fn ($x): int => (int) $x->getKey(), $servicio->audiencia($en)->get());

comprobar('SMS: solo los 5 con autorizacion vigente y sin baja del canal', $igual($ids($sms), [$v['ok'], $v['reconsiente'], $v['bajaemail'], $v['bajallamada'], $v['bajawa']]), json_encode($ids($sms)));
comprobar('correo: la baja de correo saca a bajaemail y deja a bajasms', $igual($ids($email), [$v['ok'], $v['reconsiente'], $v['bajasms'], $v['bajallamada'], $v['bajawa']]), json_encode($ids($email)));
comprobar('WhatsApp: la baja de WhatsApp saca a bajawa', $igual($ids($wa), [$v['ok'], $v['reconsiente'], $v['bajasms'], $v['bajaemail'], $v['bajallamada']]), json_encode($ids($wa)));
comprobar('una baja de LLAMADA no impide el SMS ni el correo', in_array($v['bajallamada'], $ids($sms), true) && in_array($v['bajallamada'], $ids($email), true));
comprobar('revocado en general (sin reautorizar) queda fuera', !in_array($v['revocado'], $ids($sms), true));
comprobar('quien reautorizo DESPUES de revocar si recibe', in_array($v['reconsiente'], $ids($sms), true));
comprobar('fallecido, no contactable y borrado quedan fuera', array_intersect([$v['fallecido'], $v['nocontactable'], $v['borrado']], $ids($sms)) === []);
comprobar('sin telefono ni correo no entra (no tiene a donde enviarle)', !in_array($v['sincontacto'], $ids($sms), true));
comprobar('excluidos por falta de derecho (SMS) = 5', $servicio->contarExcluidosPorAutorizacion($sms) === 5, (string) $servicio->contarExcluidosPorAutorizacion($sms));
$desglose = ['baja_canal' => 1, 'consentimiento_revocado' => 1, 'estado_no_contactable' => 2, 'sin_autorizacion' => 1];
comprobar('desglose SMS por motivo exacto', $servicio->desgloseExcluidos($sms) === $desglose, json_encode($servicio->desgloseExcluidos($sms)));
comprobar('desglose correo por motivo exacto', $servicio->desgloseExcluidos($email) === $desglose, json_encode($servicio->desgloseExcluidos($email)));

echo "=== 2. Resumen del envio por la API: cuantos se excluyeron y por que ===\n";

$r = $api('admin_campana', 'POST', '/api/comunicacion/campanas/' . $sms->getKey() . '/enviar');
comprobar('enviar responde 200', $r->status() === 200, $r->content());
$d = $r->decoded()['data'] ?? [];
comprobar('informa el total excluido', ($d['excluidos_sin_autorizacion'] ?? null) === 5, json_encode($d['excluidos_sin_autorizacion'] ?? null));
$motivosApi = (array) ($d['excluidos_por_motivo'] ?? []);
ksort($motivosApi);
ksort($desglose);
comprobar('informa el desglose por motivo', $motivosApi === $desglose, json_encode($d['excluidos_por_motivo'] ?? null));
$mensajeResp = (string) ($r->decoded()['message'] ?? '');
comprobar('el mensaje del resultado lo explica', str_contains($mensajeResp, '5 votante(s) se excluyeron') && str_contains($mensajeResp, 'Se dio de baja de este canal: 1'), $mensajeResp);
$mensajesSms = Mensaje::where('mensajes.campana_comunicacion_id', '=', $sms->getKey())->get();
comprobar('solo se crean 5 mensajes (los autorizados)', count($mensajesSms) === 5, (string) count($mensajesSms));
$votantesConMensaje = array_map(static fn ($m): int => (int) $m->getAttribute('votante_id'), $mensajesSms);
comprobar('y ninguno es de un excluido', array_intersect($votantesConMensaje, [$v['sin'], $v['revocado'], $v['bajasms'], $v['fallecido'], $v['nocontactable'], $v['borrado']]) === []);

echo "=== 3. Cola y trabajador: una baja entre el encolado y el envio frena el mensaje ===\n";

comprobar('hay 5 trabajos en la cola', Queue::pending('mensajes') === 5, (string) Queue::pending('mensajes'));

$firmaTwilio = static function (array $cuerpo): array {
    $o = $cuerpo;
    ksort($o);
    $cad = 'http://localhost:8000/api/webhooks/twilio/entrante';

    foreach ($o as $k => $val) {
        $cad .= $k . $val;
    }

    return ['Accept' => 'application/json', 'X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $cad, 'token-de-prueba-twilio', true))];
};
$smsEntrante = static function (string $de, string $texto) use ($app, $firmaTwilio) {
    $c = ['From' => $de, 'Body' => $texto];

    return $app->handle(Request::create('POST', '/api/webhooks/twilio/entrante', [], $c, $firmaTwilio($c)));
};

// Antes de que el trabajador corra, "ok" responde STOP por SMS (webhook firmado).
$x = $smsEntrante('+573100000001', 'Stop');
comprobar('STOP por SMS responde 200 (TwiML vacio: la plataforma no responde por su cuenta)', $x->status() === 200 && !str_contains($x->content(), '<Message'), $x->content());

$provSms = new ProveedorDoble('sms');
$worker = new Worker(new MensajeriaService($provSms, new ProveedorDoble('email'), new ProveedorDoble('whatsapp')));
$procesados = $worker->trabajar('mensajes', 20);

comprobar('el trabajador proceso los 5 trabajos', $procesados === 5, (string) $procesados);
comprobar('el proveedor NO recibio a quien dio de baja mientras esperaba', !in_array('3100000001', $provSms->destinatarios(), true), json_encode($provSms->destinatarios()));
comprobar('el proveedor recibio exactamente a los otros 4', $igual($provSms->destinatarios(), ['3100000004', '3100000006', '3100000011', '3100000012']), json_encode($provSms->destinatarios()));
$m = Mensaje::where('mensajes.campana_comunicacion_id', '=', $sms->getKey())->where('mensajes.votante_id', '=', $v['ok'])->first();
comprobar('el mensaje frenado queda fallido con la razon (Ley 1581)', $m !== null && (string) $m->getAttribute('estado') === 'fallido' && str_contains((string) $m->getAttribute('error_mensaje'), 'Ley 1581'), (string) ($m?->getAttribute('error_mensaje')));
$sms->refresh();
comprobar('las cifras del envio cuentan 4 enviados y 1 fallido', (int) $sms->getAttribute('total_enviados') === 4 && (int) $sms->getAttribute('total_fallidos') === 1, json_encode([$sms->getAttribute('total_enviados'), $sms->getAttribute('total_fallidos')]));

echo "=== 4. Guarda final con mensajes armados a mano (defensa en profundidad) ===\n";

$provG = ['sms' => new ProveedorDoble('sms'), 'email' => new ProveedorDoble('email'), 'whatsapp' => new ProveedorDoble('whatsapp')];
$mensajeriaG = new MensajeriaService($provG['sms'], $provG['email'], $provG['whatsapp']);

$caso = static function (string $titulo, string $canal, ?int $votanteId, string $destino, bool $debeSalir) use ($provG, $mensajeriaG): void {
    $antes = count($provG[$canal]->enviados);
    $m = Mensaje::create([
        'campana_comunicacion_id' => null, 'votante_id' => $votanteId, 'canal' => $canal, 'destinatario' => $destino,
        'contenido' => 'Hola', 'estado' => 'pendiente',
    ]);
    $salio = $mensajeriaG->entregar($m);
    $m->refresh();
    $nuevos = count($provG[$canal]->enviados) - $antes;

    comprobar(
        $titulo,
        $debeSalir
            ? ($salio && $nuevos === 1 && (string) $m->getAttribute('estado') === 'enviado')
            : (!$salio && $nuevos === 0 && (string) $m->getAttribute('estado') === 'fallido' && str_contains((string) $m->getAttribute('error_mensaje'), 'Ley 1581')),
        json_encode([$salio, $nuevos, $m->getAttribute('estado'), $m->getAttribute('error_mensaje')])
    );
};

$caso('SMS a quien reautorizo: sale', 'sms', $v['reconsiente'], '3100000004', true);
$caso('SMS a quien nunca autorizo: no sale', 'sms', $v['sin'], '3100000002', false);
$caso('SMS a quien revoco la autorizacion general: no sale', 'sms', $v['revocado'], '3100000003', false);
$caso('SMS a quien se dio de baja del canal sms: no sale', 'sms', $v['bajasms'], '3100000005', false);
$caso('SMS a quien solo se dio de baja de correo: sale', 'sms', $v['bajaemail'], '3100000006', true);
$caso('correo a quien se dio de baja de correo: no sale', 'email', $v['bajaemail'], 'bajaemail@ejemplo.test', false);
$caso('correo a quien solo se dio de baja de SMS: sale', 'email', $v['bajasms'], 'bajasms@ejemplo.test', true);
$caso('WhatsApp a quien se dio de baja de WhatsApp: no sale', 'whatsapp', $v['bajawa'], '3100000012', false);
$caso('SMS a un fallecido: no sale', 'sms', $v['fallecido'], '3100000007', false);
$caso('SMS a un no contactable: no sale', 'sms', $v['nocontactable'], '3100000008', false);
$caso('SMS a un titular BORRADO: no sale', 'sms', $v['borrado'], '3100000009', false);
// (mensajes.votante_id es NOT NULL con clave foranea: un mensaje sin titular no se puede ni crear; la guarda lo bloquea igual.)
comprobar('un titular inexistente se bloquea como votante_inexistente', ConsentimientoService::motivoDeExclusion(999999999, 'sms') === 'votante_inexistente');
comprobar('una baja de LLAMADA no frena el SMS pero si la llamada', ConsentimientoService::motivoDeExclusion($v['bajallamada'], 'sms') === null && ConsentimientoService::motivoDeExclusion($v['bajallamada'], 'llamada') === 'baja_canal');

echo "=== 5. Mensaje individual y reenvio (reintento) ===\n";

foreach (['sin' => 'sin_autorizacion', 'revocado' => 'consentimiento_revocado', 'bajasms' => 'baja_canal', 'fallecido' => 'estado_no_contactable'] as $clave => $motivo) {
    $x = $api('admin_campana', 'POST', '/api/comunicacion/mensajes/individual', ['campana_id' => $A, 'votante_id' => $v[$clave], 'canal' => 'sms', 'contenido' => 'Hola']);
    comprobar("individual a {$clave}: 422 con el motivo {$motivo}", $x->status() === 422 && (($x->decoded()['errors']['motivo'][0] ?? null) === $motivo), $x->status() . ' ' . $x->content());
}

$x = $api('admin_campana', 'POST', '/api/comunicacion/mensajes/individual', ['campana_id' => $A, 'votante_id' => $v['bajaemail'], 'canal' => 'email', 'contenido' => 'Hola', 'asunto' => 'Hola']);
comprobar('individual por correo a quien se dio de baja de correo: 422', $x->status() === 422, $x->status() . ' ' . $x->content());
$x = $api('admin_campana', 'POST', '/api/comunicacion/mensajes/individual', ['campana_id' => $A, 'votante_id' => $v['bajasms'], 'canal' => 'email', 'contenido' => 'Hola', 'asunto' => 'Hola']);
comprobar('individual por correo a quien solo se dio de baja de SMS: 201 y con pie de baja', $x->status() === 201 && str_contains((string) ($x->decoded()['data']['contenido'] ?? ''), '/baja/'), $x->status() . ' ' . substr($x->content(), 0, 200));

// Vaciar lo encolado hasta aqui (individual por correo valido) antes de la prueba del reenvio.
(new Worker(new MensajeriaService(new ProveedorDoble('sms'), new ProveedorDoble('email'), new ProveedorDoble('whatsapp'))))->trabajar('mensajes', 50);

$fallido = Mensaje::create([
    'campana_comunicacion_id' => null, 'votante_id' => $v['bajasms'], 'canal' => 'sms', 'destinatario' => '3100000005',
    'contenido' => 'Hola', 'estado' => 'fallido', 'error_mensaje' => 'timeout del proveedor',
]);
$x = $api('admin_campana', 'POST', '/api/comunicacion/mensajes/' . $fallido->getKey() . '/reenviar');
comprobar('el reenvio de un fallido se acepta (queda pendiente en cola)', $x->status() === 200, $x->status() . ' ' . $x->content());
$provReenvio = new ProveedorDoble('sms');
(new Worker(new MensajeriaService($provReenvio, new ProveedorDoble('email'), new ProveedorDoble('whatsapp'))))->trabajar('mensajes', 50);
$fallido->refresh();
comprobar('pero el trabajador no lo entrega a quien se dio de baja del canal', !in_array('3100000005', $provReenvio->destinatarios(), true) && (string) $fallido->getAttribute('estado') === 'fallido' && str_contains((string) $fallido->getAttribute('error_mensaje'), 'Ley 1581'), (string) $fallido->getAttribute('error_mensaje'));

echo "=== 6. Palabras clave de baja (SMS y WhatsApp) ===\n";

$s = new ConsentimientoService();

foreach (['STOP', ' Baja. ', 'NO MÁS', 'no mas', 'Cancelar', '¡Detener!', 'UNSUBSCRIBE', 'darme de baja', 'no'] as $t) {
    comprobar("reconoce \"{$t}\" como baja", $s->esPeticionDeBaja($t));
}

foreach (['no puedo ir manana', 'Hola', 'quiero mas informacion', 'baja la calidad del servicio', ''] as $t) {
    comprobar("no toma \"{$t}\" por una baja", !$s->esPeticionDeBaja($t));
}

Config::set('comunicacion.palabras_baja', ['chao', 'No Más']);
comprobar('la lista es configurable: "CHAO!" ahora es baja y "stop" ya no', $s->esPeticionDeBaja('CHAO!') && $s->esPeticionDeBaja('no mas') && !$s->esPeticionDeBaja('stop'));
Config::set('comunicacion.palabras_baja', ['stop', 'baja', 'no', 'parar', 'cancelar', 'salir', 'detener', 'unsubscribe', 'no mas']);

$ok = Votante::find($v['ok']);
comprobar('STOP por SMS revoco la autorizacion general con fecha y medio sms', (int) $ok->getAttribute('acepta_comunicaciones') === 0 && $ok->getAttribute('consentimiento_revocado_fecha') !== null && (string) $ok->getAttribute('consentimiento_revocado_medio') === 'sms');
$fila = $db->selectOne("SELECT * FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'sms'", [$v['ok']]);
comprobar('y registro la baja del canal sms con medio y palabra', $fila !== null && $fila['medio'] === 'sms' && $fila['palabra'] === 'stop' && $fila['levantada_at'] === null, json_encode($fila));
comprobar('queda en auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'comunicacion.baja' AND entidad_id = ?", [$v['ok']])['n'] === 1);
$smsEntrante('+573100000001', 'STOP');
comprobar('un segundo STOP no duplica la baja (idempotente)', (int) $db->selectOne("SELECT COUNT(*) AS n FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'sms'", [$v['ok']])['n'] === 1);

$entranteWa = static fn (string $de, string $texto): array => ['object' => 'whatsapp_business_account', 'entry' => [[
    'changes' => [['value' => ['messages' => [['id' => 'wamid.' . $de . md5($texto), 'from' => $de, 'text' => ['body' => $texto]]]]]],
]]];
$postWa = static function (array $cuerpo) use ($app, $json) {
    return $app->handle(Request::create('POST', '/api/webhooks/whatsapp/events', [], $cuerpo, $json + [
        'X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', (string) json_encode($cuerpo), 'secreto-de-prueba-whatsapp'),
    ]));
};

$x = $postWa($entranteWa('573100000004', 'No más'));
$rc = Votante::find($v['reconsiente']);
comprobar('"No más" por WhatsApp responde 200 y revoca con medio whatsapp', $x->status() === 200 && (int) $rc->getAttribute('acepta_comunicaciones') === 0 && (string) $rc->getAttribute('consentimiento_revocado_medio') === 'whatsapp', $x->status() . ' ' . $x->content());
comprobar('con baja del canal whatsapp y la palabra normalizada', (string) ($db->selectOne("SELECT palabra FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'whatsapp'", [$v['reconsiente']])['palabra'] ?? '') === 'no mas');
$postWa($entranteWa('573100000011', 'Hola, gracias'));
comprobar('un mensaje normal no da de baja a nadie', (int) Votante::find($v['bajallamada'])->getAttribute('acepta_comunicaciones') === 1);
$cuerpoMal = ['From' => '+573100000011', 'Body' => 'STOP'];
$x = $app->handle(Request::create('POST', '/api/webhooks/twilio/entrante', [], $cuerpoMal, ['Accept' => 'application/json']));
comprobar('un SMS entrante sin firma se rechaza y no revoca', $x->status() === 403 && (int) Votante::find($v['bajallamada'])->getAttribute('acepta_comunicaciones') === 1);

// Queja de correo (SES): revocar() con el medio queja_correo registra la baja del canal email.
$servicioConsent = new ConsentimientoService();
$servicioConsent->revocar(Votante::find($v['bajasms']), 'queja_correo');
comprobar('una queja de correo registra la baja del canal email', BajaComunicacionService::activa($v['bajasms'], 'email'));
$antes = (int) $db->selectOne('SELECT COUNT(*) AS n FROM bajas_comunicacion')['n'];
$servicioConsent->revocar(Votante::find($v['bajasms']), 'queja_correo');
comprobar('repetirla no duplica filas en bajas_comunicacion', (int) $db->selectOne('SELECT COUNT(*) AS n FROM bajas_comunicacion')['n'] === $antes);

echo "=== 7. Correo: pie con enlace de baja firmado y pantalla de confirmacion ===\n";

$envioCorreo = $envioDe('email');
$envioCorreo->update(['contenido' => 'Hola {{nombre}}, gracias por acompanarnos.']);
$servicio->materializar($envioCorreo);
$mc = Mensaje::where('mensajes.campana_comunicacion_id', '=', $envioCorreo->getKey())->where('mensajes.votante_id', '=', $v['bajallamada'])->first();
$cont = (string) ($mc?->getAttribute('contenido') ?? '');
$mt = [];
comprobar('cada correo trae el pie con el enlace de baja', str_contains($cont, 'darte de baja aqui') && preg_match('#/baja/([A-Za-z0-9_\-]+\.[a-f0-9]{40})#', $cont, $mt) === 1, substr($cont, -250));
$token = $mt[1] ?? '';
comprobar('el enlace es absoluto (APP_URL)', str_contains($cont, 'http://localhost:8000/baja/'));
comprobar('el token verifica y trae al titular y el canal', EnlaceBajaService::verificar($token) === ['votante_id' => $v['bajallamada'], 'canal' => 'email'], json_encode(EnlaceBajaService::verificar($token)));
comprobar('un token alterado NO verifica', EnlaceBajaService::verificar(substr($token, 0, -1) . (substr($token, -1) === '0' ? '1' : '0')) === null);
[$cargaB64, $firma] = explode('.', $token);
$otraCarga = rtrim(strtr(base64_encode('v1.' . $v['ok'] . '.email.0'), '+/', '-_'), '=');
comprobar('cambiar el titular conservando la firma NO verifica', EnlaceBajaService::verificar($otraCarga . '.' . $firma) === null);
comprobar('un texto cualquiera NO verifica', EnlaceBajaService::verificar('abc') === null && EnlaceBajaService::verificar('a.b.c') === null);
Config::set('comunicacion.enlace_baja_dias', 1);
$caduca = EnlaceBajaService::generar($v['ok'], 'email', time() - 3 * 86400);
Config::set('comunicacion.enlace_baja_dias', 0);
comprobar('un enlace con vigencia vencida NO verifica', $caduca !== null && EnlaceBajaService::verificar(substr($caduca, strlen('http://localhost:8000/baja/'))) === null);

$mp = $servicio->contenidoParaEnvio('email', 'Hola {{nombre}}. Baja: {{enlace_baja}}', Votante::find($v['ok']));
comprobar('si la plantilla trae {{enlace_baja}} se usa y no se repite el pie', substr_count($mp, '/baja/') === 1 && !str_contains($mp, 'darte de baja aqui'), $mp);
comprobar('el SMS no lleva el enlace y no deja la variable', !str_contains($servicio->contenidoParaEnvio('sms', 'Hola {{enlace_baja}}', Votante::find($v['ok'])), '{{'));

$llave = Config::get('app.key');
Config::set('app.key', '');
comprobar('sin APP_KEY no se genera enlace (no se firma con llave vacia) y el pie no inventa uno', EnlaceBajaService::generar($v['ok']) === null && !str_contains($servicio->contenidoParaEnvio('email', 'Hola', Votante::find($v['ok'])), '/baja/'));
Config::set('app.key', $llave);

$_SESSION = [];
$html = ['Accept' => 'text/html'];
$ver = $app->handle(Request::create('GET', '/baja/' . $token, [], [], $html));
comprobar('GET del enlace muestra la confirmacion y NO da de baja a nadie', $ver->status() === 200 && str_contains($ver->content(), 'Confirmar mi baja') && (int) Votante::find($v['bajallamada'])->getAttribute('acepta_comunicaciones') === 1);
comprobar('la pantalla de baja no trae scripts en linea (CSP)', !preg_match('/<script(?![^>]*\bsrc=)/i', $ver->content()));
$malo = $app->handle(Request::create('GET', '/baja/' . $cargaB64 . '.' . str_repeat('0', 40), [], [], $html));
comprobar('un enlace invalido da 400 con mensaje', $malo->status() === 400 && str_contains($malo->content(), 'Enlace no valido'));
$malPost = $app->handle(Request::create('POST', '/baja/' . $cargaB64 . '.' . str_repeat('0', 40), [], [], $html));
comprobar('un POST con enlace invalido no revoca a nadie', $malPost->status() === 400 && (int) Votante::find($v['bajallamada'])->getAttribute('acepta_comunicaciones') === 1);
$conf = $app->handle(Request::create('POST', '/baja/' . $token, [], [], $html));
$vb = Votante::find($v['bajallamada']);
comprobar('POST confirma: revoca con medio enlace_correo y fecha', $conf->status() === 200 && (int) $vb->getAttribute('acepta_comunicaciones') === 0 && (string) $vb->getAttribute('consentimiento_revocado_medio') === 'enlace_correo' && $vb->getAttribute('consentimiento_revocado_fecha') !== null, $conf->status() . ' ' . substr($conf->content(), 0, 200));
comprobar('y registra la baja del canal email', BajaComunicacionService::activa($v['bajallamada'], 'email'));
$antes = (int) $db->selectOne("SELECT COUNT(*) AS n FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'email'", [$v['bajallamada']])['n'];
$app->handle(Request::create('POST', '/baja/' . $token, [], [], $html));
comprobar('repetir el POST no duplica la baja', (int) $db->selectOne("SELECT COUNT(*) AS n FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'email'", [$v['bajallamada']])['n'] === $antes);
comprobar('a partir de ahi ya no entra a ningun envio', ConsentimientoService::motivoDeExclusion($v['bajallamada'], 'sms') === 'sin_autorizacion');

echo "=== 8. Pantalla de bajas del CRM ===\n";

$entrar = static function (string $rol) use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios'][$rol]->getKey());
};
$form = ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'];

$entrar('operador_call_center');
$x = $app->handle(Request::create('GET', '/votantes/bajas', [], [], $html));
comprobar('el operador (crm.view) ve la pantalla de bajas', $x->status() === 200 && str_contains($x->content(), 'Bajas de comunicacion'), (string) $x->status());
comprobar('lista a quien se dio de baja, por canal y medio', str_contains($x->content(), 'Bajasms') && str_contains($x->content(), 'Mensaje de texto') && str_contains($x->content(), 'Baja general'));
comprobar('NO muestra telefonos ni correos', !str_contains($x->content(), '3100000005') && !str_contains($x->content(), '@ejemplo.test'));
$x = $app->handle(Request::create('GET', '/votantes/bajas', ['canal' => 'whatsapp'], [], $html));
comprobar('el filtro por canal solo trae las de WhatsApp', str_contains($x->content(), 'Bajawa') && !str_contains($x->content(), 'Bajasms'), (string) $x->status());
$x = $app->handle(Request::create('GET', '/votantes/bajas', ['canal' => 'todos'], [], $html));
comprobar('el filtro "baja general" trae las revocaciones del consentimiento', str_contains($x->content(), 'Revocado') && str_contains($x->content(), 'Reconsiente') && !str_contains($x->content(), 'Bajawa'));
$hoy = Dates::today();
$x = $app->handle(Request::create('GET', '/votantes/bajas', ['desde' => $hoy, 'hasta' => $hoy, 'canal' => 'llamada'], [], $html));
comprobar('el filtro por fecha y canal llamada trae la baja de llamada de hoy', str_contains($x->content(), 'Bajallamada'));
$x = $app->handle(Request::create('GET', '/votantes/bajas', ['desde' => '2000-01-01', 'hasta' => '2000-01-02'], [], $html));
comprobar('un rango sin bajas muestra el vacio', str_contains($x->content(), 'No hay bajas con esos filtros'));
$x = $app->handle(Request::create('GET', '/votantes/bajas', ['q' => '7000000005'], [], $html));
comprobar('buscar por documento', str_contains($x->content(), 'Bajasms') && !str_contains($x->content(), 'Bajawa'));

$x = $app->handle(Request::create('GET', '/votantes/bajas/exportar', [], [], $html));
comprobar('el operador NO puede exportar (403)', $x->status() === 403, (string) $x->status());

$entrar('admin_campana');
$x = $app->handle(Request::create('GET', '/votantes/bajas/exportar', [], [], $html));
$csv = $x->content();
comprobar('el administrador exporta el CSV', $x->status() === 200 && str_contains($x->headers()['Content-Type'] ?? '', 'text/csv') && str_contains($csv, 'Documento') && str_contains($csv, 'Bajasms'), (string) $x->status());
comprobar('el CSV no lleva telefonos ni correos', !preg_match('/31000000\d\d/', $csv) && !str_contains($csv, '@ejemplo.test'));
comprobar('la exportacion queda en auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'comunicacion.exportar_bajas'")['n'] === 1);

$bajaId = (int) $db->selectOne("SELECT id FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'sms' AND levantada_at IS NULL", [$v['bajasms']])['id'];
$sinToken = $app->handle(Request::create('POST', '/votantes/bajas/' . $bajaId . '/levantar', [], [], $form));
comprobar('levantar sin token CSRF no hace nada', BajaComunicacionService::activa($v['bajasms'], 'sms') && $sinToken->status() === 302, (string) $sinToken->status());
$entrar('operador_call_center');
$tokenOp = Session::token();
$x = $app->handle(Request::create('POST', '/votantes/bajas/' . $bajaId . '/levantar', [], ['_token' => $tokenOp], $form));
comprobar('el operador NO puede levantar una baja (403)', $x->status() === 403 && BajaComunicacionService::activa($v['bajasms'], 'sms'), (string) $x->status());

$entrar('admin_campana');
$token = Session::token();
$x = $app->handle(Request::create('POST', '/votantes/bajas/' . $bajaId . '/levantar', [], ['_token' => $token], $form));
comprobar('el administrador levanta la baja (redirige)', $x->status() === 302 && !BajaComunicacionService::activa($v['bajasms'], 'sms'), (string) $x->status());
$fila = $db->selectOne('SELECT levantada_at, levantada_por FROM bajas_comunicacion WHERE id = ?', [$bajaId]);
comprobar('queda con fecha y usuario, sin borrar la fila', $fila !== null && $fila['levantada_at'] !== null && (int) $fila['levantada_por'] === $adminId);
comprobar('queda en auditoria', (int) $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'comunicacion.baja_levantada'")['n'] === 1);
comprobar('levantarla de nuevo no hace nada', !$bajas->levantar($A, $bajaId, $adminId));

// Aislamiento por campana: el admin de B no ve ni levanta bajas de A.
$_SESSION = [];
Session::login((int) $e['adminB']->getKey());
$tokenB = Session::token();
$x = $app->handle(Request::create('GET', '/votantes/bajas', [], [], $html));
comprobar('el admin de OTRA campana no ve las bajas de A', $x->status() === 200 && !str_contains($x->content(), 'Bajawa') && str_contains($x->content(), 'No hay bajas'), (string) $x->status());
$otraBaja = (int) $db->selectOne("SELECT id FROM bajas_comunicacion WHERE votante_id = ? AND canal = 'whatsapp'", [$v['bajawa']])['id'];
$app->handle(Request::create('POST', '/votantes/bajas/' . $otraBaja . '/levantar', [], ['_token' => $tokenB], $form));
comprobar('ni puede levantar una baja de A', BajaComunicacionService::activa($v['bajawa'], 'whatsapp'));
$x = $app->handle(Request::create('GET', '/votantes/bajas/exportar', [], [], $html));
comprobar('y su exportacion no trae filas de A', !str_contains($x->content(), 'Bajawa'));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
