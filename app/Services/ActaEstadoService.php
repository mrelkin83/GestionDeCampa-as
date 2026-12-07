<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Models\MesaCargoStatus;
use App\Models\PrecountRecord;

/**
 * Cambios de estado de un acta y de su mesa.
 *
 * Es el unico sitio que escribe el estado en mesa_cargo_status. Lo usan la
 * captura y la validacion de la API, la pantalla de revision del tablero y
 * el lector de IA, de modo que los tres se comportan igual.
 */
final class ActaEstadoService
{
    public function __construct(
        private readonly AgregadosService $agregados = new AgregadosService()
    ) {
    }

    /** Crea o actualiza el estado de la mesa para el cargo. */
    public function marcarMesa(int $mesaId, int $cargoId, string $estado, int $recordId, bool $validada): void
    {
        $cambios = [
            'estado' => $estado,
            'precount_record_id' => $recordId,
            'reportada_at' => Dates::nowString(),
        ];

        if ($validada) {
            $cambios['validada_at'] = Dates::nowString();
        }

        $existente = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesaId)
            ->where('mesa_cargo_status.cargo_id', '=', $cargoId)
            ->first();

        if ($existente instanceof MesaCargoStatus) {
            $existente->update($cambios);

            return;
        }

        MesaCargoStatus::create($cambios + ['mesa_id' => $mesaId, 'cargo_id' => $cargoId]);
    }

    /**
     * Valida u observa un acta (accion de coordinacion). Devuelve el estado
     * resultante. $accion es 'VALIDAR' u 'OBSERVAR'.
     */
    public function resolver(PrecountRecord $record, string $accion, ?string $comentario = null): string
    {
        $validar = $accion === 'VALIDAR';
        $estado = $validar ? PrecountRecord::ESTADO_VALIDADA : PrecountRecord::ESTADO_OBSERVADA;

        Database::connection()->transaction(function () use ($record, $comentario, $estado, $validar): void {
            $cambios = ['estado' => $estado];

            if ($comentario !== null) {
                $cambios['observaciones'] = $comentario;
            }

            $record->update($cambios);

            $this->marcarMesa(
                (int) $record->getAttribute('polling_table_id'),
                (int) $record->getAttribute('election_position_id'),
                $estado,
                (int) $record->getKey(),
                $validar
            );

            // Los resultados en vivo solo cambian al validar: es el unico
            // estado que entra en los agregados.
            if ($validar) {
                $this->agregados->recalcular($record);
            }
        });

        return $estado;
    }
}
