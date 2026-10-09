<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Registro del censo electoral de la Registraduria, versionado por corte.
 *
 * Es la fuente oficial: un votante del CRM puede vincularse a su registro
 * del censo para heredar puesto de votacion y mesa.
 */
final class CensoElectoral extends Model
{
    protected static string $table = 'censo_electoral';

    protected static array $fillable = [
        'version_id',
        'documento',
        'tipo_documento',
        'primer_nombre',
        'segundo_nombre',
        'primer_apellido',
        'segundo_apellido',
        'genero',
        'fecha_nacimiento',
        'edad',
        'departamento_id',
        'municipio_id',
        'puesto_votacion_id',
        'mesa_id',
        'numero_mesa',
        'departamento_residencia_id',
        'municipio_residencia_id',
        'direccion_residencia',
        'barrio_residencia',
        'telefono',
        'celular',
        'email',
        'estado_activo',
        'estado_registro',
        'hash_registro',
    ];

    protected static array $casts = [
        'fecha_nacimiento' => 'date',
        'edad' => 'int',
        'estado_activo' => 'boolean',
    ];

    protected static array $appends = ['nombre_completo'];

    public function version(): BelongsTo
    {
        return $this->belongsTo(CensoVersion::class, 'version_id');
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function puestoVotacion(): BelongsTo
    {
        return $this->belongsTo(PuestoVotacion::class, 'puesto_votacion_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->getAttribute('primer_nombre'),
            $this->getAttribute('segundo_nombre'),
            $this->getAttribute('primer_apellido'),
            $this->getAttribute('segundo_apellido'),
        ])));
    }

    /** Solo registros habilitados para votar. */
    public static function scopeHabilitados(QueryBuilder $query): QueryBuilder
    {
        return $query->where('censo_electoral.estado_activo', '=', true);
    }

    public static function scopeVersion(QueryBuilder $query, int $versionId): QueryBuilder
    {
        return $query->where('censo_electoral.version_id', '=', $versionId);
    }
}
