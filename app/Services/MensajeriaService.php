<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Dates;
use App\Models\Mensaje;
use App\Models\Votante;

/**
 * Entrega un mensaje por el canal que le corresponde.
 *
 * Es la pieza que el proceso trabajador ejecuta por cada trabajo de la
 * cola: elige el proveedor segun el canal, le pide el envio y traduce el
 * resultado a los campos del mensaje y a las cifras del envio masivo.
 */
final class MensajeriaService
{
    /** @var array<string, ProveedorMensajeria> */
    private array $proveedores;

    public function __construct(
        ?ProveedorMensajeria $sms = null,
        ?ProveedorMensajeria $email = null,
        ?ProveedorMensajeria $whatsapp = null,
        private readonly ComunicacionService $comunicacion = new ComunicacionService()
    ) {
        $this->proveedores = [
            'sms' => $sms ?? new TwilioService(),
            'email' => $email ?? new SesService(),
            'whatsapp' => $whatsapp ?? new WhatsAppService(),
        ];
    }

    /**
     * Entrega el mensaje y devuelve si salio.
     *
     * Un mensaje que ya no esta pendiente no se reenvia: la cola puede
     * repetir un trabajo si el proceso murio entre el envio y el apunte, y
     * duplicar un SMS cuesta dinero.
     */
    public function entregar(Mensaje $mensaje): bool
    {
        $estado = (string) $mensaje->getAttribute('estado');

        if ($estado !== 'pendiente') {
            return false;
        }

        $canal = (string) $mensaje->getAttribute('canal');
        $proveedor = $this->proveedores[$canal] ?? null;

        if ($proveedor === null) {
            $this->marcarFallido($mensaje, "Canal sin proveedor: {$canal}");

            return false;
        }

        // Ley 1581: la autorizacion se revisa tambien al salir, no solo al
        // crear el mensaje. Si el titular se dio de baja mientras el
        // mensaje esperaba en la cola, no se envia.
        $votanteId = $mensaje->getAttribute('votante_id');
        $votante = $votanteId === null ? null : Votante::find((int) $votanteId);

        if ($votante !== null && !ConsentimientoService::puedeRecibir($votante)) {
            $this->marcarFallido($mensaje, 'No enviado: el titular no tiene autorizacion vigente para recibir comunicaciones (Ley 1581).');

            return false;
        }

        // Se marca en transito antes de salir: si el proceso muere durante
        // el envio, el mensaje no vuelve a intentarse a ciegas.
        $mensaje->update(['estado' => 'enviando', 'proveedor' => $proveedor->nombre()]);

        $resultado = $proveedor->enviar(
            (string) $mensaje->getAttribute('destinatario'),
            (string) $mensaje->getAttribute('contenido'),
            $mensaje->getAttribute('asunto')
        );

        if (!$resultado->correcto) {
            $this->marcarFallido($mensaje, (string) $resultado->error, $resultado->metadata);

            return false;
        }

        $mensaje->update([
            'estado' => 'enviado',
            'fecha_envio' => Dates::nowString(),
            'mensaje_id_externo' => $resultado->idExterno,
            'costo' => $resultado->costo,
            'error_mensaje' => null,
            'metadata_proveedor' => $resultado->metadata,
        ]);

        $this->recalcular($mensaje);

        return true;
    }

    /** Indica si el canal tiene proveedor configurado. */
    public function canalDisponible(string $canal): bool
    {
        return ($this->proveedores[$canal] ?? null)?->disponible() ?? false;
    }

    /** @param array<string, mixed> $metadata */
    private function marcarFallido(Mensaje $mensaje, string $error, array $metadata = []): void
    {
        $mensaje->update([
            'estado' => 'fallido',
            'error_mensaje' => $error,
            'metadata_proveedor' => $metadata,
        ]);

        $this->recalcular($mensaje);
    }

    private function recalcular(Mensaje $mensaje): void
    {
        $envioId = $mensaje->getAttribute('campana_comunicacion_id');

        if ($envioId !== null) {
            $this->comunicacion->recalcularEnvio((int) $envioId);
        }
    }
}
