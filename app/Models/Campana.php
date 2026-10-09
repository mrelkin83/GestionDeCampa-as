<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;
use App\Core\Relations\HasMany;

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
        'votos_obtenidos' => 'int',
        'porcentaje_votos' => 'decimal:2',
        'resultado_ganador' => 'boolean',
        'fecha_eleccion' => 'date',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
    ];

    protected static bool $softDeletes = true;

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function cargoElectoral(): BelongsTo
    {
        return $this->belongsTo(CargoElectoral::class, 'cargo_electoral_id');
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'campana_user', 'campana_id', 'user_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(Evento::class, 'campana_id');
    }

    public function votantes(): HasMany
    {
        return $this->hasMany(Votante::class, 'campana_id');
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public static function scopeActivas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('campanas.estado', '=', 'activa');
    }

    public static function scopeDepartamento(QueryBuilder $query, int $departamentoId): QueryBuilder
    {
        return $query->where('campanas.departamento_id', '=', $departamentoId);
    }

    // -----------------------------------------------------------------
    // Slug
    // -----------------------------------------------------------------

    /**
     * Slug libre derivado del nombre, anadiendo un sufijo numerico si ya
     * esta tomado.
     *
     * Cuenta tambien las campanas borradas: la columna es unica en la
     * tabla y una campana con borrado logico sigue ocupando su slug, asi
     * que ignorarlas llevaria a un choque de clave unica.
     */
    public static function slugUnico(string $nombre): string
    {
        $base = self::slugify($nombre);

        if ($base === '') {
            $base = 'campana';
        }

        $slug = $base;
        $sufijo = 1;

        while (self::where('campanas.slug', '=', $slug)->withTrashed()->exists()) {
            $slug = $base . '-' . $sufijo;
            ++$sufijo;
        }

        return $slug;
    }

    /**
     * Convierte un texto en slug. Transcribe a mano los caracteres del
     * espanol porque el proyecto no depende de la extension intl.
     */
    private static function slugify(string $texto): string
    {
        $texto = strtr(mb_strtolower($texto, 'UTF-8'), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
            'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
            'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);

        $texto = (string) preg_replace('/[^a-z0-9]+/', '-', $texto);

        return trim($texto, '-');
    }
}
