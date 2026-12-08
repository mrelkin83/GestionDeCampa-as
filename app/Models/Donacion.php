<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Expression;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Donacion recibida por una campana.
 *
 * Nace 'pendiente' y solo empieza a contar para los topes legales cuando
 * se confirma. Las donaciones en especie y en servicio llevan el importe
 * en valor_estimado_especie en lugar de monto, de ahi que todas las sumas
 * usen el COALESCE de ambas columnas.
 */
final class Donacion extends Model
{
    protected static string $table = 'donaciones';

    protected static array $fillable = [
        'campana_id',
        'donante_id',
        'registrado_por_id',
        'monto',
        'moneda',
        'tipo',
        'fecha_donacion',
        'fecha_registro',
        'concepto',
        'numero_comprobante',
        'numero_cuenta_destino',
        'descripcion_especie',
        'valor_estimado_especie',
        'documentos_soporte',
        'recibo_url',
        'estado',
        'notas',
        'reportada_cne',
        'fecha_reporte_cne',
        'numero_reporte_cne',
        'reporte_cne_id',
        'excede_tope_individual',
        'requiere_validacion',
        'observaciones_validacion',
    ];

    protected static array $casts = [
        'monto' => 'decimal:2',
        'fecha_donacion' => 'date',
        'fecha_registro' => 'date',
        'valor_estimado_especie' => 'decimal:2',
        'documentos_soporte' => 'array',
        'reportada_cne' => 'boolean',
        'fecha_reporte_cne' => 'date',
        'excede_tope_individual' => 'boolean',
        'requiere_validacion' => 'boolean',
    ];

    protected static bool $softDeletes = true;

    /**
     * Importe que cuenta para los topes: el valor estimado si la donacion
     * fue en especie o en servicio, y el monto en cualquier otro caso.
     */
    public static function importeComputable(): Expression
    {
        return new Expression('COALESCE(`donaciones`.`valor_estimado_especie`, `donaciones`.`monto`)');
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function donante(): BelongsTo
    {
        return $this->belongsTo(Donante::class, 'donante_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('donaciones.campana_id', '=', $campanaId);
    }

    public static function scopeConfirmadas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('donaciones.estado', '=', 'confirmada');
    }

    /** Confirmadas que todavia no se han reportado al CNE. */
    public static function scopePendientesReporte(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->where('donaciones.estado', '=', 'confirmada')
            ->where('donaciones.reportada_cne', '=', false);
    }
}
