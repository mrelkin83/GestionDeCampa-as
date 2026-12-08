<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Conductor de la movilizacion del dia D.
 */
final class Conductor extends Model
{
    protected static string $table = 'conductores';

    protected static array $fillable = [
        'campana_id',
        'nombre',
        'documento',
        'telefono',
        'licencia_categoria',
        'licencia_vence',
        'user_id',
        'estado',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'user_id' => 'int',
    ];
}
