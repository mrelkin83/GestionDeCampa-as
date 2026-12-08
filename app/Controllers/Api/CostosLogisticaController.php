<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\CostosLogisticaService;

/** API del resumen de costos de logistica por fecha, vehiculo, ruta o puesto. Solo lectura. */
final class CostosLogisticaController extends Controller
{
    public function __construct(private readonly CostosLogisticaService $costos = new CostosLogisticaService())
    {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);

        return $this->success($this->costos->resumen($campanaId, [
            'desde' => $request->string('desde'),
            'hasta' => $request->string('hasta'),
            'vehiculo_id' => $request->integer('vehiculo_id'),
            'ruta_id' => $request->integer('ruta_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'agrupar' => $request->string('agrupar'),
        ]));
    }
}
