<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Bitacora de una importacion masiva de testigos: archivo, modo, estado,
 * progreso y resumen (creados, actualizados, asignaciones y errores).
 */
final class TestigoImportacion extends Model
{
    protected static string $table = 'testigo_importaciones';

    protected static array $fillable = [
        'campana_id',
        'user_id',
        'simulacion_origen_id',
        'archivo_original',
        'ruta_archivo',
        'modo',
        'estado',
        'progreso_porcentaje',
        'total_filas',
        'resumen',
        'errores_detalle',
        'fecha_inicio',
        'fecha_fin',
    ];

    protected static array $casts = [
        'progreso_porcentaje' => 'int',
        'total_filas' => 'int',
        'resumen' => 'array',
        'errores_detalle' => 'array',
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Forma publica para la API y la web (nunca incluye la ruta del archivo).
     *
     * @return array<string, mixed>
     */
    public function paraRespuesta(bool $conDetalle = true): array
    {
        $datos = [
            'id' => (int) $this->getKey(),
            'campana_id' => (int) $this->getAttribute('campana_id'),
            'archivo_original' => $this->getAttribute('archivo_original'),
            'modo' => $this->getAttribute('modo'),
            'estado' => $this->getAttribute('estado'),
            'progreso_porcentaje' => (int) $this->getAttribute('progreso_porcentaje'),
            'total_filas' => (int) $this->getAttribute('total_filas'),
            'simulacion_origen_id' => $this->getAttribute('simulacion_origen_id') === null
                ? null
                : (int) $this->getAttribute('simulacion_origen_id'),
            'resumen' => $this->getAttribute('resumen'),
            'fecha_inicio' => $this->getAttribute('fecha_inicio')?->format('c'),
            'fecha_fin' => $this->getAttribute('fecha_fin')?->format('c'),
            'created_at' => $this->getAttribute('created_at'),
        ];

        if ($conDetalle) {
            $datos['errores_detalle'] = $this->getAttribute('errores_detalle') ?? [];
        }

        return $datos;
    }
}
