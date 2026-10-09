<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Zona electoral dentro de un municipio: comuna, corregimiento o zona.
 */
final class ZonaElectoral extends Model
{
    protected static string $table = 'zonas_electorales';

    protected static array $fillable = [
        'codigo',
        'municipio_id',
        'tipo',
        'nombre',
        'numero',
        'poblacion',
        'geom',
        'metadata',
    ];

    protected static array $casts = [
        'numero' => 'int',
        'poblacion' => 'int',
        'metadata' => 'array',
    ];

    /** @var list<string> */
    protected static array $spatial = ['geom'];

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function puestosVotacion(): HasMany
    {
        return $this->hasMany(PuestoVotacion::class, 'zona_electoral_id');
    }
}
