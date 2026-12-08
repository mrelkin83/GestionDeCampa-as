<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\ReembolsoMovilizacionService;

/** API de los reembolsos de movilizacion (ver CostoLogisticoApiController). */
final class ReembolsoController extends CostoLogisticoApiController
{
    protected function servicio(): CostoLogisticoService
    {
        return new ReembolsoMovilizacionService();
    }

    protected function camposFiltro(): array
    {
        return ['estado', 'desde', 'hasta', 'vehiculo_id', 'ruta_id', 'concepto', 'q'];
    }
}
