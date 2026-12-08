<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Equipo de trabajo de la campana (territorial, puerta a puerta, logistica...).
 */
final class Equipo extends Model
{
    protected static string $table = 'equipos';

    protected static array $fillable = [
        'campana_id', 'nombre', 'tipo', 'coordinador_voluntario_id', 'coordinador_user_id', 'municipio_id',
        'zona', 'barrio', 'estado', 'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'coordinador_voluntario_id' => 'int',
        'coordinador_user_id' => 'int',
        'municipio_id' => 'int',
    ];
}
