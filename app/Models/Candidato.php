<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/** Candidato que compite por un cargo electoral. */
final class Candidato extends Model
{
    protected static string $table = 'candidates';

    protected static array $fillable = [
        'election_position_id',
        'lista_id',
        'tipo',
        'orden_inscripcion',
        'nombre',
        'partido_politico',
        'numero_tarjeton',
        'foto_url',
        'activo',
    ];

    protected static array $casts = ['activo' => 'boolean'];

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PrecountVote::class, 'candidate_id');
    }

    public static function scopeActivos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('candidates.activo', '=', true);
    }
}
