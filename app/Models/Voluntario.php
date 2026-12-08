<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Voluntario de la campana (migracion 170). El consentimiento (fecha y medio) es obligatorio para guardarlo.
 */
final class Voluntario extends Model
{
    protected static string $table = 'voluntarios';

    protected static array $fillable = [
        'campana_id', 'nombre', 'documento', 'telefono', 'correo', 'barrio', 'municipio_id', 'votante_id', 'user_id',
        'habilidades', 'disponibilidad', 'estado', 'consentimiento_fecha', 'consentimiento_medio', 'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'municipio_id' => 'int',
        'votante_id' => 'int',
        'user_id' => 'int',
    ];
}
