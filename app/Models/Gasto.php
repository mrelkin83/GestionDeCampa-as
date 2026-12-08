<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Gasto de campana.
 *
 * Nace 'pendiente' y solo cuenta para el tope legal de gastos cuando se
 * aprueba. Desde 'aprobado' puede pasar a 'pagado' o a 'reportado_cne',
 * y ya no admite edicion.
 */
final class Gasto extends Model
{
    protected static string $table = 'gastos';

    protected static array $fillable = [
        'campana_id',
        'categoria',
        'subcategoria',
        'descripcion',
        'monto',
        'moneda',
        'fecha_gasto',
        'fecha_registro',
        'proveedor',
        'nit_proveedor',
        'numero_factura',
        'metodo_pago',
        'cuenta_bancaria',
        'numero_comprobante',
        'responsable_id',
        'aprobado_por_id',
        'estado',
        'documentos_soporte',
        'fecha_aprobacion',
        'notas_aprobacion',
        'reportado_cne',
        'fecha_reporte_cne',
        'numero_reporte_cne',
        'reporte_cne_id',
        'requiere_validacion',
        'observaciones_validacion',
    ];

    protected static array $casts = [
        'monto' => 'decimal:2',
        'fecha_gasto' => 'date',
        'fecha_registro' => 'date',
        'fecha_aprobacion' => 'date',
        'documentos_soporte' => 'array',
        'reportado_cne' => 'boolean',
        'fecha_reporte_cne' => 'date',
        'requiere_validacion' => 'boolean',
    ];

    protected static bool $softDeletes = true;

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function aprobadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por_id');
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('gastos.campana_id', '=', $campanaId);
    }

    public static function scopeAprobados(QueryBuilder $query): QueryBuilder
    {
        return $query->where('gastos.estado', '=', 'aprobado');
    }

    public static function scopePendientesAprobacion(QueryBuilder $query): QueryBuilder
    {
        return $query->where('gastos.estado', '=', 'pendiente');
    }

    public static function scopePorCategoria(QueryBuilder $query, string $categoria): QueryBuilder
    {
        return $query->where('gastos.categoria', '=', $categoria);
    }

    /** Aprobados que todavia no se han reportado al CNE. */
    public static function scopePendientesReporte(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->where('gastos.estado', '=', 'aprobado')
            ->where('gastos.reportado_cne', '=', false);
    }
}
