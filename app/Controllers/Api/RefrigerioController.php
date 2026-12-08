<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\RefrigerioService;

/**
 * API de los refrigerios del EQUIPO de la campana (nunca votantes; criterio de prudencia pendiente de revision juridica).
 * Ver CostoLogisticoApiController.
 */
final class RefrigerioController extends CostoLogisticoApiController
{
    protected function servicio(): CostoLogisticoService
    {
        return new RefrigerioService();
    }

    protected function columnaEstado(): string
    {
        return 'costo_estado';
    }

    protected function camposFiltro(): array
    {
        return ['estado', 'costo_estado', 'destinatarios', 'puesto_id', 'desde', 'hasta'];
    }

    /** Cambia el estado de la entrega: despachada, entregada (con cantidad y hora) o cancelada. */
    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, [
            'estado' => 'required|in:' . implode(',', RefrigerioService::ESTADOS_ENTREGA),
            'cantidad_entregada' => 'nullable|integer|min:0|max:100000',
            'hora_entrega' => 'nullable|regex:/^\d{2}:\d{2}(:\d{2})?$/',
        ]);
        $fila = (new RefrigerioService())->cambiarEstado($campanaId, (int) $id, (string) $datos['estado'], $datos, (int) $this->user($request)->getKey());

        return $fila === null ? $this->notFound('No encontrado en esta campana.') : $this->success($fila, 'Estado de la entrega actualizado.');
    }

    /** Sugerencia de cantidad por puesto para una fecha (testigos asignados + conductores con ruta). Solo ayuda. */
    public function sugerencias(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $fecha = $request->string('fecha');
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1 ? $fecha : \App\Core\Dates::today();

        return $this->success(['fecha' => $fecha, 'puestos' => (new RefrigerioService())->sugerencias($campanaId, $fecha)]);
    }
}
