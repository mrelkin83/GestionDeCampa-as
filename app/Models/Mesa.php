<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Mesa de votacion. Unidad minima del preconteo: cada acta corresponde a
 * una mesa y un cargo.
 */
final class Mesa extends Model
{
    protected static string $table = 'mesas';

    protected static array $fillable = [
        'numero',
        'puesto_votacion_id',
        'genero',
        'votantes_habilitados',
        'numero_inicial',
        'numero_final',
        'es_especial',
        'tipo_especial',
        'metadata',
    ];

    protected static array $casts = [
        'votantes_habilitados' => 'int',
        'numero_inicial' => 'int',
        'numero_final' => 'int',
        'es_especial' => 'boolean',
        'metadata' => 'array',
    ];

    public function puestoVotacion(): BelongsTo
    {
        return $this->belongsTo(PuestoVotacion::class, 'puesto_votacion_id');
    }

    /** Filtra por genero de la mesa: M, F o X (mixta). */
    public static function scopeGenero(QueryBuilder $query, string $genero): QueryBuilder
    {
        return $query->where('mesas.genero', '=', $genero);
    }

    /** Solo mesas especiales (militares, carcelarias...). */
    public static function scopeEspeciales(QueryBuilder $query): QueryBuilder
    {
        return $query->where('mesas.es_especial', '=', true);
    }
}
