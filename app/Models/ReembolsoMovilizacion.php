<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Pago de movilizacion a un conductor o propietario (alquiler por dia, viaje, peaje, viatico). Al aprobarlo se crea un gasto pendiente enlazado.
 */
final class ReembolsoMovilizacion extends Model
{
    protected static string $table = 'reembolsos_movilizacion';

    protected static array $fillable = [
        'campana_id',
        'beneficiario_nombre',
        'beneficiario_documento',
        'vehiculo_id',
        'conductor_id',
        'ruta_id',
        'concepto',
        'valor',
        'fecha',
        'estado',
        'registrado_por',
        'aprobado_por',
        'aprobado_at',
        'motivo_rechazo',
        'gasto_id',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'valor' => 'decimal:2',
    ];
}
