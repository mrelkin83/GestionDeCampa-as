<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Reporte exportable de una campana.
 *
 * El registro guarda que se pidio y como; el archivo generado vive en
 * storage/reportes y su ruta relativa queda en archivo_path.
 */
final class Reporte extends Model
{
    protected static string $table = 'reportes';

    protected static array $fillable = [
        'campana_id',
        'generado_por_id',
        'nombre',
        'descripcion',
        'tipo',
        'formato',
        'filtros',
        'incluir_graficos',
        'incluir_tablas_detalle',
        'incluir_comparativas',
        'estado',
        'archivo_path',
        'mensaje_error',
        'fecha_generacion',
    ];

    protected static array $casts = [
        'filtros' => 'array',
        'incluir_graficos' => 'boolean',
        'incluir_tablas_detalle' => 'boolean',
        'incluir_comparativas' => 'boolean',
        'fecha_generacion' => 'datetime',
    ];

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function generadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generado_por_id');
    }

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('reportes.campana_id', '=', $campanaId);
    }
}
