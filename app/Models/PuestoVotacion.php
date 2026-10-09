<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Puesto de votacion. Es donde se agrupan las mesas y donde se dirige al
 * votante el dia de la eleccion.
 */
final class PuestoVotacion extends Model
{
    protected static string $table = 'puestos_votacion';

    protected static array $fillable = [
        'codigo',
        'municipio_id',
        'zona_electoral_id',
        'nombre',
        'direccion',
        'barrio',
        'tipo_ubicacion',
        'numero_mesas',
        'votantes_habilitados',
        'zona',
        'latitud',
        'longitud',
        'location',
        'accesibilidad_discapacitados',
        'transporte_publico',
        'parqueadero',
        'observaciones',
        'metadata',
    ];

    protected static array $casts = [
        'numero_mesas' => 'int',
        'votantes_habilitados' => 'int',
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
        'accesibilidad_discapacitados' => 'boolean',
        'transporte_publico' => 'boolean',
        'parqueadero' => 'boolean',
        'metadata' => 'array',
    ];

    /** @var list<string> */
    protected static array $spatial = ['location'];

    /**
     * Deriva la geometria a partir de latitud y longitud.
     *
     * La busqueda de puestos cercanos usa las coordenadas, pero quien crea
     * o edita un puesto (API, semillas, importacion) solo rellena latitud y
     * longitud. Sin esta derivacion, la columna geometrica quedaria vacia y
     * el puesto seria invisible para esa busqueda salvo que alguien
     * escribiera el WKT a mano. Es el mismo comportamiento que ya tenia el
     * sistema anterior.
     */
    protected function beforeSave(): void
    {
        $latitud = $this->getAttribute('latitud');
        $longitud = $this->getAttribute('longitud');

        if ($latitud === null || $longitud === null) {
            return;
        }

        $this->setAttribute('location', sprintf('POINT(%s %s)', $longitud, $latitud));
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function zonaElectoral(): BelongsTo
    {
        return $this->belongsTo(ZonaElectoral::class, 'zona_electoral_id');
    }

    public function mesas(): HasMany
    {
        return $this->hasMany(Mesa::class, 'puesto_votacion_id');
    }

    public function tieneCoordenadas(): bool
    {
        return $this->getAttribute('latitud') !== null && $this->getAttribute('longitud') !== null;
    }
}
