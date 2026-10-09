<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Registro de una importacion de censo: sirve de bitacora y de fuente
 * para el progreso que ve el usuario mientras se procesa el archivo.
 */
final class CensoImportacion extends Model
{
    protected static string $table = 'censo_importaciones';

    protected static array $fillable = [
        'version_id',
        'user_id',
        'archivo_original',
        'archivo_s3_key',
        'total_filas',
        'filas_exitosas',
        'filas_errores',
        'filas_duplicadas',
        'estado',
        'progreso_porcentaje',
        'mensaje_error',
        'errores_detalle',
        'estadisticas',
        'fecha_inicio',
        'fecha_fin',
    ];

    protected static array $casts = [
        'total_filas' => 'int',
        'filas_exitosas' => 'int',
        'filas_errores' => 'int',
        'filas_duplicadas' => 'int',
        'progreso_porcentaje' => 'int',
        'errores_detalle' => 'array',
        'estadisticas' => 'array',
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(CensoVersion::class, 'version_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
