<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;

/**
 * Campana electoral. Es la unidad de aislamiento del sistema: casi todos
 * los datos (votantes, eventos, gastos, donaciones) pertenecen a una
 * campana y solo son visibles para quien tiene acceso a ella.
 */
final class Campana extends Model
{
    protected static string $table = 'campanas';

    protected static array $fillable = [
        'nombre',
        'slug',
        'cargo_electoral_id',
        'fecha_eleccion',
        'tipo_eleccion',
        'departamento_id',
        'municipio_id',
        'candidato_nombre',
        'candidato_documento',
        'partido_politico',
        'coalicion',
        'slogan',
        'logo_url',
        'colores_campana',
        'tope_gastos',
        'tope_donaciones_individuales',
        'estado',
        'fecha_inicio',
        'fecha_fin',
        'votos_obtenidos',
        'porcentaje_votos',
        'resultado_ganador',
        'configuracion',
        'metadata',
    ];

    protected static array $casts = [
        'colores_campana' => 'array',
        'configuracion' => 'array',
        'metadata' => 'array',
        'tope_gastos' => 'decimal:2',
        'tope_donaciones_individuales' => 'decimal:2',
        'total_donaciones' => 'decimal:2',
        'total_gastos' => 'decimal:2',
        'porcentaje_votos' => 'decimal:2',
        'resultado_ganador' => 'boolean',
        'fecha_eleccion' => 'date',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
    ];

    protected static bool $softDeletes = true;

    public function cargoElectoral(): BelongsTo
    {
        return $this->belongsTo(CargoElectoral::class, 'cargo_electoral_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'campana_user', 'campana_id', 'user_id');
    }
}
