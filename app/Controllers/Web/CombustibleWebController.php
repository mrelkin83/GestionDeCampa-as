<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Services\Logistica\CargaCombustibleService;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\Formato;
use App\Services\Logistica\RutaTransporteService;
use App\Services\Logistica\VehiculoService;

/** Cargas de combustible de la movilizacion: registro, aprobacion y enlace con Gastos. Unidad: galones. */
final class CombustibleWebController extends CostoLogisticoWebController
{
    protected function servicio(): CostoLogisticoService
    {
        return new CargaCombustibleService();
    }

    protected function base(): string
    {
        return '/logistica/combustible';
    }

    protected function carpeta(): string
    {
        return 'combustible';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Carga de combustible',
            'plural' => 'Combustible',
            'descripcion' => 'Cargas de gasolina o diesel de los vehiculos de la movilizacion, en galones. Al aprobar una carga se crea un gasto pendiente en Gastos, y asi cuenta para el tope legal.',
            'nuevo' => 'Registrar carga',
            'vacio' => 'Todavia no hay cargas de combustible con esos filtros.',
        ];
    }

    protected function pestanas(): array
    {
        return [
            ['href' => '/logistica/combustible', 'texto' => 'Combustible'],
            ['href' => '/logistica/reembolsos', 'texto' => 'Reembolsos de movilizacion'],
        ];
    }

    protected function columnas(): array
    {
        return [
            ['titulo' => 'Fecha'], ['titulo' => 'Vehiculo'], ['titulo' => 'Estacion'], ['titulo' => 'Galones', 'clase' => 'text-right'],
            ['titulo' => 'Valor', 'clase' => 'text-right'], ['titulo' => 'Recibo'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(array $f): array
    {
        return [
            Formato::fecha((string) $f['fecha']),
            ['html' => '<span class="font-semibold text-gray-900">' . e($f['placa']) . '</span>'
                . ($f['ruta_nombre'] !== null ? '<br><span class="text-xs text-gray-500">' . e($f['ruta_nombre']) . '</span>' : '')],
            (string) $f['estacion'],
            Formato::numero($f['galones']),
            Formato::dinero($f['valor']),
            (string) ($f['numero_recibo'] ?? '—'),
            ['html' => self::insigniaCosto((string) $f['estado'])],
        ];
    }

    protected function camposFiltro(int $campanaId): array
    {
        return [
            ['nombre' => 'q', 'etiqueta' => 'Buscar (estacion, recibo, placa)', 'tipo' => 'search'],
            ['nombre' => 'estado', 'etiqueta' => 'Estado', 'tipo' => 'select', 'opciones' => self::opcionesEstadoCosto()],
            ['nombre' => 'vehiculo_id', 'etiqueta' => 'Vehiculo', 'tipo' => 'select', 'opciones' => self::opciones(
                (new VehiculoService())->listar($campanaId, [], 1, 200)['data'],
                static fn (Model $v): string => (string) $v->getAttribute('placa')
            )],
            ['nombre' => 'desde', 'etiqueta' => 'Desde', 'tipo' => 'date'],
            ['nombre' => 'hasta', 'etiqueta' => 'Hasta', 'tipo' => 'date'],
        ];
    }

    protected function totalesTexto(array $resultado): array
    {
        return [
            'Total (sin rechazadas): ' . Formato::dinero($resultado['totales']['valor']),
            Formato::numero($resultado['totales']['galones']) . ' galones',
        ];
    }

    protected function datosFormulario(int $campanaId, ?array $registro): array
    {
        $rutas = (new RutaTransporteService())->listar($campanaId, [], 1, 200)['data'];

        return [
            'vehiculos' => self::opciones(
                (new VehiculoService())->opciones($campanaId, $registro === null ? null : (int) $registro['vehiculo_id']),
                static fn (Model $v): string => $v->getAttribute('placa') . ' (' . $v->getAttribute('tipo') . ')'
            ),
            'conductores' => self::opciones(
                (new ConductorService())->opciones($campanaId, $registro === null || $registro['conductor_id'] === null ? null : (int) $registro['conductor_id']),
                static fn (Model $c): string => (string) $c->getAttribute('nombre')
            ),
            'rutas' => self::opciones($rutas, static fn (array $r): string => Formato::fecha((string) $r['fecha']) . ' - ' . $r['nombre'] . ' (' . $r['placa'] . ')'),
        ];
    }
}
