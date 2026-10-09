<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Http;
use App\Core\Logger;

/**
 * Envio por WhatsApp Business, contra la API Graph de Meta.
 *
 * Meta solo permite texto libre dentro de la ventana de 24 horas desde el
 * ultimo mensaje del usuario; fuera de ella exige una plantilla aprobada.
 * Aqui se envia texto, que es lo que hacia el sistema anterior, y si Meta
 * lo rechaza por la ventana el mensaje queda fallido con ese motivo, que
 * es informacion util y no un fallo silencioso.
 */
final class WhatsAppService implements ProveedorMensajeria
{
    public function nombre(): string
    {
        return 'whatsapp';
    }

    public function disponible(): bool
    {
        return $this->credencial('phone_number_id') !== null
            && $this->credencial('access_token') !== null;
    }

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio
    {
        if (!$this->disponible()) {
            Logger::warning('WhatsApp sin credenciales: el mensaje no se envia');

            return ResultadoEnvio::fallo('WhatsApp no esta configurado.');
        }

        $version = (string) (Config::get('services.whatsapp.api_version') ?? 'v21.0');
        $telefono = (string) $this->credencial('phone_number_id');

        $respuesta = Http::postJson(
            "https://graph.facebook.com/{$version}/{$telefono}/messages",
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $this->normalizar($destinatario),
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => $contenido],
            ],
            ['Authorization' => 'Bearer ' . ((string) $this->credencial('access_token'))]
        );

        if (!$respuesta->ok()) {
            return ResultadoEnvio::fallo($respuesta->mensajeError());
        }

        $datos = $respuesta->json();
        $idExterno = $datos['messages'][0]['id'] ?? null;

        if (!is_string($idExterno) || $idExterno === '') {
            return ResultadoEnvio::fallo('WhatsApp no devolvio el identificador del mensaje.');
        }

        return ResultadoEnvio::exito($idExterno, 0.0, [
            'whatsapp_contacto' => $datos['contacts'][0]['wa_id'] ?? null,
        ]);
    }

    /**
     * Meta espera el numero en formato internacional sin signos. Si no
     * trae indicativo se asume Colombia, que es el pais de la plataforma.
     */
    private function normalizar(string $telefono): string
    {
        $digitos = (string) preg_replace('/\D+/', '', $telefono);

        if ($digitos === '') {
            return $telefono;
        }

        // Un movil colombiano son 10 digitos y empieza por 3.
        if (strlen($digitos) === 10 && str_starts_with($digitos, '3')) {
            return '57' . $digitos;
        }

        return $digitos;
    }

    private function credencial(string $clave): ?string
    {
        $valor = Config::get('services.whatsapp.' . $clave);

        return is_string($valor) && $valor !== '' ? $valor : null;
    }
}
