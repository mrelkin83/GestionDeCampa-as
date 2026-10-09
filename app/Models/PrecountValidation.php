<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/** Alerta automatica detectada al cargar un acta. */
final class PrecountValidation extends Model
{
    protected static string $table = 'precount_validations';

    protected static array $fillable = [
        'precount_record_id',
        'tipo',
        'severidad',
        'mensaje',
        'resuelta',
        'resuelta_at',
        'resuelta_por',
    ];

    protected static array $casts = [
        'resuelta' => 'boolean',
        'resuelta_at' => 'datetime',
    ];

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }

    public static function scopePendientes(QueryBuilder $query): QueryBuilder
    {
        return $query->where('precount_validations.resuelta', '=', false);
    }

    public static function scopeCriticas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('precount_validations.severidad', '=', 'CRITICAL');
    }
}
