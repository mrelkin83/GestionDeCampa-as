<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Equipo o consumible del inventario de la campana. Unidad unica (con estado) o consumible (con existencias).
 */
final class Recurso extends Model
{
    protected static string $table = 'recursos';

    protected static array $fillable = [
        'campana_id',
        'nombre',
        'tipo',
        'codigo_interno',
        'serial',
        'es_consumible',
        'cantidad_total',
        'existencias',
        'estado',
        'valor_estimado',
        'ubicacion',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'es_consumible' => 'bool',
        'cantidad_total' => 'int',
        'existencias' => 'int',
        'valor_estimado' => 'decimal:2',
    ];
}
