<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;

/**
 * Segmento de votantes de una campana.
 *
 * Puede ser dinamico (se recalcula aplicando sus criterios sobre los
 * votantes) o estatico (lista fija guardada en la pivote).
 */
final class Segmento extends Model
{
    protected static string $table = 'segmentos';

    protected static array $fillable = [
        'campana_id',
        'created_by_id',
        'nombre',
        'descripcion',
        'criterios',
        'total_votantes',
        'es_dinamico',
        'ultima_actualizacion',
    ];

    protected static array $casts = [
        'criterios' => 'array',
        'total_votantes' => 'int',
        'es_dinamico' => 'boolean',
        'ultima_actualizacion' => 'datetime',
    ];

    protected static array $appends = ['tipo'];

    /**
     * Compatibilidad de contrato: la API siempre expuso
     * tipo=dinamico|estatico, pero la tabla solo tiene el booleano
     * es_dinamico. El frontend depende de este campo.
     */
    public function getTipoAttribute(): string
    {
        return (bool) $this->getAttribute('es_dinamico') ? 'dinamico' : 'estatico';
    }

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function votantes(): BelongsToMany
    {
        return $this->belongsToMany(Votante::class, 'segmento_votante', 'segmento_id', 'votante_id');
    }

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('segmentos.campana_id', '=', $campanaId);
    }

    public static function scopeDinamicos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('segmentos.es_dinamico', '=', true);
    }

    public static function scopeEstaticos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('segmentos.es_dinamico', '=', false);
    }
}
