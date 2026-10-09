<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Plantilla de comunicacion de una campana.
 *
 * El contenido admite variables entre dobles llaves ({{nombre}},
 * {{municipio}}...) que se sustituyen con los datos del votante al enviar
 * o al previsualizar.
 */
final class ComunicacionTemplate extends Model
{
    protected static string $table = 'templates_comunicacion';

    protected static array $fillable = [
        'campana_id',
        'created_by_id',
        'nombre',
        'canal',
        'asunto',
        'contenido',
        'variables_disponibles',
        'activo',
        'veces_usado',
        'ultima_vez_usado',
    ];

    protected static array $casts = [
        'variables_disponibles' => 'array',
        'activo' => 'boolean',
        'veces_usado' => 'int',
        'ultima_vez_usado' => 'datetime',
    ];

    protected static bool $softDeletes = true;

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function campanasComunicacion(): HasMany
    {
        return $this->hasMany(CampanaComunicacion::class, 'template_id');
    }

    public static function scopeCampana(QueryBuilder $query, int $campanaId): QueryBuilder
    {
        return $query->where('templates_comunicacion.campana_id', '=', $campanaId);
    }

    public static function scopeActivos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('templates_comunicacion.activo', '=', true);
    }

    public static function scopePorCanal(QueryBuilder $query, string $canal): QueryBuilder
    {
        return $query->where('templates_comunicacion.canal', '=', $canal);
    }
}
