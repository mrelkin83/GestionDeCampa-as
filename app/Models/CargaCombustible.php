<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Carga de combustible de un vehiculo de la movilizacion (galones y COP). Al aprobarla se crea un gasto pendiente enlazado.
 */
final class CargaCombustible extends Model
{
    protected static string $table = 'cargas_combustible';

    protected static array $fillable = [
        'campana_id',
        'vehiculo_id',
        'conductor_id',
        'ruta_id',
        'fecha',
        'estacion',
        'galones',
        'valor',
        'kilometraje',
        'numero_recibo',
        'estado',
        'registrado_por',
        'aprobado_por',
        'aprobado_at',
        'motivo_rechazo',
        'gasto_id',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'vehiculo_id' => 'int',
        'galones' => 'decimal:2',
        'valor' => 'decimal:2',
    ];
}
