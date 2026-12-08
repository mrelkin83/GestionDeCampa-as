<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Model;
use App\Services\Logistica\CatalogoLogisticaService;
use App\Services\Logistica\MovilizacionService;
use App\Services\Logistica\PuntoEncuentroService;

/** Pantallas de puntos de encuentro (donde se recoge a los votantes). */
final class PuntoEncuentroWebController extends CatalogoLogisticaWebController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new PuntoEncuentroService();
    }

    protected function base(): string
    {
        return '/logistica/puntos-encuentro';
    }

    protected function carpeta(): string
    {
        return 'puntos';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Punto de encuentro',
            'plural' => 'Puntos de encuentro',
            'descripcion' => 'Sitios donde los vehiculos recogen a quienes necesitan transporte para ir a su puesto de votacion.',
            'nuevo' => 'Nuevo punto de encuentro',
        ];
    }

    protected function columnas(): array
    {
        return [
            ['titulo' => 'Punto'], ['titulo' => 'Direccion'], ['titulo' => 'Barrio / vereda'],
            ['titulo' => 'Puesto al que sirve'], ['titulo' => 'Responsable'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(Model $registro): array
    {
        $puestoId = $registro->getAttribute('puesto_votacion_id');
        $puesto = $puestoId === null ? null : Database::connection()->selectOne('SELECT `nombre` FROM `puestos_votacion` WHERE `id` = ?', [(int) $puestoId]);

        return [
            ['html' => '<span class="font-medium text-gray-900">' . e($registro->getAttribute('nombre')) . '</span>'],
            (string) ($registro->getAttribute('direccion') ?? '—'),
            (string) ($registro->getAttribute('barrio_vereda') ?? '—'),
            (string) ($puesto['nombre'] ?? '—'),
            trim((string) $registro->getAttribute('responsable_nombre') . ' ' . (string) $registro->getAttribute('responsable_telefono')) ?: '—',
            ['html' => self::insigniaEstado((string) $registro->getAttribute('estado'))],
        ];
    }

    protected function datosFormulario(int $campanaId): array
    {
        $db = Database::connection();
        $municipios = $db->select('SELECT `id`, `nombre` FROM `municipios` ORDER BY `nombre` LIMIT 1200');
        $puestos = (new MovilizacionService())->catalogoFiltros($campanaId)['puestos'];

        if ($puestos === []) {
            $puestos = $db->select('SELECT `id`, `nombre`, `municipio_id`, `zona_electoral_id` FROM `puestos_votacion` ORDER BY `nombre` LIMIT 500');
        }

        $opciones = static fn (array $filas): array => array_map(
            static fn (array $f): array => ['valor' => (string) $f['id'], 'texto' => (string) $f['nombre']],
            $filas
        );

        return ['municipios' => $opciones($municipios), 'puestos' => $opciones($puestos)];
    }
}
