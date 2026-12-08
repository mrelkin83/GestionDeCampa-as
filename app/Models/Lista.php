<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/**
 * Lista de una corporacion (partido, movimiento, agrupacion o coalicion) en UN cargo.
 * Su fila `candidates.tipo = 'agrupacion'` guarda los votos solo por el logo.
 */
final class Lista extends Model
{
    protected static string $table = 'listas';

    protected static array $fillable = ['election_position_id', 'numero', 'nombre', 'tipo', 'es_coalicion', 'activo'];

    protected static array $casts = ['es_coalicion' => 'boolean', 'activo' => 'boolean'];

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }

    public function candidatos(): HasMany
    {
        return $this->hasMany(Candidato::class, 'lista_id');
    }
}
