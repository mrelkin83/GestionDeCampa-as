<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\HasMany;

/**
 * Departamento de Colombia. Nivel superior de la division territorial
 * electoral; su codigo es el de dos digitos de la Registraduria.
 */
final class Departamento extends Model
{
    protected static string $table = 'departamentos';

    protected static array $fillable = [
        'codigo',
        'nombre',
        'nombre_oficial',
        'capital',
        'poblacion',
        'area_km2',
        'region',
        'geom',
        'metadata',
    ];

    protected static array $casts = [
        'poblacion' => 'int',
        'area_km2' => 'decimal:2',
        'metadata' => 'array',
    ];

    /** @var list<string> */
    protected static array $spatial = ['geom'];

    public function municipios(): HasMany
    {
        return $this->hasMany(Municipio::class, 'departamento_id');
    }

    public function campanas(): HasMany
    {
        return $this->hasMany(Campana::class, 'departamento_id');
    }

    /** Filtra por region: Andina, Caribe, Pacifica, Orinoquia, Amazonia, Insular. */
    public static function scopeRegion(QueryBuilder $query, string $region): QueryBuilder
    {
        return $query->where('region', '=', $region);
    }

    public static function scopeByPoblacion(QueryBuilder $query): QueryBuilder
    {
        return $query->orderBy('poblacion', 'desc');
    }
}
