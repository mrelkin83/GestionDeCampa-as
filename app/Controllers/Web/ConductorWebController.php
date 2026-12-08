<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Model;
use App\Services\Logistica\CatalogoLogisticaService;
use App\Services\Logistica\ConductorService;

/** Pantallas de conductores de la movilizacion (listado, alta, edicion y baja logica). */
final class ConductorWebController extends CatalogoLogisticaWebController
{
    protected function servicio(): CatalogoLogisticaService
    {
        return new ConductorService();
    }

    protected function base(): string
    {
        return '/logistica/conductores';
    }

    protected function carpeta(): string
    {
        return 'conductores';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Conductor',
            'plural' => 'Conductores',
            'descripcion' => 'Quienes manejan los vehiculos el dia D. La licencia se avisa 30 dias antes de vencer.',
            'nuevo' => 'Nuevo conductor',
        ];
    }

    protected function columnas(): array
    {
        return [
            ['titulo' => 'Nombre'], ['titulo' => 'Documento'], ['titulo' => 'Telefono'],
            ['titulo' => 'Licencia'], ['titulo' => 'Aviso'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(Model $registro): array
    {
        $vence = $registro->getAttribute('licencia_vence');

        return [
            ['html' => '<span class="font-medium text-gray-900">' . e($registro->getAttribute('nombre')) . '</span>'],
            (string) ($registro->getAttribute('documento') ?? '—'),
            (string) ($registro->getAttribute('telefono') ?? '—'),
            trim((string) $registro->getAttribute('licencia_categoria') . ' ' . (is_string($vence) ? self::fechaCorta($vence) : '')) ?: '—',
            ['html' => self::insigniasAvisos(ConductorService::avisos($registro))],
            ['html' => self::insigniaEstado((string) $registro->getAttribute('estado'))],
        ];
    }

    protected function datosFormulario(int $campanaId): array
    {
        $usuarios = Database::connection()->select(
            "SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS nombre
             FROM `users` u JOIN `campana_user` cu ON cu.user_id = u.id
             WHERE cu.campana_id = ? AND cu.is_active = 1 AND u.is_active = 1
             ORDER BY u.first_name, u.last_name LIMIT 500",
            [$campanaId]
        );

        return ['usuarios' => array_map(static fn (array $u): array => ['valor' => (string) $u['id'], 'texto' => (string) $u['nombre']], $usuarios)];
    }
}
