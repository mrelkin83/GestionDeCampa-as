<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Model;
use App\Core\ValidationException;
use App\Models\Vehiculo;

/** Vehiculos de la movilizacion. La placa es unica por campana y se guarda normalizada. */
final class VehiculoService extends CatalogoLogisticaService
{
    public const TIPOS = ['automovil', 'camioneta', 'moto', 'bus', 'buseta', 'chiva', 'lancha', 'otro'];

    public const TENENCIAS = ['propio', 'prestado', 'alquilado'];

    protected function modelo(): string
    {
        return Vehiculo::class;
    }

    protected function entidad(): string
    {
        return 'vehiculo';
    }

    protected function columnasBusqueda(): array
    {
        return ['placa', 'propietario_nombre'];
    }

    protected function columnaOrden(): string
    {
        return 'placa';
    }

    public function reglas(): array
    {
        return [
            'placa' => 'required|string|max:12',
            'tipo' => 'required|in:' . implode(',', self::TIPOS),
            'capacidad_pasajeros' => 'required|integer|min:1|max:500',
            'tenencia' => 'required|in:' . implode(',', self::TENENCIAS),
            'propietario_nombre' => 'nullable|string|max:150',
            'propietario_telefono' => 'nullable|string|max:20',
            'costo_dia' => 'nullable|numeric|min:0',
            'soat_vence' => 'nullable|' . LogisticaSupport::REGLA_FECHA,
            'tecnomecanica_vence' => 'nullable|' . LogisticaSupport::REGLA_FECHA,
            'notas' => 'nullable|string|max:2000',
        ];
    }

    protected function normalizar(array $datos): array
    {
        $datos = parent::normalizar($datos);

        if (isset($datos['placa'])) {
            $datos['placa'] = LogisticaSupport::normalizarPlaca((string) $datos['placa']);
        }

        return $datos;
    }

    protected function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $placa = (string) ($datos['placa'] ?? '');

        if ($placa === '') {
            throw new ValidationException(['placa' => ['La placa es obligatoria.']]);
        }

        $query = Vehiculo::query()->where('campana_id', '=', $campanaId)->where('placa', '=', $placa);

        if ($ignorarId !== null) {
            $query->where('id', '!=', $ignorarId);
        }

        if ($query->exists()) {
            throw new ValidationException(['placa' => ["Ya hay un vehiculo con la placa {$placa} en esta campana."]]);
        }
    }

    /**
     * Avisos de SOAT y tecnomecanica de un vehiculo.
     *
     * @return list<array{documento: string, estado: string, fecha: string, texto: string}>
     */
    public static function avisos(Model $vehiculo, ?string $referencia = null): array
    {
        return LogisticaSupport::avisos([
            'SOAT' => self::fecha($vehiculo->getAttribute('soat_vence')),
            'Tecnomecanica' => self::fecha($vehiculo->getAttribute('tecnomecanica_vence')),
        ], $referencia);
    }

    private static function fecha(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? substr($valor, 0, 10) : null;
    }
}
