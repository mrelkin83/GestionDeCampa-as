<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;

/** Cargo electoral de una eleccion: alcaldia, concejo, gobernacion... */
final class ElectionPosition extends Model
{
    protected static string $table = 'election_positions';

    protected static array $fillable = ['election_id', 'tipo', 'nombre', 'nivel', 'departamento_id', 'municipio_id', 'curules', 'tipo_eleccion', 'zona_electoral_id'];

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidato::class, 'election_position_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(PrecountRecord::class, 'election_position_id');
    }
}
