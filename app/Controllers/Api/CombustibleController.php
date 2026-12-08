<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Logistica\CargaCombustibleService;
use App\Services\Logistica\CostoLogisticoService;

/** API de las cargas de combustible (ver CostoLogisticoApiController). Unidad: galones. */
final class CombustibleController extends CostoLogisticoApiController
{
    protected function servicio(): CostoLogisticoService
    {
        return new CargaCombustibleService();
    }
}
