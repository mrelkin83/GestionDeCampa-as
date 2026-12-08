<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\HasMany;
use App\Core\Relations\HasOne;

/**
 * Acta de preconteo de una mesa para un cargo.
 *
 * Se versiona: una mesa puede reportar varias veces el mismo cargo y cada
 * reporte guarda su propia version, de modo que ninguna correccion borra
 * lo que se dijo antes. Solo las actas VALIDADA entran en los resultados
 * agregados.
 *
 * polling_table_id no tiene clave ajena, igual que en el esquema original.
 */
final class PrecountRecord extends Model
{
    protected static string $table = 'precount_records';

    protected static array $fillable = [
        'polling_table_id',
        'election_position_id',
        'version',
        'uuid_cliente',
        'total_sufragantes',
        'votos_nulos',
        'votos_blanco',
        'blanco_reportado',
        'votos_no_marcados',
        'observaciones',
        'estado',
    ];

    protected static array $casts = [
        'version' => 'int',
        'total_sufragantes' => 'int',
        'votos_nulos' => 'int',
        'votos_blanco' => 'int',
        'blanco_reportado' => 'boolean',
        'votos_no_marcados' => 'int',
    ];

    public const ESTADO_CARGADA = 'CARGADA';
    public const ESTADO_REPORTADA = 'REPORTADA';
    public const ESTADO_OBSERVADA = 'OBSERVADA';
    public const ESTADO_VALIDADA = 'VALIDADA';

    /** Version validada que dejo de ser vigente porque se valido una mas nueva (historico). */
    public const ESTADO_REEMPLAZADA = 'REEMPLAZADA';

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function pollingTable(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'polling_table_id');
    }

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PrecountVote::class, 'precount_record_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(PrecountEvidence::class, 'precount_record_id');
    }

    public function metadata(): HasOne
    {
        return $this->hasOne(PrecountMetadata::class, 'precount_record_id');
    }

    public function validations(): HasMany
    {
        return $this->hasMany(PrecountValidation::class, 'precount_record_id');
    }

    // -----------------------------------------------------------------
    // Cuentas del acta
    // -----------------------------------------------------------------

    /** Suma de los votos atribuidos a candidatos. */
    public function getVotosCandidatosAttribute(): int
    {
        $cargados = $this->getRelations()['votes'] ?? null;

        if (is_array($cargados)) {
            $total = 0;

            foreach ($cargados as $voto) {
                $total += (int) $voto->getAttribute('votos');
            }

            return $total;
        }

        return (int) $this->votes()->sum('precount_votes.votos');
    }

    /**
     * Total de tarjetones contados: los de candidatos mas los votos en
     * blanco, los nulos y los no marcados. Debe cuadrar con total_sufragantes.
     */
    public function getTotalVotosAttribute(): int
    {
        return $this->getVotosCandidatosAttribute()
            + (int) $this->getAttribute('votos_blanco')
            + (int) $this->getAttribute('votos_nulos')
            + (int) $this->getAttribute('votos_no_marcados');
    }

    /** Siguiente version para la pareja mesa/cargo. */
    public static function siguienteVersion(int $mesaId, int $cargoId): int
    {
        $maxima = self::where('precount_records.polling_table_id', '=', $mesaId)
            ->where('precount_records.election_position_id', '=', $cargoId)
            ->max('precount_records.version');

        return $maxima === null ? 1 : ((int) $maxima) + 1;
    }

    /** True si la excepcion es la colision de la clave unique_acta_version (carrera de versiones). */
    public static function esColisionDeVersion(\PDOException $e): bool
    {
        return str_contains($e->getMessage(), 'unique_acta_version');
    }

    public static function scopeByEstado(QueryBuilder $query, string $estado): QueryBuilder
    {
        return $query->where('precount_records.estado', '=', $estado);
    }

    public static function scopeByCargo(QueryBuilder $query, int $cargoId): QueryBuilder
    {
        return $query->where('precount_records.election_position_id', '=', $cargoId);
    }

    public static function scopeValidadas(QueryBuilder $query): QueryBuilder
    {
        return $query->where('precount_records.estado', '=', self::ESTADO_VALIDADA);
    }
}
