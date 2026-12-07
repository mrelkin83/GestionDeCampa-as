<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Bitacora de una importacion de DIVIPOL: el archivo subido, el perfil con
 * el que se leyo, el estado, el progreso y el resumen con sus contadores.
 * Sirve de fuente para el progreso que ve la persona mientras se procesa.
 */
final class DivipolImportacion extends Model
{
    protected static string $table = 'divipol_importaciones';

    protected static array $fillable = [
        'user_id',
        'simulacion_origen_id',
        'archivo_original',
        'ruta_archivo',
        'perfil',
        'sistema_codigos',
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
     * Forma publica para la API y la web. Nunca incluye la ruta del
     * archivo en el servidor.
     *
     * @return array<string, mixed>
     */
    public function paraRespuesta(bool $conDetalle = true): array
    {
        $datos = [
            'id' => (int) $this->getKey(),
            'archivo_original' => $this->getAttribute('archivo_original'),
            'perfil' => $this->getAttribute('perfil'),
            'sistema_codigos' => $this->getAttribute('sistema_codigos'),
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
