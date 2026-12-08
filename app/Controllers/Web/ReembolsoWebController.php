<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\Formato;
use App\Services\Logistica\ReembolsoMovilizacionService;
use App\Services\Logistica\RutaTransporteService;
use App\Services\Logistica\VehiculoService;

/** Reembolsos y pagos de movilizacion (alquiler por dia, viaje, peaje, viatico): registro, aprobacion y enlace con Gastos. */
final class ReembolsoWebController extends CostoLogisticoWebController
{
    protected function servicio(): CostoLogisticoService
    {
        return new ReembolsoMovilizacionService();
    }

    protected function base(): string
    {
        return '/logistica/reembolsos';
    }

    protected function carpeta(): string
    {
        return 'reembolsos';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Reembolso',
            'plural' => 'Reembolsos de movilizacion',
            'descripcion' => 'Pagos a conductores y propietarios de vehiculos: alquiler por dia, viajes, peajes y viaticos. Al aprobar un reembolso se crea un gasto pendiente en Gastos, y asi cuenta para el tope legal.',
            'nuevo' => 'Registrar reembolso',
            'vacio' => 'Todavia no hay reembolsos con esos filtros.',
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
            ['titulo' => 'Fecha'], ['titulo' => 'Beneficiario'], ['titulo' => 'Concepto'], ['titulo' => 'Vehiculo / ruta'],
            ['titulo' => 'Valor', 'clase' => 'text-right'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(array $f): array
    {
        $destino = trim((string) ($f['placa'] ?? '') . ' ' . (string) ($f['ruta_nombre'] ?? ''));

        return [
            Formato::fecha((string) $f['fecha']),
            ['html' => '<span class="font-medium text-gray-900">' . e($f['beneficiario_nombre']) . '</span>'
                . ($f['beneficiario_documento'] !== null ? '<br><span class="text-xs text-gray-500">' . e($f['beneficiario_documento']) . '</span>' : '')],
            ReembolsoMovilizacionService::ETIQUETAS[(string) $f['concepto']] ?? (string) $f['concepto'],
            $destino === '' ? '—' : $destino,
            Formato::dinero($f['valor']),
            ['html' => self::insigniaCosto((string) $f['estado'])],
        ];
    }

    protected function camposFiltro(int $campanaId): array
    {
        $conceptos = [];

        foreach (ReembolsoMovilizacionService::ETIQUETAS as $valor => $texto) {
            $conceptos[] = ['valor' => $valor, 'texto' => $texto];
        }

        return [
            ['nombre' => 'q', 'etiqueta' => 'Buscar (nombre o documento)', 'tipo' => 'search'],
            ['nombre' => 'estado', 'etiqueta' => 'Estado', 'tipo' => 'select', 'opciones' => self::opcionesEstadoCosto()],
            ['nombre' => 'concepto', 'etiqueta' => 'Concepto', 'tipo' => 'select', 'opciones' => $conceptos],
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
        return ['Total (sin rechazados): ' . Formato::dinero($resultado['totales']['valor'])];
    }

    protected function datosFormulario(int $campanaId, ?array $registro): array
    {
        $rutas = (new RutaTransporteService())->listar($campanaId, [], 1, 200)['data'];
        $conceptos = [];

        foreach (ReembolsoMovilizacionService::ETIQUETAS as $valor => $texto) {
            $conceptos[] = ['valor' => $valor, 'texto' => $texto];
        }

        return [
            'conceptos' => $conceptos,
            'vehiculos' => self::opciones(
                (new VehiculoService())->opciones($campanaId, $registro === null || $registro['vehiculo_id'] === null ? null : (int) $registro['vehiculo_id']),
                static fn (Model $v): string => $v->getAttribute('placa') . ' (' . $v->getAttribute('tenencia') . ')'
            ),
            'conductores' => self::opciones(
                (new ConductorService())->opciones($campanaId, $registro === null || $registro['conductor_id'] === null ? null : (int) $registro['conductor_id']),
                static fn (Model $c): string => (string) $c->getAttribute('nombre')
            ),
            'rutas' => self::opciones($rutas, static fn (array $r): string => Formato::fecha((string) $r['fecha']) . ' - ' . $r['nombre'] . ' (' . $r['placa'] . ')'),
        ];
    }
}
