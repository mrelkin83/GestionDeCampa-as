<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Logistica\VehiculoService;
use App\Services\Logistica\CatalogoLogisticaService;

/** API de vehiculos de la movilizacion (ver CatalogoLogisticaApiController). */
final class VehiculoController extends CatalogoLogisticaApiController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new VehiculoService();
    }
}
