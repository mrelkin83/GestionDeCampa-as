<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/** Votos de un candidato en un acta de preconteo. */
final class PrecountVote extends Model
{
    protected static string $table = 'precount_votes';

    protected static array $fillable = ['precount_record_id', 'candidate_id', 'votos'];

    protected static array $casts = ['votos' => 'int'];

    public function record(): BelongsTo
    {
        return $this->belongsTo(PrecountRecord::class, 'precount_record_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidato::class, 'candidate_id');
    }
}
