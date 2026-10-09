<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Http;
use App\Core\Logger;

/**
 * Envio de SMS por Twilio.
 *
 * Habla directamente con la API REST en lugar de usar el SDK: es una sola
 * peticion con autenticacion basica y un formulario, y el SDK arrastraba
 * su propio arbol de dependencias.
 *
 * Sin credenciales configuradas el servicio se declara inactivo y lo
 * registra, en vez de intentar enviar con datos vacios.
 */
final class TwilioService implements ProveedorMensajeria
{
    private const API = 'https://api.twilio.com/2010-04-01';

    public function nombre(): string
    {
        return 'twilio';
    }

    public function disponible(): bool
    {
        return $this->credencial('account_sid') !== null
            && $this->credencial('auth_token') !== null
            && $this->credencial('from') !== null;
    }

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio
    {
        if (!$this->disponible()) {
            Logger::warning('Twilio sin credenciales: el SMS no se envia');

            return ResultadoEnvio::fallo('Twilio no esta configurado.');
        }

        $sid = (string) $this->credencial('account_sid');

        $campos = [
            'To' => $destinatario,
            'From' => (string) $this->credencial('from'),
            'Body' => $contenido,
        ];

        // El acuse de entrega llega a nuestro webhook; sin esta URL el
        // mensaje se queda para siempre en 'enviado'.
        $callback = $this->credencial('status_callback');

        if ($callback !== null) {
            $campos['StatusCallback'] = $callback;
        }

        $respuesta = Http::postForm(
            self::API . '/Accounts/' . rawurlencode($sid) . '/Messages.json',
            $campos,
            [],
            $sid . ':' . ((string) $this->credencial('auth_token'))
        );

        if (!$respuesta->ok()) {
            return ResultadoEnvio::fallo($respuesta->mensajeError());
        }

        $datos = $respuesta->json();
        $idExterno = $datos['sid'] ?? null;

        if (!is_string($idExterno) || $idExterno === '') {
            return ResultadoEnvio::fallo('Twilio no devolvio el identificador del mensaje.');
        }

        // El precio llega en negativo (es un cargo) y puede venir nulo si
        // todavia no esta calculado.
        $precio = $datos['price'] ?? null;

        return ResultadoEnvio::exito(
            $idExterno,
            is_numeric($precio) ? abs((float) $precio) : 0.0,
            ['twilio_status' => $datos['status'] ?? null]
        );
    }

    private function credencial(string $clave): ?string
    {
        $valor = Config::get('services.twilio.' . $clave);

        return is_string($valor) && $valor !== '' ? $valor : null;
    }
}
