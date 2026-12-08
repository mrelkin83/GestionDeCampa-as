<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Refrigerios y alimentacion del EQUIPO de la campana el dia D (nunca de votantes).
 */
final class EntregaRefrigerio extends Model
{
    protected static string $table = 'entregas_refrigerio';

    protected static array $fillable = [
        'campana_id',
        'election_id',
        'fecha',
        'puesto_votacion_id',
        'punto_encuentro_id',
        'destinatarios',
        'cantidad_planeada',
        'cantidad_entregada',
        'proveedor',
        'valor_unitario',
        'responsable_nombre',
        'responsable_telefono',
        'hora_entrega',
        'estado',
        'costo_estado',
        'registrado_por',
        'aprobado_por',
        'aprobado_at',
        'motivo_rechazo',
        'gasto_id',
        'notas',
    ];

    protected static array $casts = [
        'campana_id' => 'int',
        'cantidad_planeada' => 'int',
        'valor_unitario' => 'decimal:2',
    ];
}
