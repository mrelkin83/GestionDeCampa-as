<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use LogicException;

/**
 * Bitacora inmutable de cada marca o desmarca de "ya voto".
 *
 * Solo se inserta. Registra PARTICIPACION (quien marco que alguien voto), nunca por quien voto.
 * Modificar o borrar una fila lanza una excepcion: la bitacora es evidencia.
 */
final class VotanteVotoMarca extends Model
{
    protected static string $table = 'votante_voto_marcas';

    protected static array $fillable = [
        'campana_id',
        'votante_id',
        'election_id',
        'accion',
        'user_id',
        'origen',
        'ip',
    ];

    public function update(array $attributes): bool
    {
        throw new LogicException('La bitacora de marcas de voto es inmutable.');
    }

    public function delete(): bool
    {
        throw new LogicException('La bitacora de marcas de voto es inmutable.');
    }

    public function forceDelete(): bool
    {
        throw new LogicException('La bitacora de marcas de voto es inmutable.');
    }
}
