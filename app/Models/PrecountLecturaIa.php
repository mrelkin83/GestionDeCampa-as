<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Lectura de la foto de un acta por la IA: segundo lector, independiente
 * del testigo. Una fila por foto y modelo (uq_evidence_modelo).
 */
final class PrecountLecturaIa extends Model
{
    protected static string $table = 'precount_lecturas_ia';

    public const PENDIENTE = 'pendiente';
    public const COMPLETADA = 'completada';
    public const FALLIDA = 'fallida';
    public const RECHAZADA = 'rechazada';
    /** La politica de lectura decidio no leerla con IA (no es un fallo ni queda pendiente). */
    public const OMITIDA_POLITICA = 'omitida_politica';

    protected static array $fillable = [
        'precount_evidence_id',
        'precount_record_id',
        'modelo',
        'proveedor_id',
        'proveedor_nombre',
        'modelo_usado',
        'conmutada',
        'estado',
        'resultado',
        'coincide',
        'diferencias',
        'legibilidad',
        'tokens_entrada',
        'tokens_salida',
        'costo_usd',
        'costo_desconocido',
        'duracion_ms',
        'error',
        'razon_omision',
        'trazabilidad',
    ];

    protected static array $casts = [
        'resultado' => 'array',
        'coincide' => 'boolean',
        'diferencias' => 'array',
        'tokens_entrada' => 'int',
        'tokens_salida' => 'int',
        'costo_usd' => 'float',
        'costo_desconocido' => 'boolean',
        'conmutada' => 'boolean',
        'trazabilidad' => 'array',
        'duracion_ms' => 'int',
    ];

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(PrecountEvidence::class, 'precount_evidence_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }
}
