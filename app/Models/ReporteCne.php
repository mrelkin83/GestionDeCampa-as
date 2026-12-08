<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Libro de ingresos y gastos generado para el CNE (tabla `reportes_cne`).
 *
 * Cada generacion deja una fila con el hash SHA-256 del archivo, el periodo, quien lo genero y los ids de
 * los registros incluidos. NO es el formato oficial de Cuentas Claras: es un respaldo de la campana.
 */
final class ReporteCne extends Model
{
    protected static string $table = 'reportes_cne';

    protected static array $fillable = [
        'campana_id',
        'generado_por_id',
        'tipo',
        'formato',
        'fecha_inicio_periodo',
        'fecha_fin_periodo',
        'total_donaciones',
        'monto_total_donaciones',
        'total_gastos',
        'monto_total_gastos',
        'archivo_pdf_url',
        'archivo_excel_url',
        'archivo_hash',
        'archivo_bytes',
        'archivo_ruta',
        'incluye_codigo_cne',
        'resumen',
        'ids_incluidos',
        'estado',
        'marcado_at',
        'marcado_por_id',
        'marcados_gastos',
        'marcados_donaciones',
        'desmarcado_at',
        'desmarcado_por_id',
        'desmarcado_motivo',
    ];

    protected static array $casts = [
        'fecha_inicio_periodo' => 'date',
        'fecha_fin_periodo' => 'date',
        'total_donaciones' => 'int',
        'total_gastos' => 'int',
        'monto_total_donaciones' => 'decimal:2',
        'monto_total_gastos' => 'decimal:2',
        'archivo_bytes' => 'int',
        'incluye_codigo_cne' => 'boolean',
        'resumen' => 'array',
        'ids_incluidos' => 'array',
        'marcado_at' => 'datetime',
        'desmarcado_at' => 'datetime',
        'marcados_gastos' => 'int',
        'marcados_donaciones' => 'int',
    ];

    public function generadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generado_por_id');
    }

    /** True si el libro tiene registros marcados como reportados y la marca sigue vigente. */
    public function estaMarcado(): bool
    {
        return $this->getAttribute('marcado_at') !== null && $this->getAttribute('desmarcado_at') === null;
    }
}
