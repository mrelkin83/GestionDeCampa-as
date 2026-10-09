<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\HasMany;

/** Eleccion: el acto electoral del que cuelgan los cargos del preconteo. */
final class Election extends Model
{
    protected static string $table = 'elections';

    protected static array $fillable = ['year', 'tipo', 'fecha', 'nombre', 'activa'];

    protected static array $casts = ['year' => 'int', 'fecha' => 'date', 'activa' => 'boolean'];

    public function positions(): HasMany
    {
        return $this->hasMany(ElectionPosition::class, 'election_id');
    }

    public static function scopeActivas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('elections.activa', '=', true);
    }
}
