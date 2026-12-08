<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Vehiculo de la movilizacion del dia D (propio, prestado o alquilado). La placa es unica por campana.
 */
final class Vehiculo extends Model
{
    protected static string $table = 'vehiculos';

    protected static array $fillable = [
        'campana_id',
        'placa',
        'tipo',
        'capacidad_pasajeros',
        'tenencia',
        'propietario_nombre',
        'propietario_telefono',
        'costo_dia',
        'soat_vence',
        'tecnomecanica_vence',
        'estado',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'capacidad_pasajeros' => 'int',
        'costo_dia' => 'decimal:2',
    ];
}
