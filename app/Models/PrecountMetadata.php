<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Trazabilidad del acta: quien la reporto, con que rol, desde donde y si
 * venia de una captura sin conexion.
 */
final class PrecountMetadata extends Model
{
    protected static string $table = 'precount_metadata';

    protected static array $fillable = [
        'precount_record_id',
        'reportado_por_usuario_id',
        'rol',
        'gps_lat',
        'gps_lng',
        'dispositivo',
        'offline',
        'sincronizado_at',
    ];

    protected static array $casts = [
        'gps_lat' => 'decimal:8',
        'gps_lng' => 'decimal:8',
        'offline' => 'boolean',
        'sincronizado_at' => 'datetime',
    ];

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }

    public function reportadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reportado_por_usuario_id');
    }
}
