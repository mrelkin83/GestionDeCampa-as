<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Model;
use App\Core\ValidationException;
use App\Models\Conductor;

/** Conductores de la movilizacion. El documento es unico por campana si viene. */
final class ConductorService extends CatalogoLogisticaService
{
    protected function modelo(): string
    {
        return Conductor::class;
    }

    protected function entidad(): string
    {
        return 'conductor';
    }

    protected function columnasBusqueda(): array
    {
        return ['nombre', 'documento', 'telefono'];
    }

    protected function columnaOrden(): string
    {
        return 'nombre';
    }

    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'documento' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'licencia_categoria' => 'nullable|string|max:10',
            'licencia_vence' => 'nullable|' . LogisticaSupport::REGLA_FECHA,
            'user_id' => 'nullable|integer',
            'notas' => 'nullable|string|max:2000',
        ];
    }

    protected function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $documento = $datos['documento'] ?? null;

        if (is_string($documento) && $documento !== '') {
            $query = Conductor::query()->where('campana_id', '=', $campanaId)->where('documento', '=', $documento);

            if ($ignorarId !== null) {
                $query->where('id', '!=', $ignorarId);
            }

            if ($query->exists()) {
                throw new ValidationException(['documento' => ["Ya hay un conductor con el documento {$documento} en esta campana."]]);
            }
        }

        // El usuario vinculado tiene que pertenecer a esta campana.
        $userId = $datos['user_id'] ?? null;

        if ($userId !== null && $userId !== '') {
            $pertenece = Database::connection()->selectOne(
                'SELECT 1 AS ok FROM `campana_user` WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 1 LIMIT 1',
                [$campanaId, (int) $userId]
            );

            if ($pertenece === null) {
                throw new ValidationException(['user_id' => ['Ese usuario no pertenece a esta campana.']]);
            }
        }
    }

    /**
     * @return list<array{documento: string, estado: string, fecha: string, texto: string}>
     */
    public static function avisos(Model $conductor, ?string $referencia = null): array
    {
        $fecha = $conductor->getAttribute('licencia_vence');

        return LogisticaSupport::avisos([
            'Licencia' => is_string($fecha) && $fecha !== '' ? substr($fecha, 0, 10) : null,
        ], $referencia);
    }
}
