<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Logistica\PuntoEncuentroService;
use App\Services\Logistica\CatalogoLogisticaService;

/** API de puntos de encuentro de la movilizacion (ver CatalogoLogisticaApiController). */
final class PuntoEncuentroController extends CatalogoLogisticaApiController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new PuntoEncuentroService();
    }
}
