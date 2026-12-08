<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Topes legales de la campana ante el CNE.
 *
 * Hay como maximo una fila por campana (la tabla lo impone con una clave
 * unica). Guarda los limites de gasto y de donacion individual, los
 * acumulados y las tres banderas de alerta que recalculan
 * DonacionController::confirmar() y GastoController::aprobar().
 */
final class TopeLegal extends Model
{
    protected static string $table = 'topes_legales';

    protected static array $fillable = [
        'campana_id',
        'tipo_eleccion',
        'nivel',
        'ano_eleccion',
        'tope_gastos',
        'tope_donaciones_individuales',
        'limite_efectivo',
        'fuente_normativa',
        'fecha_fuente',
        'actualizado_por_id',
        'total_donaciones_actual',
        'total_gastos_actual',
        'porcentaje_tope_gastos',
        'porcentaje_tope_donaciones',
        'alerta_80_porciento',
        'alerta_90_porciento',
        'alerta_excedido',
        'ultima_actualizacion',
    ];

    protected static array $casts = [
        'ano_eleccion' => 'int',
        'tope_gastos' => 'decimal:2',
        'tope_donaciones_individuales' => 'decimal:2',
        'limite_efectivo' => 'decimal:2',
        'fecha_fuente' => 'date',
        'total_donaciones_actual' => 'decimal:2',
        'total_gastos_actual' => 'decimal:2',
        'porcentaje_tope_gastos' => 'decimal:2',
        'porcentaje_tope_donaciones' => 'decimal:2',
        'alerta_80_porciento' => 'boolean',
        'alerta_90_porciento' => 'boolean',
        'alerta_excedido' => 'boolean',
        'ultima_actualizacion' => 'datetime',
    ];

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    /** El tope de la campana, o null si nunca se configuro. */
    public static function deCampana(int $campanaId): ?self
    {
        /** @var self|null $tope */
        $tope = self::where('topes_legales.campana_id', '=', $campanaId)->first();

        return $tope;
    }
}
