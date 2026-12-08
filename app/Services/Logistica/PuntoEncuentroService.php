<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\ValidationException;
use App\Models\PuntoEncuentro;

/** Puntos de encuentro: donde se recoge a los votantes para llevarlos a su puesto. */
final class PuntoEncuentroService extends CatalogoLogisticaService
{
    protected function modelo(): string
    {
        return PuntoEncuentro::class;
    }

    protected function entidad(): string
    {
        return 'punto_encuentro';
    }

    protected function columnasBusqueda(): array
    {
        return ['nombre', 'direccion', 'barrio_vereda'];
    }

    protected function columnaOrden(): string
    {
        return 'nombre';
    }

    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'direccion' => 'nullable|string|max:255',
            'barrio_vereda' => 'nullable|string|max:120',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'puesto_votacion_id' => 'nullable|integer|exists:puestos_votacion,id',
            'latitud' => 'nullable|numeric|min:-90|max:90',
            'longitud' => 'nullable|numeric|min:-180|max:180',
            'responsable_nombre' => 'nullable|string|max:150',
            'responsable_telefono' => 'nullable|string|max:20',
        ];
    }

    protected function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $lat = $datos['latitud'] ?? null;
        $lng = $datos['longitud'] ?? null;

        if (($lat === null) !== ($lng === null)) {
            throw new ValidationException(['latitud' => ['Indique latitud y longitud juntas, o ninguna.']]);
        }

        // El puesto, si viene, debe pertenecer al municipio del punto cuando ambos estan definidos.
        $puesto = $datos['puesto_votacion_id'] ?? null;
        $municipio = $datos['municipio_id'] ?? null;

        if ($puesto !== null && $municipio !== null) {
            $fila = Database::connection()->selectOne(
                'SELECT `municipio_id` FROM `puestos_votacion` WHERE `id` = ?',
                [(int) $puesto]
            );

            if ($fila !== null && (int) $fila['municipio_id'] !== (int) $municipio) {
                throw new ValidationException(['puesto_votacion_id' => ['Ese puesto no es del municipio elegido.']]);
            }
        }
    }
}
