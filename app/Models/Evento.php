<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Dates;
use App\Core\Hash;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Evento de campana: mitin, reunion, puerta a puerta, capacitacion o
 * movilizacion.
 *
 * Pertenece a una campana y lleva su propio token de check-in por QR, con
 * el que se registra la asistencia real de los votantes convocados.
 */
final class Evento extends Model
{
    protected static string $table = 'eventos';

    protected static array $fillable = [
        'campana_id',
        'created_by_id',
        'nombre',
        'descripcion',
        'tipo',
        'fecha_inicio',
        'fecha_fin',
        'duracion_estimada',
        'ubicacion_nombre',
        'direccion',
        'municipio_id',
        'zona_electoral_id',
        'latitud',
        'longitud',
        'location',
        'capacidad_maxima',
        'meta_asistentes',
        'total_confirmados',
        'total_asistentes',
        'total_ausentes',
        'coordinador_id',
        'responsables_ids',
        'agenda',
        'materiales_necesarios',
        'estado',
        'presupuesto_estimado',
        'costo_real',
        'qr_code_url',
        'qr_code_token',
        'notas_finales',
        'calificacion',
        'fotos_urls',
    ];

    protected static array $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
        'duracion_estimada' => 'int',
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
        'capacidad_maxima' => 'int',
        'meta_asistentes' => 'int',
        'total_confirmados' => 'int',
        'total_asistentes' => 'int',
        'total_ausentes' => 'int',
        'responsables_ids' => 'array',
        'presupuesto_estimado' => 'decimal:2',
        'costo_real' => 'decimal:2',
        'calificacion' => 'decimal:1',
        'fotos_urls' => 'array',
    ];

    /** @var list<string> */
    protected static array $spatial = ['location'];

    protected static bool $softDeletes = true;

    /**
     * Completa lo que el evento necesita y nadie rellena a mano.
     *
     * El token de QR se genera al crear el evento, como hacia el hook
     * 'creating' del modelo anterior: sin el, la ruta publica de check-in
     * no tendria con que identificar al evento. Se conserva si ya existe,
     * porque invalidarlo al editar dejaria inservibles los codigos ya
     * impresos o repartidos.
     *
     * La geometria se deriva de latitud/longitud igual que en los puestos
     * de votacion: quien crea el evento solo envia coordenadas.
     */
    protected function beforeSave(): void
    {
        $token = $this->getAttribute('qr_code_token');

        if ($token === null || $token === '') {
            // 16 bytes en hexadecimal son 32 caracteres, la misma longitud
            // que generaba Str::random(32).
            $this->setAttribute('qr_code_token', Hash::randomToken(16));
        }

        $latitud = $this->getAttribute('latitud');
        $longitud = $this->getAttribute('longitud');

        if ($latitud !== null && $longitud !== null) {
            $this->setAttribute('location', sprintf('POINT(%s %s)', $longitud, $latitud));
        }
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function coordinador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinador_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function zonaElectoral(): BelongsTo
    {
        return $this->belongsTo(ZonaElectoral::class, 'zona_electoral_id');
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(EventoAsistencia::class, 'evento_id');
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    /** Eventos que aun no han ocurrido y siguen en pie. */
    public static function scopeProximos(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->where('eventos.fecha_inicio', '>', Dates::toSql(Dates::now()))
            ->whereIn('eventos.estado', ['planificado', 'confirmado'])
            ->orderBy('eventos.fecha_inicio');
    }

    public static function scopeFinalizados(QueryBuilder $query): QueryBuilder
    {
        return $query->where('eventos.estado', '=', 'finalizado');
    }

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('eventos.campana_id', '=', $campanaId);
    }

    // -----------------------------------------------------------------
    // Calculos de asistencia
    // -----------------------------------------------------------------

    /** Porcentaje de los confirmados que efectivamente asistieron. */
    public function tasaAsistencia(): float
    {
        $confirmados = (int) $this->getAttribute('total_confirmados');

        if ($confirmados <= 0) {
            return 0.0;
        }

        return round(((int) $this->getAttribute('total_asistentes') / $confirmados) * 100, 2);
    }

    /** Porcentaje de la meta de asistentes que se alcanzo. */
    public function porcentajeMeta(): float
    {
        $meta = (int) $this->getAttribute('meta_asistentes');

        if ($meta <= 0) {
            return 0.0;
        }

        return round(((int) $this->getAttribute('total_asistentes') / $meta) * 100, 2);
    }
}
