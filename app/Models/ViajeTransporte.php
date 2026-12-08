<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Despacho real de una ruta: salida, llegada y pasajeros movidos.
 */
final class ViajeTransporte extends Model
{
    protected static string $table = 'viajes_transporte';

    protected static array $fillable = [
        'campana_id',
        'ruta_id',
        'salida_at',
        'llegada_at',
        'pasajeros',
        'observaciones',
        'registrado_por',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'ruta_id' => 'int',
        'pasajeros' => 'int',
    ];
}
