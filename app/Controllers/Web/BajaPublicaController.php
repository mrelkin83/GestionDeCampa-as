<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Votante;
use App\Services\BajaComunicacionService;
use App\Services\ConsentimientoService;
use App\Services\EnlaceBajaService;

/**
 * Baja del titular desde el enlace de un correo (ruta PUBLICA: la autenticidad la da la firma del enlace).
 *
 * GET muestra la confirmacion (no cambia nada: un antivirus o la vista previa del correo no dan de baja a nadie);
 * POST aplica la baja: revoca la autorizacion del titular y registra la baja del canal de correo, con fecha, medio
 * ("enlace_correo") y auditoria. Es la misma regla que usan el webhook de SMS/WhatsApp y la queja de SES.
 */
final class BajaPublicaController extends WebController
{
    public function ver(Request $request, string $token): Response
    {
        $datos = EnlaceBajaService::verificar($token);
        $votante = $datos === null ? null : Votante::find($datos['votante_id']);

        if ($datos === null || $votante === null) {
            return $this->pagina(['estado' => 'invalido', 'token' => ''], 400);
        }

        return $this->pagina(['estado' => 'confirmar', 'token' => $token, 'nombre' => (string) $votante->getAttribute('primer_nombre')]);
    }

    public function confirmar(Request $request, string $token): Response
    {
        $datos = EnlaceBajaService::verificar($token);
        $votante = $datos === null ? null : Votante::find($datos['votante_id']);

        if ($datos === null || $votante === null) {
            return $this->pagina(['estado' => 'invalido', 'token' => ''], 400);
        }

        $consentimiento = new ConsentimientoService();

        if (ConsentimientoService::puedeRecibir($votante)) {
            $consentimiento->revocar($votante, 'enlace_correo');
        } else {
            // Ya estaba sin autorizacion: solo se deja constancia del canal (idempotente).
            (new BajaComunicacionService())->registrar((int) $votante->getKey(), $datos['canal'], 'enlace_correo');
        }

        return $this->pagina(['estado' => 'hecho', 'token' => '']);
    }

    /** @param array<string, mixed> $datos */
    private function pagina(array $datos, int $codigo = 200): Response
    {
        return Response::html(View::render('pages/baja/confirmar', $datos + ['flash' => [], 'old' => [], 'errores' => []]), $codigo);
    }
}
