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

    /**
     * Alertas de autenticidad del E-14 (Fase G5): QR, foto reutilizada o editada,
     * lugar de captura y cotejo con el E-14 publicado por la Registraduria. No son
     * de IA, pero tampoco las ve el publico ni el testigo: avisarle a quien
     * podria estar alterando un acta solo le ayuda a esconderlo.
     */
    public const TIPOS_AUTENTICIDAD = [
        'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
        'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
        'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA',
    ];

    /**
     * Anomalias CRITICAL de mesa (Fase K, deterministas): participacion imposible,
     * resultados clonados entre mesas y diferencia entre fuentes. Son indicios para
     * revision humana; tampoco las ve el publico ni el testigo.
     */
    public const TIPOS_ANOMALIA = ['PARTICIPACION_IMPOSIBLE', 'RESULTADOS_CLONADOS', 'DIFERENCIA_FUENTES'];

    /** Todo lo que solo ve quien valida actas: lectura de IA, autenticidad y anomalias. */
    public const TIPOS_RESERVADOS = [...self::TIPOS_IA, ...self::TIPOS_AUTENTICIDAD, ...self::TIPOS_ANOMALIA];

    /** Fragmento SQL "tipo NOT IN (...)" para consultas sin permiso de validar. */
    public static function sqlSinIa(string $columna = 'v.`tipo`'): string
    {
        return $columna . " NOT IN ('" . implode("', '", self::TIPOS_RESERVADOS) . "')";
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
