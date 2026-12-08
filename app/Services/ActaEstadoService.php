<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Models\MesaCargoStatus;
use App\Models\PrecountRecord;
use App\Services\E14\LecturaActaService;
use App\Services\Anomalias\AnomaliasService;

/**
 * Cambios de estado de un acta y de su mesa.
 *
 * Es el unico sitio que escribe el estado en mesa_cargo_status. Lo usan la
 * captura y la validacion de la API, la pantalla de revision del tablero y
 * el lector de IA, de modo que los tres se comportan igual.
 *
 * Regla de fondo: la version VALIDADA de una mesa y cargo es la vigente y
 * la que cuenta en los agregados. Una version nueva que llega despues se
 * registra con su propio estado y sus alertas, pero no mueve el estado de la
 * mesa ni los agregados hasta que un coordinador la valide explicitamente;
 * entonces pasa a ser la vigente y la anterior deja de contar.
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

    /** ¿La mesa y el cargo ya tienen una version VALIDADA distinta de $excluirRecordId? */
    public function tieneValidada(int $mesaId, int $cargoId, ?int $excluirRecordId = null): bool
    {
        $consulta = PrecountRecord::where('precount_records.polling_table_id', '=', $mesaId)
            ->where('precount_records.election_position_id', '=', $cargoId)
            ->where('precount_records.estado', '=', PrecountRecord::ESTADO_VALIDADA);

        if ($excluirRecordId !== null) {
            $consulta->where('precount_records.id', '!=', $excluirRecordId);
        }

        return $consulta->exists();
    }

    /**
     * Pasa un acta a OBSERVADA por una alerta critica automatica (autenticidad
     * del E-14, cotejo con la publicacion), salvo que ya este VALIDADA o
     * REEMPLAZADA: un acta validada nunca cambia de estado sola, solo recibe la
     * alerta. La mesa solo se toca si esta acta es la vigente y la mesa no tiene
     * otra version VALIDADA. Misma regla que aplica la lectura de IA.
     *
     * @return bool true si el acta quedo (o ya estaba) OBSERVADA
     */
    public function observarPorAlerta(PrecountRecord $record): bool
    {
        $record = PrecountRecord::find((int) $record->getKey()) ?? $record;
        $actual = $record->getAttribute('estado');

        if (in_array($actual, [PrecountRecord::ESTADO_VALIDADA, PrecountRecord::ESTADO_REEMPLAZADA], true)) {
            return false;
        }

        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');

        if ($actual !== PrecountRecord::ESTADO_OBSERVADA) {
            $record->update(['estado' => PrecountRecord::ESTADO_OBSERVADA]);
        }

        if ($this->tieneValidada($mesaId, $cargoId, (int) $record->getKey())) {
            return true;
        }

        $estadoMesa = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesaId)
            ->where('mesa_cargo_status.cargo_id', '=', $cargoId)
            ->first();

        $esVigente = !$estadoMesa instanceof MesaCargoStatus
            || (int) $estadoMesa->getAttribute('precount_record_id') === (int) $record->getKey();

        if ($esVigente) {
            $this->marcarMesa($mesaId, $cargoId, PrecountRecord::ESTADO_OBSERVADA, (int) $record->getKey(), false);
        }

        return true;
    }

    /** ¿Es la version mas reciente de su mesa y cargo? Las anteriores no se pueden validar. */
    public function esVersionVigente(PrecountRecord $record): bool
    {
        $maxima = PrecountRecord::where('precount_records.polling_table_id', '=', $record->getAttribute('polling_table_id'))
            ->where('precount_records.election_position_id', '=', $record->getAttribute('election_position_id'))
            ->max('precount_records.version');

        return $maxima === null || (int) $record->getAttribute('version') >= (int) $maxima;
    }

    /**
     * Estado de la mesa al registrar un acta nuevo: si la mesa ya tiene una
     * version validada no se toca; si no, queda con el estado del acta.
     */
    public function registrarVersionNueva(PrecountRecord $record, string $estado): void
    {
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');

        // Anomalias y conciliacion (Fase K): en segundo plano, con antirrebote y sin poder
        // fallar. Se encola dentro de la transaccion de quien llama: si se deshace, el
        // trabajo tambien; si se confirma, el trabajo ya ve el acta.
        (new AnomaliasService())->encolarActa($mesaId, $cargoId);

        // Otra version de la misma mesa y cargo puede discrepar de una acta que la politica de lectura omitio.
        LecturaActaService::reevaluarSeguro($mesaId, $cargoId, 'version_nueva');

        if ($this->tieneValidada($mesaId, $cargoId, (int) $record->getKey())) {
            return;
        }

        $this->marcarMesa($mesaId, $cargoId, $estado, (int) $record->getKey(), false);
    }

    /**
     * Valida u observa un acta (accion de coordinacion). Devuelve el estado
     * resultante. $accion es 'VALIDAR' u 'OBSERVAR'.
     *
     * @throws ActaVersionObsoletaException si se intenta validar una version
     *         que ya no es la mas reciente de su mesa y cargo
     */
    public function resolver(PrecountRecord $record, string $accion, ?string $comentario = null): string
    {
        $validar = $accion === 'VALIDAR';
        $estado = $validar ? PrecountRecord::ESTADO_VALIDADA : PrecountRecord::ESTADO_OBSERVADA;

        // Una version reemplazada es historia: no se valida ni se observa.
        if ($record->getAttribute('estado') === PrecountRecord::ESTADO_REEMPLAZADA) {
            throw new ActaVersionObsoletaException(
                'Esta version del acta fue reemplazada por una mas reciente y quedo como historico: no admite cambios.'
            );
        }

        if ($validar && !$this->esVersionVigente($record)) {
            throw new ActaVersionObsoletaException(
                'Esta version del acta ya fue reemplazada por una mas reciente: no se puede validar. Revisa la version vigente.'
            );
        }

        $reemplazadas = [];

        // Serializa las validaciones del mismo cargo y departamento (ver AgregadosService::bloquear).
        $candado = $this->agregados->bloquear($record);

        try {
        Database::connection()->transaction(function () use ($record, $comentario, $estado, $validar, &$reemplazadas): void {
            $mesaId = (int) $record->getAttribute('polling_table_id');
            $cargoId = (int) $record->getAttribute('election_position_id');
            $eraValidada = $record->getAttribute('estado') === PrecountRecord::ESTADO_VALIDADA;

            $cambios = ['estado' => $estado];

            if ($comentario !== null) {
                $cambios['observaciones'] = $comentario;
            }

            if ($validar) {
                // Solo una version validada por mesa y cargo: si no, los
                // agregados sumarian los votos dos veces.
                $anteriores = PrecountRecord::where('precount_records.polling_table_id', '=', $mesaId)
                    ->where('precount_records.election_position_id', '=', $cargoId)
                    ->where('precount_records.estado', '=', PrecountRecord::ESTADO_VALIDADA)
                    ->where('precount_records.id', '!=', $record->getKey())
                    ->get();

                foreach ($anteriores as $anterior) {
                    $reemplazadas[] = (int) $anterior->getAttribute('version');
                    $anterior->update([
                        'estado' => PrecountRecord::ESTADO_REEMPLAZADA,
                        'observaciones' => 'Reemplazada por la version ' . (int) $record->getAttribute('version') . ' al validarla.',
                    ]);
                }
            }

            $record->update($cambios);

            // Observar una version mientras otra sigue validada no mueve la mesa.
            if ($validar || !$this->tieneValidada($mesaId, $cargoId, (int) $record->getKey())) {
                $this->marcarMesa($mesaId, $cargoId, $estado, (int) $record->getKey(), $validar);
            }

            // Los resultados en vivo cambian al validar y tambien al sacar
            // de la validacion un acta que ya contaba.
            if ($validar || $eraValidada) {
                $this->agregados->recalcular($record);
            }
        });
        } finally {
            $this->agregados->liberar($candado);
        }

        // Validar u observar cambia el acta vigente: se reevaluan sus anomalias (Fase K).
        (new AnomaliasService())->encolarActa(
            (int) $record->getAttribute('polling_table_id'),
            (int) $record->getAttribute('election_position_id')
        );

        Auditoria::registrar(
            $validar ? 'acta.validar' : 'acta.observar',
            'precount_record',
            (int) $record->getKey(),
            [
                'estado' => $estado,
                'version' => (int) $record->getAttribute('version'),
                'mesa_id' => (int) $record->getAttribute('polling_table_id'),
                'cargo_id' => (int) $record->getAttribute('election_position_id'),
                'comentario' => $comentario,
                'versiones_reemplazadas' => $reemplazadas,
            ]
        );

        return $estado;
    }
}
