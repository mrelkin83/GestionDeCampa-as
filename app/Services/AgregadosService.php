<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Models\PrecountAggregate;
use App\Models\PrecountRecord;

/**
 * Resultados agregados del preconteo.
 *
 * Mantiene la tabla `precount_aggregates` con los votos acumulados por
 * candidato en los cuatro niveles territoriales (mesa, puesto, municipio,
 * departamento) y responde las consultas del tablero en vivo.
 *
 * Solo entran las actas VALIDADA: un acta cargada u observada no mueve
 * ningun resultado.
 *
 * El sistema anterior cacheaba estas consultas en Redis durante cinco
 * minutos. Aqui no hay cache en memoria, y no hace falta: la tabla de
 * agregados ES la precomputacion -una lectura por clave con indice-, y en
 * un tablero electoral en vivo cinco minutos de retraso son demasiados.
 */
final class AgregadosService
{
    /** Niveles territoriales, de la mesa hacia arriba. */
    public const AMBITOS = ['MESA', 'PUESTO', 'MUNICIPIO', 'DEPARTAMENTO'];

    /**
     * Rehace los agregados de los cuatro niveles a los que pertenece la
     * mesa del acta. Se llama al validar.
     */
    public function recalcular(PrecountRecord $record): void
    {
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');
        $jerarquia = $this->jerarquia($mesaId);

        if ($jerarquia === null) {
            return;
        }

        Database::connection()->transaction(function () use ($jerarquia, $cargoId): void {
            foreach (self::AMBITOS as $ambito) {
                $ambitoId = $jerarquia[$ambito] ?? null;

                if ($ambitoId !== null) {
                    $this->recalcularAmbito($ambito, (int) $ambitoId, $cargoId);
                }
            }
        });
    }

    /**
     * Resultados de un ambito, listos para el tablero.
     *
     * @return array{total_votos: int, resultados: list<array<string, mixed>>, ganador: array<string, mixed>|null}
     */
    public function obtenerResultados(string $ambito, int $ambitoId, int $cargoId): array
    {
        $filas = Database::connection()->select(
            'SELECT a.`candidate_id`, a.`votos`, a.`porcentaje`,'
            . ' c.`nombre` AS candidato, c.`partido_politico`, c.`numero_tarjeton`'
            . ' FROM `precount_aggregates` a'
            . ' LEFT JOIN `candidates` c ON c.`id` = a.`candidate_id`'
            . ' WHERE a.`scope_type` = ? AND a.`scope_id` = ? AND a.`election_position_id` = ?'
            . ' ORDER BY a.`votos` DESC, a.`candidate_id` ASC',
            [$ambito, $ambitoId, $cargoId]
        );

        $totalVotos = 0;

        foreach ($filas as $fila) {
            $totalVotos += (int) $fila['votos'];
        }

        // El ganador se decide por votos, no por el orden en que se haya
        // pedido la lista. El sistema anterior dejaba es_ganador en falso
        // para todos, incluido el ganador real, y por eso el grafico del
        // tablero nunca resaltaba a nadie.
        $ganadorId = $filas === [] || $totalVotos === 0 ? null : (int) $filas[0]['candidate_id'];

        $resultados = array_map(static fn (array $f): array => [
            'candidate_id' => (int) $f['candidate_id'],
            'candidate_nombre' => $f['candidato'] ?? ('Candidato ' . $f['candidate_id']),
            'partido_politico' => $f['partido_politico'],
            'numero_tarjeton' => $f['numero_tarjeton'],
            'votos' => (int) $f['votos'],
            'porcentaje' => (float) $f['porcentaje'],
            'es_ganador' => $ganadorId !== null && (int) $f['candidate_id'] === $ganadorId,
        ], $filas);

        $ganador = null;

        foreach ($resultados as $resultado) {
            if ($resultado['es_ganador']) {
                $ganador = $resultado;

                break;
            }
        }

        return [
            'total_votos' => $totalVotos,
            'resultados' => $resultados,
            'ganador' => $ganador,
        ];
    }

    /**
     * Nombre del ambito y avance de mesas, para acompanar los resultados.
     *
     * @return array{nombre: string|null, total_mesas: int, mesas_reportadas: int, porcentaje_avance: float}
     */
    public function infoAmbito(string $ambito, int $ambitoId, ?int $cargoId = null): array
    {
        $nombre = match ($ambito) {
            'MESA' => $this->valor('SELECT CONCAT(\'Mesa \', `numero`) FROM `mesas` WHERE `id` = ?', [$ambitoId]),
            'PUESTO' => $this->valor('SELECT `nombre` FROM `puestos_votacion` WHERE `id` = ?', [$ambitoId]),
            'MUNICIPIO' => $this->valor('SELECT `nombre` FROM `municipios` WHERE `id` = ?', [$ambitoId]),
            'DEPARTAMENTO' => $this->valor('SELECT `nombre` FROM `departamentos` WHERE `id` = ?', [$ambitoId]),
            default => null,
        };

        $mesaIds = $this->mesasDelAmbito($ambito, $ambitoId);
        $total = count($mesaIds);
        $reportadas = 0;

        if ($cargoId !== null && $mesaIds !== []) {
            $marcadores = implode(', ', array_fill(0, count($mesaIds), '?'));
            $estados = implode(', ', array_fill(0, 3, '?'));

            $fila = Database::connection()->selectOne(
                'SELECT COUNT(*) AS total FROM `mesa_cargo_status`'
                . " WHERE `mesa_id` IN ({$marcadores}) AND `cargo_id` = ? AND `estado` IN ({$estados})",
                [...$mesaIds, $cargoId, 'REPORTADA', 'OBSERVADA', 'VALIDADA']
            );

            $reportadas = (int) ($fila['total'] ?? 0);
        }

        return [
            'nombre' => $nombre,
            'total_mesas' => $total,
            'mesas_reportadas' => $reportadas,
            'porcentaje_avance' => $total > 0 ? round(($reportadas / $total) * 100, 2) : 0.0,
        ];
    }

    /**
     * Mesas que componen un ambito territorial.
     *
     * @return list<int>
     */
    public function mesasDelAmbito(string $ambito, int $ambitoId): array
    {
        $sql = match ($ambito) {
            'MESA' => 'SELECT `id` FROM `mesas` WHERE `id` = ?',
            'PUESTO' => 'SELECT `id` FROM `mesas` WHERE `puesto_votacion_id` = ?',
            'MUNICIPIO' => 'SELECT m.`id` FROM `mesas` m'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                . ' WHERE p.`municipio_id` = ?',
            'DEPARTAMENTO' => 'SELECT m.`id` FROM `mesas` m'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
                . ' WHERE mu.`departamento_id` = ?',
            default => null,
        };

        if ($sql === null) {
            return [];
        }

        return array_map(
            static fn (array $f): int => (int) $f['id'],
            Database::connection()->select($sql, [$ambitoId])
        );
    }

    // -----------------------------------------------------------------
    // Interno
    // -----------------------------------------------------------------

    /**
     * Los cuatro ambitos a los que pertenece una mesa.
     *
     * @return array<string, int>|null
     */
    private function jerarquia(int $mesaId): ?array
    {
        $fila = Database::connection()->selectOne(
            'SELECT m.`id` AS mesa, p.`id` AS puesto, mu.`id` AS municipio, mu.`departamento_id` AS departamento'
            . ' FROM `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE m.`id` = ?',
            [$mesaId]
        );

        if ($fila === null) {
            return null;
        }

        return [
            'MESA' => (int) $fila['mesa'],
            'PUESTO' => (int) $fila['puesto'],
            'MUNICIPIO' => (int) $fila['municipio'],
            'DEPARTAMENTO' => (int) $fila['departamento'],
        ];
    }

    private function recalcularAmbito(string $ambito, int $ambitoId, int $cargoId): void
    {
        $mesaIds = $this->mesasDelAmbito($ambito, $ambitoId);

        if ($mesaIds === []) {
            return;
        }

        $marcadores = implode(', ', array_fill(0, count($mesaIds), '?'));

        $totales = Database::connection()->select(
            'SELECT v.`candidate_id`, SUM(v.`votos`) AS votos'
            . ' FROM `precount_votes` v'
            . ' INNER JOIN `precount_records` r ON r.`id` = v.`precount_record_id`'
            . ' WHERE r.`estado` = ? AND r.`election_position_id` = ?'
            . " AND r.`polling_table_id` IN ({$marcadores})"
            . ' GROUP BY v.`candidate_id`',
            [PrecountRecord::ESTADO_VALIDADA, $cargoId, ...$mesaIds]
        );

        $totalAmbito = 0;

        foreach ($totales as $fila) {
            $totalAmbito += (int) $fila['votos'];
        }

        $ahora = Dates::nowString();
        $candidatosConVotos = [];

        foreach ($totales as $fila) {
            $candidatoId = (int) $fila['candidate_id'];
            $votos = (int) $fila['votos'];
            $candidatosConVotos[] = $candidatoId;

            $porcentaje = $totalAmbito > 0 ? round(($votos / $totalAmbito) * 100, 2) : 0;

            $existente = PrecountAggregate::where('precount_aggregates.scope_type', '=', $ambito)
                ->where('precount_aggregates.scope_id', '=', $ambitoId)
                ->where('precount_aggregates.election_position_id', '=', $cargoId)
                ->where('precount_aggregates.candidate_id', '=', $candidatoId)
                ->first();

            if ($existente instanceof PrecountAggregate) {
                $existente->update([
                    'votos' => $votos,
                    'porcentaje' => $porcentaje,
                    'updated_at' => $ahora,
                ]);

                continue;
            }

            PrecountAggregate::create([
                'scope_type' => $ambito,
                'scope_id' => $ambitoId,
                'election_position_id' => $cargoId,
                'candidate_id' => $candidatoId,
                'votos' => $votos,
                'porcentaje' => $porcentaje,
                'updated_at' => $ahora,
            ]);
        }

        // Candidatos que se quedaron sin votos en el ambito: su fila ya no
        // representa nada y falsearia el total.
        $sobrantes = PrecountAggregate::where('precount_aggregates.scope_type', '=', $ambito)
            ->where('precount_aggregates.scope_id', '=', $ambitoId)
            ->where('precount_aggregates.election_position_id', '=', $cargoId);

        if ($candidatosConVotos !== []) {
            $sobrantes->whereNotIn('precount_aggregates.candidate_id', $candidatosConVotos);
        }

        $sobrantes->delete();
    }

    /** @param list<mixed> $bindings */
    private function valor(string $sql, array $bindings): ?string
    {
        $fila = Database::connection()->selectOne($sql, $bindings);

        if ($fila === null) {
            return null;
        }

        $valor = reset($fila);

        return $valor === false || $valor === null ? null : (string) $valor;
    }
}
