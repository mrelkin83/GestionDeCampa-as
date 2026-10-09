<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Envio masivo de comunicaciones dentro de una campana electoral.
 *
 * Su ciclo de vida es borrador -> programada -> enviando -> completada,
 * con cancelada y fallida como salidas. Mientras esta en borrador o
 * programada se puede editar, programar, cancelar y borrar; desde que
 * empieza a enviarse, no.
 *
 * Ojo con el nombre: 'campana_id' es la campana electoral a la que
 * pertenece, y esta fila es una campana de comunicacion dentro de ella.
 */
final class CampanaComunicacion extends Model
{
    protected static string $table = 'campanas_comunicacion';

    protected static array $fillable = [
        'campana_id',
        'template_id',
        'segmento_id',
        'created_by_id',
        'nombre',
        'descripcion',
        'canal',
        'canales',
        'asunto',
        'contenido',
        'audiencia_tipo',
        'votantes_ids',
        'total_destinatarios',
        'estado',
        'fecha_programada',
        'fecha_inicio_envio',
        'fecha_fin_envio',
        'total_enviados',
        'total_entregados',
        'total_fallidos',
        'total_abiertos',
        'total_clicks',
        'tasa_entrega',
        'tasa_apertura',
        'costo_estimado',
        'costo_real',
        'configuracion',
        'notas',
    ];

    protected static array $casts = [
        'canales' => 'array',
        'votantes_ids' => 'array',
        'total_destinatarios' => 'int',
        'fecha_programada' => 'datetime',
        'fecha_inicio_envio' => 'datetime',
        'fecha_fin_envio' => 'datetime',
        'total_enviados' => 'int',
        'total_entregados' => 'int',
        'total_fallidos' => 'int',
        'total_abiertos' => 'int',
        'total_clicks' => 'int',
        'tasa_entrega' => 'decimal:2',
        'tasa_apertura' => 'decimal:2',
        'costo_estimado' => 'decimal:2',
        'costo_real' => 'decimal:2',
        'configuracion' => 'array',
    ];

    protected static bool $softDeletes = true;

    /** Estados en los que el envio todavia se puede editar o cancelar. */
    public const EDITABLES = ['borrador', 'programada'];

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ComunicacionTemplate::class, 'template_id');
    }

    public function segmento(): BelongsTo
    {
        return $this->belongsTo(Segmento::class, 'segmento_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class, 'campana_comunicacion_id');
    }

    /** Indica si el envio admite todavia cambios. */
    public function esEditable(): bool
    {
        return in_array((string) $this->getAttribute('estado'), self::EDITABLES, true);
    }

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('campanas_comunicacion.campana_id', '=', $campanaId);
    }

    public static function scopeProgramadas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('campanas_comunicacion.estado', '=', 'programada');
    }

    /**
     * El scope del original filtraba por 'enviada', un estado que el ENUM
     * de la tabla nunca tuvo: el valor real es 'completada'.
     */
    public static function scopeCompletadas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('campanas_comunicacion.estado', '=', 'completada');
    }

    public static function scopePorCanal(QueryBuilder $query, string $canal): QueryBuilder
    {
        return $query->where('campanas_comunicacion.canal', '=', $canal);
    }
}
