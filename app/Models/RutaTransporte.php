<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Ruta de transporte del dia D: un vehiculo y un conductor llevan votantes de varias paradas a un puesto.
 */
final class RutaTransporte extends Model
{
    protected static string $table = 'rutas_transporte';

    protected static array $fillable = [
        'campana_id',
        'election_id',
        'nombre',
        'fecha',
        'vehiculo_id',
        'conductor_id',
        'coordinador_user_id',
        'puesto_votacion_id',
        'hora_inicio',
        'hora_fin',
        'estado',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'vehiculo_id' => 'int',
        'conductor_id' => 'int',
        'puesto_votacion_id' => 'int',
    ];
}
