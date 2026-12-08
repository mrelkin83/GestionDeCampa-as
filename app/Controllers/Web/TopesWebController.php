<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\TopeLegal;
use App\Services\Auditoria;
use App\Services\Finanzas\ControlTopesService;

/**
 * /finanzas/topes: la campana digita el tope de gastos y los limites de donacion, con la fuente normativa
 * (texto libre) y su fecha. La plataforma NO trae valores ni cita resoluciones: lo que se guarda es lo que
 * la campana escribe. Permiso finanzas.topes.
 */
final class TopesWebController extends WebController
{
    public function ver(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $control = new ControlTopesService();

        return $this->vista($request, 'pages/finanzas/topes', [
            'titulo' => 'Topes',
            'tope' => $campanaId === null ? null : TopeLegal::deCampana($campanaId),
            'gastos' => $campanaId === null ? null : $control->consumoGastos($campanaId),
            'donaciones' => $campanaId === null ? null : $control->consumoDonaciones($campanaId),
            'bloqueoDuro' => ControlTopesService::bloqueoDuro(),
            'umbrales' => ControlTopesService::umbrales(),
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/finanzas/topes', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'tope_gastos' => 'nullable|numeric|min:0',
            'tope_donaciones_individuales' => 'nullable|numeric|min:0',
            'limite_efectivo' => 'nullable|numeric|min:0',
            'fuente_normativa' => 'nullable|string|max:255',
            'fecha_fuente' => 'nullable|date',
        ]);

        if ($datos === null) {
            return $this->redirigir('/finanzas/topes');
        }

        $hayValores = (float) ($datos['tope_gastos'] ?? 0) > 0
            || (float) ($datos['tope_donaciones_individuales'] ?? 0) > 0
            || (float) ($datos['limite_efectivo'] ?? 0) > 0;

        // Un valor sin su fuente no se guarda: el tope debe poder rastrearse a la norma que la campana cita.
        if ($hayValores && trim((string) ($datos['fuente_normativa'] ?? '')) === '') {
            Session::recordarFormulario($request->except(['_token']), ['fuente_normativa' => ['Indica la fuente normativa de los valores (resolucion, articulo, fecha).']]);

            return $this->redirigir('/finanzas/topes');
        }

        $cambios = (new ControlTopesService())->guardarTopes($campanaId, $datos, (int) $request->user()?->getKey());

        if ($cambios !== []) {
            Auditoria::registrar('finanzas.topes_actualizados', 'tope_legal', $campanaId, ['campana_id' => $campanaId, 'cambios' => $cambios]);
        }

        return $this->conExito('/finanzas/topes', $cambios === [] ? 'No hubo cambios.' : 'Topes guardados.');
    }
}
