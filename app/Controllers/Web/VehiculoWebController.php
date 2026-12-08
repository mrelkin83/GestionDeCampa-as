<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Services\Logistica\CatalogoLogisticaService;
use App\Services\Logistica\CargaCombustibleService;
use App\Services\Logistica\CostosLogisticaService;
use App\Services\Logistica\ReembolsoMovilizacionService;
use App\Services\Logistica\VehiculoService;

/** Pantallas de vehiculos de la movilizacion (listado, alta, edicion y baja logica). */
final class VehiculoWebController extends CatalogoLogisticaWebController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new VehiculoService();
    }

    protected function base(): string
    {
        return '/logistica/vehiculos';
    }

    protected function carpeta(): string
    {
        return 'vehiculos';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Vehiculo',
            'plural' => 'Vehiculos',
            'descripcion' => 'Carros, buses, motos y lanchas con los que se lleva a la gente a votar. El SOAT y la tecnomecanica se avisan 30 dias antes de vencer.',
            'nuevo' => 'Nuevo vehiculo',
        ];
    }

    /** Combustible y reembolsos del vehiculo con su costo acumulado (entrega 2). */
    protected function datosRegistro(int $campanaId, Model $registro): array
    {
        $id = (int) $registro->getKey();

        return [
            'costos' => [
                'combustible' => (new CargaCombustibleService())->deVehiculoORuta($campanaId, 'vehiculo_id', $id),
                'reembolsos' => (new ReembolsoMovilizacionService())->deVehiculoORuta($campanaId, 'vehiculo_id', $id),
                'acumulado' => (new CostosLogisticaService())->acumulado($campanaId, 'vehiculo_id', $id),
            ],
        ];
    }

    protected function columnas(): array
    {
        return [
            ['titulo' => 'Placa'], ['titulo' => 'Tipo'], ['titulo' => 'Cupos', 'clase' => 'text-center'],
            ['titulo' => 'Tenencia'], ['titulo' => 'Propietario'], ['titulo' => 'Documentos'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(Model $registro): array
    {
        return [
            ['html' => '<span class="font-semibold text-gray-900">' . e($registro->getAttribute('placa')) . '</span>'],
            ucfirst((string) $registro->getAttribute('tipo')),
            (string) $registro->getAttribute('capacidad_pasajeros'),
            ucfirst((string) $registro->getAttribute('tenencia')),
            trim((string) $registro->getAttribute('propietario_nombre') . ' ' . (string) $registro->getAttribute('propietario_telefono')) ?: '—',
            ['html' => self::insigniasAvisos(VehiculoService::avisos($registro))],
            ['html' => self::insigniaEstado((string) $registro->getAttribute('estado'))],
        ];
    }
}
