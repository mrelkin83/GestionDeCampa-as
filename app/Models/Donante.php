<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Donante de una campana: persona natural, persona juridica o anonimo.
 *
 * Los acumulados (total_donado, numero_donaciones y las fechas de primera
 * y ultima donacion) no los escribe nadie a mano: los recalcula
 * DonacionController al registrar una donacion.
 */
final class Donante extends Model
{
    protected static string $table = 'donantes';

    protected static array $fillable = [
        'campana_id',
        'tipo',
        'documento',
        'tipo_documento',
        'nombres',
        'apellidos',
        'razon_social',
        'nit',
        'representante_legal',
        'email',
        'telefono',
        'direccion',
        'municipio_id',
        'total_donado',
        'numero_donaciones',
        'fecha_primera_donacion',
        'fecha_ultima_donacion',
        'categoria',
        'notas',
        'acepta_publicacion',
        'es_valido',
        'razon_invalido',
    ];

    protected static array $casts = [
        'total_donado' => 'decimal:2',
        'numero_donaciones' => 'int',
        'fecha_primera_donacion' => 'date',
        'fecha_ultima_donacion' => 'date',
        'acepta_publicacion' => 'boolean',
        'es_valido' => 'boolean',
    ];

    protected static array $appends = [
        'nombre_completo',
    ];

    protected static bool $softDeletes = true;

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function donaciones(): HasMany
    {
        return $this->hasMany(Donacion::class, 'donante_id');
    }

    // -----------------------------------------------------------------
    // Atributos calculados
    // -----------------------------------------------------------------

    public function getNombreCompletoAttribute(): string
    {
        if ($this->getAttribute('tipo') === 'persona_juridica') {
            $razonSocial = $this->getAttribute('razon_social');

            return $razonSocial === null || $razonSocial === '' ? 'Sin nombre' : (string) $razonSocial;
        }

        return trim(implode(' ', array_filter([
            $this->getAttribute('nombres'),
            $this->getAttribute('apellidos'),
        ])));
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('donantes.campana_id', '=', $campanaId);
    }

    /** Donantes que superan un monto acumulado; 10 millones por defecto. */
    public static function scopeGrandes(QueryBuilder $query, float $minimo = 10000000): QueryBuilder
    {
        return $query->where('donantes.total_donado', '>=', $minimo);
    }
}
