<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Imagen del acta. El hash SHA-256 de la imagen original queda guardado
 * para poder demostrar que el archivo servido es el que se reporto.
 */
final class PrecountEvidence extends Model
{
    protected static string $table = 'precount_evidence';

    protected static array $fillable = [
        'precount_record_id',
        'imagen_url',
        'thumbnail_url',
        'hash_imagen',
        'ocr_text',
        'legible',
        'procesado',
        'procesado_at',
        'tamanio_kb',
        'error_procesamiento',
        'calidad_foto',
    ];

    protected static array $casts = [
        'legible' => 'boolean',
        'procesado' => 'boolean',
        'procesado_at' => 'datetime',
        'tamanio_kb' => 'float',
        'calidad_foto' => 'array',
    ];

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }
}
