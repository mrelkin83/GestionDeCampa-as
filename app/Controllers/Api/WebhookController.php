<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Models\Mensaje;
use App\Services\ComunicacionService;
use App\Services\ConsentimientoService;

/**
 * Acuses de los proveedores de mensajeria: Twilio (SMS), AWS SES (correo)
 * y WhatsApp Business.
 *
 * Son rutas publicas -las llama el proveedor, no un usuario-, asi que la
 * autenticacion es la firma criptografica de cada peticion. Todas fallan
 * cerradas: sin credencial configurada o con firma invalida se responde
 * 403 y no se toca nada.
 */
final class WebhookController extends Controller
{
    public function __construct(
        private readonly ComunicacionService $comunicacion = new ComunicacionService(),
        private readonly ConsentimientoService $consentimiento = new ConsentimientoService()
    ) {
    }

    // -----------------------------------------------------------------
    // Twilio (SMS)
    // -----------------------------------------------------------------

    public function twilioSMS(Request $request): Response
    {
        if (!$this->firmaTwilioValida($request)) {
            Logger::warning('Firma de Twilio invalida en el webhook de SMS', ['ip' => $request->ip()]);

            return Response::json(['error' => 'Invalid signature'], 403);
        }

        $sid = $request->input('MessageSid');
        $estado = $request->input('MessageStatus');

        if (!is_string($sid) || $sid === '' || !is_string($estado) || $estado === '') {
            return Response::json(['error' => 'Invalid webhook data'], 400);
        }

        $mensaje = Mensaje::porIdExterno($sid, 'twilio');

        if ($mensaje === null) {
            Logger::warning('Mensaje no encontrado para el SID de Twilio', ['sid' => $sid]);

            return Response::json(['status' => 'not_found'], 404);
        }

        $this->comunicacion->aplicarAcuse($mensaje, $this->eventoTwilio($estado), [
            'twilio_status' => $estado,
            'error_code' => $request->input('ErrorCode'),
            'error' => $request->input('ErrorMessage'),
            'price' => $request->input('Price'),
            'price_unit' => $request->input('PriceUnit'),
        ]);

        return Response::json(['status' => 'success']);
    }

    /**
     * SMS entrante de Twilio. Si el texto es una peticion de baja (STOP,
     * BAJA, NO MAS...; lista en config/comunicacion.php), se revoca la
     * autorizacion del titular (Ley 1581), se registra la baja del canal sms
     * y queda en auditoria. Responde TwiML vacio: la confirmacion al usuario
     * (Twilio responde a STOP por su cuenta) no la manda la plataforma.
     */
    public function twilioEntrante(Request $request): Response
    {
        if (!$this->firmaTwilioValida($request)) {
            Logger::warning('Firma de Twilio invalida en el webhook de SMS entrante', ['ip' => $request->ip()]);

            return Response::json(['error' => 'Invalid signature'], 403);
        }

        $de = $request->input('From');
        $texto = $request->input('Body');

        if (is_string($de) && is_string($texto) && $this->consentimiento->esPeticionDeBaja($texto)) {
            $cambiados = $this->consentimiento->revocarPorTelefono($de, 'sms', ConsentimientoService::normalizarTexto($texto));
            Logger::info('Baja por SMS', ['votantes' => $cambiados]);
        }

        return Response::make('<?xml version="1.0" encoding="UTF-8"?><Response></Response>')
            ->header('Content-Type', 'text/xml');
    }

    // -----------------------------------------------------------------
    // AWS SES (correo), por notificaciones SNS
    // -----------------------------------------------------------------

    public function sesEvents(Request $request): Response
    {
        // Barreras baratas ANTES de descargar ningun certificado: tema autorizado
        // (lista blanca; sin configurar se rechaza todo) y sobre reciente.
        $permitidos = array_values(array_filter(array_map('trim', explode(',', (string) Config::get('services.ses.topic_arn', '')))));
        $rechazo = self::rechazoSobreSns(
            (string) ($request->input('TopicArn') ?? ''),
            (string) ($request->input('Timestamp') ?? ''),
            $permitidos,
            time()
        );

        if ($rechazo !== null) {
            Logger::warning('Sobre SNS rechazado en el webhook de SES', ['motivo' => $rechazo, 'ip' => $request->ip()]);

            return Response::json(['error' => 'Rejected'], 403);
        }

        if (!$this->firmaSnsValida($request)) {
            Logger::warning('Firma SNS invalida en el webhook de SES', ['ip' => $request->ip()]);

            return Response::json(['error' => 'Invalid signature'], 403);
        }

        $tipo = (string) ($request->input('Type') ?? $request->header('x-amz-sns-message-type') ?? '');

        // Repeticion de un sobre ya procesado (replay): se acusa recibo sin reprocesar.
        if (!self::registrarMessageIdSns((string) $request->input('MessageId'))) {
            return Response::json(['status' => 'duplicate']);
        }

        if ($tipo === 'SubscriptionConfirmation') {
            return $this->confirmarSuscripcionSns($request);
        }

        $sobre = json_decode((string) $request->input('Message'), true);

        if (!is_array($sobre)) {
            return Response::json(['error' => 'Invalid SNS message'], 400);
        }

        $tipoEvento = $sobre['eventType'] ?? null;

        if (!is_string($tipoEvento) || $tipoEvento === '') {
            return Response::json(['error' => 'Missing event type'], 400);
        }

        $idExterno = $sobre['mail']['messageId'] ?? null;

        if (!is_string($idExterno) || $idExterno === '') {
            return Response::json(['status' => 'ignored']);
        }

        $mensaje = Mensaje::porIdExterno($idExterno, 'ses');

        if ($mensaje === null) {
            return Response::json(['status' => 'not_found'], 404);
        }

        // Apertura y click no son estados de entrega: el servicio los
        // registra con sus fechas y contadores sin tocar 'estado'.
        [$evento, $metadata] = match ($tipoEvento) {
            'Delivery' => ['entregado', ['ses_delivery' => $sobre['delivery'] ?? null]],
            'Bounce' => ['rebotado', [
                'bounce_type' => $sobre['bounce']['bounceType'] ?? 'Unknown',
                'bounce_subtype' => $sobre['bounce']['bounceSubType'] ?? null,
                'error' => 'Email bounce: ' . (string) ($sobre['bounce']['bounceType'] ?? 'Unknown'),
            ]],
            'Complaint' => ['queja', ['complaint' => $sobre['complaint'] ?? null]],
            'Open' => ['abierto', ['open_data' => $sobre['open'] ?? null]],
            'Click' => ['click', ['click_data' => $sobre['click'] ?? null]],
            default => [null, []],
        };

        if ($evento === null) {
            Logger::info('Evento de SES no manejado', ['tipo' => $tipoEvento]);

            return Response::json(['status' => 'ignored']);
        }

        if ($evento === 'queja') {
            Logger::warning('Queja recibida de SES', ['mensaje_id' => $mensaje->getKey()]);

            // Marcar un correo como no deseado equivale a revocar la
            // autorizacion (Ley 1581).
            $votanteId = $mensaje->getAttribute('votante_id');
            $votante = $votanteId === null ? null : \App\Models\Votante::find((int) $votanteId);

            if ($votante !== null) {
                $this->consentimiento->revocar($votante, 'queja_correo');
            }
        }

        $this->comunicacion->aplicarAcuse($mensaje, $evento, $metadata);

        return Response::json(['status' => 'success']);
    }

    // -----------------------------------------------------------------
    // WhatsApp Business
    // -----------------------------------------------------------------

    public function whatsappEvents(Request $request): Response
    {
        // Verificacion del webhook: Meta llama por GET y espera que se le
        // devuelva el reto en texto plano.
        if ($request->isMethod('GET')) {
            $tokenEsperado = Config::get('services.whatsapp.verify_token');
            $token = $request->query('hub_verify_token');
            $reto = $request->query('hub_challenge');

            if (!is_string($tokenEsperado) || $tokenEsperado === '') {
                return Response::make('Forbidden', 403);
            }

            if ($request->query('hub_mode') === 'subscribe'
                && is_string($token)
                && hash_equals($tokenEsperado, $token)
                && is_string($reto)
            ) {
                return Response::make($reto);
            }

            return Response::make('Forbidden', 403);
        }

        if (!$this->firmaWhatsAppValida($request)) {
            Logger::warning('Firma de WhatsApp invalida en el webhook', ['ip' => $request->ip()]);

            return Response::json(['error' => 'Invalid signature'], 403);
        }

        $entradas = $request->input('entry');

        if (!is_array($entradas) || $entradas === []) {
            return Response::json(['error' => 'Invalid webhook data'], 400);
        }

        foreach ($entradas as $entrada) {
            foreach ((array) ($entrada['changes'] ?? []) as $cambio) {
                $valor = $cambio['value'] ?? null;

                if (!is_array($valor)) {
                    continue;
                }

                foreach ((array) ($valor['statuses'] ?? []) as $estado) {
                    $this->aplicarEstadoWhatsApp((array) $estado);
                }

                // Los mensajes entrantes se registran; el unico que se
                // atiende es la peticion de baja (STOP, BAJA, NO...), que
                // revoca la autorizacion del titular (Ley 1581).
                foreach ((array) ($valor['messages'] ?? []) as $entrante) {
                    $entrante = (array) $entrante;

                    Logger::info('Mensaje entrante de WhatsApp', [
                        'id' => $entrante['id'] ?? null,
                    ]);

                    $texto = $entrante['text']['body'] ?? ($entrante['button']['text'] ?? null);
                    $de = $entrante['from'] ?? null;

                    if (is_string($texto) && is_string($de) && $this->consentimiento->esPeticionDeBaja($texto)) {
                        $this->consentimiento->revocarPorTelefono($de, 'whatsapp', ConsentimientoService::normalizarTexto($texto));
                    }
                }
            }
        }

        return Response::json(['status' => 'success']);
    }

    /** @param array<string, mixed> $estado */
    private function aplicarEstadoWhatsApp(array $estado): void
    {
        $idExterno = $estado['id'] ?? null;
        $tipo = $estado['status'] ?? null;

        if (!is_string($idExterno) || $idExterno === '' || !is_string($tipo) || $tipo === '') {
            return;
        }

        $mensaje = Mensaje::porIdExterno($idExterno, 'whatsapp');

        if ($mensaje === null) {
            return;
        }

        $evento = match ($tipo) {
            'sent' => 'enviado',
            'delivered' => 'entregado',
            // 'read' es equivalente a la apertura de un correo.
            'read' => 'abierto',
            'failed' => 'fallido',
            default => 'enviado',
        };

        $this->comunicacion->aplicarAcuse($mensaje, $evento, [
            'whatsapp_status' => $tipo,
            'timestamp' => $estado['timestamp'] ?? null,
            'error' => $estado['errors'][0]['title'] ?? null,
        ]);
    }

    // -----------------------------------------------------------------
    // Firmas
    // -----------------------------------------------------------------

    /**
     * Firma de Twilio: HMAC-SHA1, con la clave del token de la cuenta,
     * sobre la URL completa seguida de los parametros del formulario
     * ordenados por nombre y concatenados como nombre+valor.
     */
    private function firmaTwilioValida(Request $request): bool
    {
        $token = Config::get('services.twilio.auth_token');
        $firma = $request->header('X-Twilio-Signature');

        if (!is_string($token) || $token === '' || !is_string($firma) || $firma === '') {
            return false;
        }

        $parametros = $request->all();
        ksort($parametros);

        $cadena = $this->urlDeLaPeticion($request);

        foreach ($parametros as $nombre => $valor) {
            $cadena .= $nombre . (is_scalar($valor) ? (string) $valor : '');
        }

        $esperada = base64_encode(hash_hmac('sha1', $cadena, $token, true));

        return hash_equals($esperada, $firma);
    }

    /**
     * Firma del sobre SNS: se descarga el certificado X.509 que indica
     * SigningCertURL -restringido a hosts oficiales de AWS, para que una
     * URL falsificada no sirva de puente hacia la red interna- y se
     * verifica la firma contra la cadena canonica de AWS.
     */
    private function firmaSnsValida(Request $request): bool
    {
        $tipo = $request->input('Type');
        $certUrl = $request->input('SigningCertURL');
        $firma = $request->input('Signature');
        $version = (string) ($request->input('SignatureVersion') ?? '1');

        if (!is_string($tipo) || !is_string($certUrl) || !is_string($firma)) {
            return false;
        }

        if (!$this->urlDeAwsSns($certUrl)) {
            return false;
        }

        $cadena = $this->cadenaCanonicaSns($request, $tipo);

        if ($cadena === null) {
            return false;
        }

        $certificado = $this->descargar($certUrl);

        if ($certificado === null) {
            return false;
        }

        $clave = openssl_pkey_get_public($certificado);

        if ($clave === false) {
            return false;
        }

        $firmaBinaria = base64_decode($firma, true);

        if ($firmaBinaria === false) {
            return false;
        }

        $algoritmo = $version === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($cadena, $firmaBinaria, $clave, $algoritmo) === 1;
    }

    /**
     * Firma de WhatsApp: HMAC-SHA256 del cuerpo crudo con el secreto de la
     * aplicacion de Meta.
     */
    private function firmaWhatsAppValida(Request $request): bool
    {
        $secreto = Config::get('services.whatsapp.app_secret');
        $cabecera = $request->header('X-Hub-Signature-256');

        if (!is_string($secreto) || $secreto === ''
            || !is_string($cabecera) || !str_starts_with($cabecera, 'sha256=')
        ) {
            return false;
        }

        $esperada = hash_hmac('sha256', $request->rawBody(), $secreto);

        return hash_equals($esperada, substr($cabecera, 7));
    }

    /**
     * Cadena canonica que firma SNS, con el orden exacto de campos que
     * exige AWS para cada tipo de sobre.
     */
    private function cadenaCanonicaSns(Request $request, string $tipo): ?string
    {
        if ($tipo === 'Notification') {
            $campos = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];
        } elseif (in_array($tipo, ['SubscriptionConfirmation', 'UnsubscribeConfirmation'], true)) {
            $campos = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        } else {
            return null;
        }

        $cadena = '';

        foreach ($campos as $campo) {
            if (!$request->has($campo)) {
                // 'Subject' es opcional y se omite de la firma si no viene.
                if ($campo === 'Subject') {
                    continue;
                }

                return null;
            }

            $cadena .= $campo . "\n" . (string) $request->input($campo) . "\n";
        }

        return $cadena;
    }

    private function confirmarSuscripcionSns(Request $request): Response
    {
        $url = $request->input('SubscribeURL');

        if (!is_string($url) || !$this->urlDeAwsSns($url)) {
            Logger::warning('SubscribeURL de SNS rechazada: no es una URL oficial de AWS', ['url' => $url]);

            return Response::json(['error' => 'Invalid subscribe URL'], 400);
        }

        if ($this->descargar($url) === null) {
            return Response::json(['error' => 'Could not confirm subscription'], 502);
        }

        Logger::info('Suscripcion SNS confirmada');

        return Response::json(['status' => 'subscribed']);
    }

    /** Antiguedad maxima aceptada de un sobre SNS, en segundos. */
    public const SNS_VENTANA_SEGUNDOS = 900;

    /**
     * Motivo por el que un sobre SNS no se acepta, o null si pasa.
     *
     * @param list<string> $topicsPermitidos ARN autorizados (services.ses.topic_arn)
     */
    public static function rechazoSobreSns(string $topicArn, string $timestamp, array $topicsPermitidos, int $ahora): ?string
    {
        if ($topicsPermitidos === []) {
            return 'topic_arn_no_configurado';
        }

        if ($topicArn === '' || !in_array($topicArn, $topicsPermitidos, true)) {
            return 'topic_no_autorizado';
        }

        $momento = $timestamp === '' ? false : strtotime($timestamp);

        if ($momento === false) {
            return 'timestamp_invalido';
        }

        if (abs($ahora - $momento) > self::SNS_VENTANA_SEGUNDOS) {
            return 'timestamp_fuera_de_ventana';
        }

        return null;
    }

    /**
     * Registra un MessageId de SNS. Devuelve false si ya se habia visto dentro
     * de la ventana (duplicado). Creacion atomica de archivo en storage/cache/sns.
     */
    public static function registrarMessageIdSns(string $messageId, ?int $ahora = null): bool
    {
        if ($messageId === '') {
            return false;
        }

        $ahora ??= time();
        $dir = \App\Core\App::instance()->storagePath('cache/sns');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $archivo = $dir . '/' . hash('sha256', $messageId) . '.seen';
        $ttl = self::SNS_VENTANA_SEGUNDOS * 2;

        if (is_file($archivo)) {
            if ($ahora - (int) @filemtime($archivo) < $ttl) {
                return false;
            }

            @unlink($archivo);
        }

        $h = @fopen($archivo, 'x');

        if ($h === false) {
            return false;
        }

        fclose($h);
        @touch($archivo, $ahora);

        // Limpieza oportunista de marcas vencidas.
        if (random_int(1, 50) === 1) {
            foreach (glob($dir . '/*.seen') ?: [] as $viejo) {
                if ($ahora - (int) @filemtime($viejo) >= $ttl) {
                    @unlink($viejo);
                }
            }
        }

        return true;
    }

    /** Solo hosts de SNS: evita que una URL falsificada sirva de puente. */
    private function urlDeAwsSns(string $url): bool
    {
        $partes = parse_url($url);

        if ($partes === false || ($partes['scheme'] ?? '') !== 'https' || ($partes['host'] ?? '') === '') {
            return false;
        }

        return preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com$/', (string) $partes['host']) === 1;
    }

    /** Descarga una URL ya validada. Devuelve null si no se pudo leer. */
    private function descargar(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            if ($curl === false) {
                return null;
            }

            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $cuerpo = curl_exec($curl);
            $estado = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);

            return is_string($cuerpo) && $estado >= 200 && $estado < 300 ? $cuerpo : null;
        }

        $contexto = stream_context_create(['http' => ['timeout' => 5, 'follow_location' => 0]]);
        $cuerpo = @file_get_contents($url, false, $contexto);

        return is_string($cuerpo) && $cuerpo !== '' ? $cuerpo : null;
    }

    /**
     * URL que el proveedor llamo, reconstruida desde la configuracion. El
     * sistema anterior usaba el helper de peticion del framework; aqui se
     * compone con app.url, que es la misma que se registra en el proveedor.
     */
    private function urlDeLaPeticion(Request $request): string
    {
        return rtrim((string) Config::get('app.url', ''), '/') . $request->path();
    }

    /** Traduce el estado de Twilio al evento interno. */
    private function eventoTwilio(string $estado): string
    {
        return match ($estado) {
            'delivered' => 'entregado',
            'sent' => 'enviado',
            'failed', 'undelivered' => 'fallido',
            default => 'enviado',
        };
    }
}
