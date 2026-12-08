<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Logistica\ConductorService;
use App\Services\Logistica\CatalogoLogisticaService;

/** API de conductores de la movilizacion (ver CatalogoLogisticaApiController). */
final class ConductorController extends CatalogoLogisticaApiController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new ConductorService();
    }
}
