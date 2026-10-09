<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\HasMany;

/**
 * Version del censo electoral: un corte con fecha, publicado por la
 * Registraduria. Solo una version deberia estar 'activa' a la vez.
 */
final class CensoVersion extends Model
{
    protected static string $table = 'censo_versiones';

    protected static array $fillable = [
        'nombre',
        'codigo',
        'fecha_corte',
        'fecha_publicacion',
        'fuente',
        'total_registros',
        'estado',
        'descripcion',
        'metadata',
    ];

    protected static array $casts = [
        'fecha_corte' => 'date',
        'fecha_publicacion' => 'date',
        'total_registros' => 'int',
        'metadata' => 'array',
    ];

    public function registros(): HasMany
    {
        return $this->hasMany(CensoElectoral::class, 'version_id');
    }

    public function importaciones(): HasMany
    {
        return $this->hasMany(CensoImportacion::class, 'version_id');
    }

    public static function scopeActiva(QueryBuilder $query): QueryBuilder
    {
        return $query->where('censo_versiones.estado', '=', 'activa');
    }
}
