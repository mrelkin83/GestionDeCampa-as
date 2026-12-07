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
        'nota_resolucion',
    ];

    protected static array $casts = [
        'resuelta' => 'boolean',
        'resuelta_at' => 'datetime',
    ];

    /**
     * Alertas que produce la lectura de IA. Solo las ve quien valida actas
     * (diad.actas.validate): el testigo y el publico no deben conocer lo que
     * leyo la IA, para que las dos lecturas sigan siendo independientes.
     * ACTA_ILEGIBLE hoy solo la genera la IA, de ahi que se incluya.
     * DISCREPANCIA_IA_DUDOSA (WARNING): la lectura de la IA no cuadra aritmeticamente.
     * EVIDENCIA_ALTERADA es una alerta interna de integridad: tampoco la ve el
     * testigo, solo quien valida.
     */
    public const TIPOS_IA = ['DISCREPANCIA_IA', 'DISCREPANCIA_IA_DUDOSA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA', 'ACTA_ILEGIBLE', 'EVIDENCIA_ALTERADA'];

    /** Fragmento SQL "tipo NOT IN (...)" para consultas sin permiso de validar. */
    public static function sqlSinIa(string $columna = 'v.`tipo`'): string
    {
        return $columna . " NOT IN ('" . implode("', '", self::TIPOS_IA) . "')";
    }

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
