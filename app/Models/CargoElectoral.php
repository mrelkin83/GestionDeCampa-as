<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\HasMany;

/**
 * Cargo al que se aspira (Gobernador, Alcalde, Senador...). Define el
 * nivel territorial y el tipo de eleccion de la campana.
 */
final class CargoElectoral extends Model
{
    protected static string $table = 'cargos_electorales';

    protected static array $fillable = [
        'nombre',
        'tipo_eleccion',
        'nivel',
        'descripcion',
        'periodo_anos',
        'permite_reeleccion',
        'requisitos',
    ];

    protected static array $casts = [
        'requisitos' => 'array',
        'permite_reeleccion' => 'boolean',
        'periodo_anos' => 'int',
    ];

    public function campanas(): HasMany
    {
        return $this->hasMany(Campana::class, 'cargo_electoral_id');
    }
}
