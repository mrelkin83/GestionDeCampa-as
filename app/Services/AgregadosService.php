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
 * Solo entran las actas VALIDADA: un acta cargada, observada o reemplazada
 * no mueve ningun resultado.
 *
 * Los totales del ambito (sufragantes, votos en blanco, nulos y no marcados)
 * se guardan aparte en `precount_aggregate_totales`: `precount_aggregates`
 * es una fila por candidato y no tiene donde ponerlos.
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
     * 'total_votos' es la suma de los votos por candidato; el blanco, los nulos y
     * los no marcados van en 'totales'.
     *
     * @return array{total_votos: int, resultados: list<array<string, mixed>>, ganador: array<string, mixed>|null, totales: array<string, int|float>}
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
            'totales' => $this->totales($ambito, $ambitoId, $cargoId, $totalVotos),
        ];
    }

    /**
     * Totales del ambito de las actas validadas. Sin actas validadas todo es cero.
     * El porcentaje de blanco es sobre los votos validos (candidatos + blanco).
     *
     * @return array{actas: int, total_sufragantes: int, votos_candidatos: int, votos_blanco: int, votos_nulos: int, votos_no_marcados: int, porcentaje_blanco: float}
     */
    public function totales(string $ambito, int $ambitoId, int $cargoId, ?int $votosCandidatos = null): array
    {
        $fila = Database::connection()->selectOne(
            'SELECT `actas`, `total_sufragantes`, `votos_blanco`, `votos_nulos`, `votos_no_marcados`'
            . ' FROM `precount_aggregate_totales`'
            . ' WHERE `scope_type` = ? AND `scope_id` = ? AND `election_position_id` = ?',
            [$ambito, $ambitoId, $cargoId]
        ) ?? [];

        if ($votosCandidatos === null) {
            $suma = Database::connection()->selectOne(
                'SELECT COALESCE(SUM(`votos`), 0) AS total FROM `precount_aggregates`'
                . ' WHERE `scope_type` = ? AND `scope_id` = ? AND `election_position_id` = ?',
                [$ambito, $ambitoId, $cargoId]
            );
            $votosCandidatos = (int) ($suma['total'] ?? 0);
        }

        $blanco = (int) ($fila['votos_blanco'] ?? 0);
        $validos = $votosCandidatos + $blanco;

        return [
            'actas' => (int) ($fila['actas'] ?? 0),
            'total_sufragantes' => (int) ($fila['total_sufragantes'] ?? 0),
            'votos_candidatos' => $votosCandidatos,
            'votos_blanco' => $blanco,
            'votos_nulos' => (int) ($fila['votos_nulos'] ?? 0),
            'votos_no_marcados' => (int) ($fila['votos_no_marcados'] ?? 0),
            'porcentaje_blanco' => $validos > 0 ? round(($blanco / $validos) * 100, 2) : 0.0,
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

        // Con cargo, solo cuentan las mesas a las que el cargo aplica: la Alcaldia
        // de Arauca no tiene mesas pendientes en Saravena.
        $mesaIds = $this->mesasDelAmbito($ambito, $ambitoId, $cargoId);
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
    public function mesasDelAmbito(string $ambito, int $ambitoId, ?int $cargoId = null): array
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

        $ids = array_map(
            static fn (array $f): int => (int) $f['id'],
            Database::connection()->select($sql, [$ambitoId])
        );

        // Territorio del cargo: se filtran las mesas donde no aplica.
        if ($cargoId !== null && $ids !== []) {
            $cargo = Database::connection()->selectOne(
                'SELECT `departamento_id`, `municipio_id` FROM `election_positions` WHERE `id` = ?',
                [$cargoId]
            );

            if ($cargo !== null && ($cargo['departamento_id'] !== null || $cargo['municipio_id'] !== null)) {
                $marcadores = implode(', ', array_fill(0, count($ids), '?'));
                $filtro = '';
                $bindings = $ids;

                if ($cargo['municipio_id'] !== null) {
                    $filtro .= ' AND p.`municipio_id` = ?';
                    $bindings[] = (int) $cargo['municipio_id'];
                }

                if ($cargo['departamento_id'] !== null) {
                    $filtro .= ' AND mu.`departamento_id` = ?';
                    $bindings[] = (int) $cargo['departamento_id'];
                }

                $ids = array_map(
                    static fn (array $f): int => (int) $f['id'],
                    Database::connection()->select(
                        'SELECT m.`id` FROM `mesas` m'
                        . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                        . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
                        . " WHERE m.`id` IN ({$marcadores}){$filtro}",
                        $bindings
                    )
                );
            }
        }

        return $ids;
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

        $this->recalcularTotales($ambito, $ambitoId, $cargoId, $mesaIds, $ahora);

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

    /**
     * Totales del ambito (sufragantes, blanco, nulos, no marcados) de las
     * actas validadas. Sin actas validadas la fila se borra.
     *
     * @param list<int> $mesaIds
     */
    private function recalcularTotales(string $ambito, int $ambitoId, int $cargoId, array $mesaIds, string $ahora): void
    {
        $marcadores = implode(', ', array_fill(0, count($mesaIds), '?'));
        $db = Database::connection();

        $suma = $db->selectOne(
            'SELECT COUNT(*) AS actas, COALESCE(SUM(`total_sufragantes`), 0) AS sufragantes,'
            . ' COALESCE(SUM(`votos_blanco`), 0) AS blanco, COALESCE(SUM(`votos_nulos`), 0) AS nulos,'
            . ' COALESCE(SUM(`votos_no_marcados`), 0) AS no_marcados'
            . ' FROM `precount_records`'
            . " WHERE `estado` = ? AND `election_position_id` = ? AND `polling_table_id` IN ({$marcadores})",
            [PrecountRecord::ESTADO_VALIDADA, $cargoId, ...$mesaIds]
        ) ?? [];

        if ((int) ($suma['actas'] ?? 0) === 0) {
            $db->affectingStatement(
                'DELETE FROM `precount_aggregate_totales` WHERE `scope_type` = ? AND `scope_id` = ? AND `election_position_id` = ?',
                [$ambito, $ambitoId, $cargoId]
            );

            return;
        }

        $db->affectingStatement(
            'INSERT INTO `precount_aggregate_totales`'
            . ' (`scope_type`, `scope_id`, `election_position_id`, `actas`, `total_sufragantes`, `votos_blanco`,'
            . ' `votos_nulos`, `votos_no_marcados`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE `actas` = VALUES(`actas`), `total_sufragantes` = VALUES(`total_sufragantes`),'
            . ' `votos_blanco` = VALUES(`votos_blanco`), `votos_nulos` = VALUES(`votos_nulos`),'
            . ' `votos_no_marcados` = VALUES(`votos_no_marcados`), `updated_at` = VALUES(`updated_at`)',
            [
                $ambito, $ambitoId, $cargoId, (int) $suma['actas'], (int) $suma['sufragantes'],
                (int) $suma['blanco'], (int) $suma['nulos'], (int) $suma['no_marcados'], $ahora,
            ]
        );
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
