<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Una visita puerta a puerta. Sin autorizacion de la persona solo guarda el conteo (direccion y resultado).
 */
final class VisitaPuerta extends Model
{
    protected static string $table = 'visitas_puerta';

    /** La tabla solo tiene created_at (una visita no se edita). */
    protected static bool $timestamps = false;

    protected static array $fillable = [
        'campana_id', 'territorio_id', 'voluntario_id', 'registrado_por', 'fecha', 'fecha_hora', 'direccion',
        'direccion_clave', 'resultado', 'votante_id', 'ficha_creada', 'observaciones', 'lat', 'lng', 'cliente_uid', 'created_at',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'territorio_id' => 'int',
        'voluntario_id' => 'int',
        'registrado_por' => 'int',
        'votante_id' => 'int',
        'ficha_creada' => 'int',
    ];
}
