<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Municipio, distrito o corregimiento departamental. Su codigo de cinco
 * digitos concatena el del departamento y el del municipio.
 */
final class Municipio extends Model
{
    protected static string $table = 'municipios';

    protected static array $fillable = [
        'codigo',
        'codigo_departamento',
        'codigo_municipio',
        'nombre',
        'nombre_oficial',
        'departamento_id',
        'tipo',
        'poblacion',
        'area_km2',
        'altitud',
        'geom',
        'metadata',
    ];

    protected static array $casts = [
        'poblacion' => 'int',
        'area_km2' => 'decimal:2',
        'altitud' => 'int',
        'metadata' => 'array',
    ];

    /** @var list<string> */
    protected static array $spatial = ['geom'];

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function zonasElectorales(): HasMany
    {
        return $this->hasMany(ZonaElectoral::class, 'municipio_id');
    }

    public function puestosVotacion(): HasMany
    {
        return $this->hasMany(PuestoVotacion::class, 'municipio_id');
    }

    public function campanas(): HasMany
    {
        return $this->hasMany(Campana::class, 'municipio_id');
    }

    public static function scopeDepartamento(QueryBuilder $query, int $departamentoId): QueryBuilder
    {
        return $query->where('municipios.departamento_id', '=', $departamentoId);
    }

    /** Solo capitales: el sistema las identifica por el tipo del municipio. */
    public static function scopeCapitales(QueryBuilder $query): QueryBuilder
    {
        return $query->whereIn('municipios.tipo', ['distrito', 'capital']);
    }
}
