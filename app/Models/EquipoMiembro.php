<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Pertenencia de un voluntario a un equipo. La salida se registra en 'hasta'; no se borra.
 */
final class EquipoMiembro extends Model
{
    protected static string $table = 'equipo_miembros';

    protected static array $fillable = [
        'equipo_id', 'voluntario_id', 'rol_en_equipo', 'desde', 'hasta',
    ];

    protected static array $casts = [
        'equipo_id' => 'int',
        'voluntario_id' => 'int',
    ];
}
