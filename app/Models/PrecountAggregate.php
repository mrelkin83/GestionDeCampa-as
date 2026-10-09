<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Resultado acumulado de un candidato en un ambito territorial.
 *
 * Es la tabla que sostiene el tablero de resultados en vivo: se rehace al
 * validar cada acta, de modo que la consulta publica no tiene que sumar
 * los votos mesa por mesa. Ya hace de cache, y por eso aqui no se cachea
 * otra vez en memoria como hacia el sistema anterior con Redis.
 */
final class PrecountAggregate extends Model
{
    protected static string $table = 'precount_aggregates';

    protected static array $fillable = [
        'scope_type',
        'scope_id',
        'election_position_id',
        'candidate_id',
        'votos',
        'porcentaje',
        'updated_at',
    ];

    protected static array $casts = ['votos' => 'int', 'porcentaje' => 'decimal:2'];

    /** La tabla no tiene created_at: solo updated_at, que se escribe a mano. */
    protected static bool $timestamps = false;

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidato::class, 'candidate_id');
    }

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }
}
