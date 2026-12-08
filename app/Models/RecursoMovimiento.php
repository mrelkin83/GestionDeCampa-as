<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Bitacora del inventario: solo se inserta (entradas, prestamos, devoluciones, entregas, danos, perdidas y bajas).
 */
final class RecursoMovimiento extends Model
{
    protected static string $table = 'recurso_movimientos';

    protected static array $fillable = [
        'campana_id',
        'recurso_id',
        'tipo',
        'cantidad',
        'user_id',
        'responsable_user_id',
        'responsable_nombre',
        'responsable_documento',
        'responsable_telefono',
        'testigo_user_id',
        'puesto_votacion_id',
        'evento_id',
        'ruta_id',
        'fecha_compromiso_devolucion',
        'prestamo_id',
        'estado_resultante',
        'existencias_resultantes',
        'observaciones',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'recurso_id' => 'int',
        'cantidad' => 'int',
    ];
}
