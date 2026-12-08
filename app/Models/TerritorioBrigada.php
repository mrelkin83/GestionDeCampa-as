<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Territorio de puerta a puerta (barrio, vereda o zona) asignado a un equipo.
 */
final class TerritorioBrigada extends Model
{
    protected static string $table = 'territorios_brigada';

    protected static array $fillable = [
        'campana_id', 'nombre', 'municipio_id', 'zona', 'barrio', 'puesto_votacion_id', 'viviendas_estimadas',
        'equipo_id', 'responsable_voluntario_id', 'fecha_inicio', 'fecha_fin', 'estado', 'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'municipio_id' => 'int',
        'puesto_votacion_id' => 'int',
        'viviendas_estimadas' => 'int',
        'equipo_id' => 'int',
        'responsable_voluntario_id' => 'int',
    ];
}
