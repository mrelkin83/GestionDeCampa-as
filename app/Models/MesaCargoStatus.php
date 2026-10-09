<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Estado de reporte de una mesa para un cargo concreto. Es lo que mide el
 * avance del preconteo: cuantas de las mesas esperadas ya reportaron.
 *
 * mesa_id no tiene clave ajena, igual que en el esquema original.
 */
final class MesaCargoStatus extends Model
{
    protected static string $table = 'mesa_cargo_status';

    protected static array $fillable = [
        'mesa_id',
        'cargo_id',
        'estado',
        'precount_record_id',
        'reportada_at',
        'validada_at',
    ];

    protected static array $casts = [
        'reportada_at' => 'datetime',
        'validada_at' => 'datetime',
    ];

    /** Estados que cuentan como mesa ya reportada. */
    public const REPORTADOS = ['REPORTADA', 'OBSERVADA', 'VALIDADA'];

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }

    public static function scopeCargo(QueryBuilder $query, int $cargoId): QueryBuilder
    {
        return $query->where('mesa_cargo_status.cargo_id', '=', $cargoId);
    }

    public static function scopeReportadas(QueryBuilder $query): QueryBuilder
    {
        return $query->whereIn('mesa_cargo_status.estado', self::REPORTADOS);
    }

    public static function scopeValidadas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('mesa_cargo_status.estado', '=', 'VALIDADA');
    }

    public static function scopeByEstado(QueryBuilder $query, string $estado): QueryBuilder
    {
        return $query->where('mesa_cargo_status.estado', '=', $estado);
    }
}
