<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Parada ordenada de una ruta de transporte.
 */
final class RutaParada extends Model
{
    protected static string $table = 'ruta_paradas';

    protected static array $fillable = [
        'campana_id',
        'ruta_id',
        'punto_encuentro_id',
        'orden',
        'hora_estimada',
    ];

    protected static array $casts = [
        'ruta_id' => 'int',
        'punto_encuentro_id' => 'int',
        'orden' => 'int',
    ];
}
