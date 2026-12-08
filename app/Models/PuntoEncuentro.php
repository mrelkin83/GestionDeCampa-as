<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Sitio donde se recoge a los votantes para llevarlos a su puesto.
 */
final class PuntoEncuentro extends Model
{
    protected static string $table = 'puntos_encuentro';

    protected static array $fillable = [
        'campana_id',
        'nombre',
        'direccion',
        'barrio_vereda',
        'municipio_id',
        'puesto_votacion_id',
        'latitud',
        'longitud',
        'responsable_nombre',
        'responsable_telefono',
        'estado',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'municipio_id' => 'int',
        'puesto_votacion_id' => 'int',
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
    ];
}
