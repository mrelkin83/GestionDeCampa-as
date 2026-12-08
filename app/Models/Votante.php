<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;
use App\Core\Relations\HasMany;

/**
 * Votante del CRM politico.
 *
 * Pertenece siempre a una campana y es unico por (campana, documento):
 * dos campanas pueden tener al mismo ciudadano, cada una con su propio
 * registro, intencion de voto y scoring.
 */
final class Votante extends Model
{
    protected static string $table = 'votantes';

    protected static array $fillable = [
        'campana_id',
        'censo_id',
        'documento',
        'tipo_documento',
        'primer_nombre',
        'segundo_nombre',
        'primer_apellido',
        'segundo_apellido',
        'genero',
        'fecha_nacimiento',
        'edad',
        'celular',
        'telefono',
        'email',
        'direccion',
        'barrio',
        'departamento_id',
        'municipio_id',
        'zona_electoral_id',
        'puesto_votacion_id',
        'mesa_id',
        'intencion_voto',
        'probabilidad_voto',
        'scoring',
        'intereses',
        'observaciones',
        'es_lider',
        'tipo_lider',
        'alcance_estimado',
        'lider_asignado_id',
        'tags',
        'ocupacion',
        'nivel_educativo',
        'estrato_socioeconomico',
        'numero_contactos',
        'ultimo_contacto',
        'ultima_actualizacion_datos',
        'acepta_comunicaciones',
        'consentimiento_fecha',
        'consentimiento_medio',
        'consentimiento_revocado_fecha',
        'consentimiento_revocado_medio',
        'consentimiento_sensibles',
        'consentimiento_sensibles_fecha',
        'canales_preferidos',
        'estado',
        'es_verificado',
        'verificado_por_id',
        'fecha_verificacion',
        'datos_adicionales',
        // Logistica (movilizacion): solo el transporte es editable aqui; ya_voto se marca con MovilizacionService.
        'necesita_transporte',
        'punto_encuentro_id',
    ];

    protected static array $casts = [
        'fecha_nacimiento' => 'date',
        'edad' => 'int',
        'probabilidad_voto' => 'int',
        'scoring' => 'int',
        'intereses' => 'array',
        'es_lider' => 'boolean',
        'alcance_estimado' => 'int',
        'tags' => 'array',
        'estrato_socioeconomico' => 'decimal:1',
        'numero_contactos' => 'int',
        'ultimo_contacto' => 'datetime',
        'ultima_actualizacion_datos' => 'datetime',
        'acepta_comunicaciones' => 'boolean',
        'consentimiento_fecha' => 'datetime',
        'consentimiento_revocado_fecha' => 'datetime',
        'consentimiento_sensibles' => 'boolean',
        'consentimiento_sensibles_fecha' => 'datetime',
        'canales_preferidos' => 'array',
        'es_verificado' => 'boolean',
        'fecha_verificacion' => 'datetime',
        'datos_adicionales' => 'array',
        'ya_voto' => 'boolean',
        'ya_voto_at' => 'datetime',
        'necesita_transporte' => 'boolean',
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

    public function censo(): BelongsTo
    {
        return $this->belongsTo(CensoElectoral::class, 'censo_id');
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function zonaElectoral(): BelongsTo
    {
        return $this->belongsTo(ZonaElectoral::class, 'zona_electoral_id');
    }

    public function puestoVotacion(): BelongsTo
    {
        return $this->belongsTo(PuestoVotacion::class, 'puesto_votacion_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    /** Lider al que este votante reporta. */
    public function liderAsignado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'lider_asignado_id');
    }

    /** Votantes que este lider moviliza. */
    public function subordinados(): HasMany
    {
        return $this->hasMany(self::class, 'lider_asignado_id');
    }

    public function verificadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificado_por_id');
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(Contacto::class, 'votante_id');
    }

    public function segmentos(): BelongsToMany
    {
        // La pivote segmento_votante no tiene el par created_at/updated_at,
        // solo una columna 'agregado_en'. La capa de relaciones consulta el
        // esquema antes de insertar, asi que no se le agregan columnas que
        // no existen.
        return $this->belongsToMany(Segmento::class, 'segmento_votante', 'votante_id', 'segmento_id');
    }

    // -----------------------------------------------------------------
    // Atributos calculados
    // -----------------------------------------------------------------

    public function getNombreCompletoAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->getAttribute('primer_nombre'),
            $this->getAttribute('segundo_nombre'),
            $this->getAttribute('primer_apellido'),
            $this->getAttribute('segundo_apellido'),
        ])));
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('votantes.campana_id', '=', $campanaId);
    }

    public static function scopeLideres(QueryBuilder $query): QueryBuilder
    {
        return $query->where('votantes.es_lider', '=', true);
    }

    public static function scopeIntencionVoto(QueryBuilder $query, string $intencion): QueryBuilder
    {
        return $query->where('votantes.intencion_voto', '=', $intencion);
    }

    public static function scopeActivos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('votantes.estado', '=', 'activo');
    }

    public static function scopeAltoScoring(QueryBuilder $query, int $minimo = 70): QueryBuilder
    {
        return $query->where('votantes.scoring', '>=', $minimo);
    }
}
