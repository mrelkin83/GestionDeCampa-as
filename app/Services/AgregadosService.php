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
    /**
     * Niveles territoriales, de la mesa hacia arriba. COMUNA (comuna, corregimiento o localidad:
     * zonas_electorales) agrupa los puestos con zona; los puestos sin zona no pertenecen a ninguna comuna,
     * pero siguen sumando al MUNICIPIO porque este suma desde PUESTO.
     */
    public const AMBITOS = ['MESA', 'PUESTO', 'COMUNA', 'MUNICIPIO', 'DEPARTAMENTO'];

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
     * @return array{nombre: string|null, total_mesas: int, mesas_reportadas: int, mesas_validadas: int, porcentaje_avance: float}
     */
    public function infoAmbito(string $ambito, int $ambitoId, ?int $cargoId = null): array
    {
        $nombre = match ($ambito) {
            'MESA' => $this->valor('SELECT CONCAT(\'Mesa \', `numero`) FROM `mesas` WHERE `id` = ?', [$ambitoId]),
            'PUESTO' => $this->valor('SELECT `nombre` FROM `puestos_votacion` WHERE `id` = ?', [$ambitoId]),
            'COMUNA' => $this->valor('SELECT `nombre` FROM `zonas_electorales` WHERE `id` = ?', [$ambitoId]),
            'MUNICIPIO' => $this->valor('SELECT `nombre` FROM `municipios` WHERE `id` = ?', [$ambitoId]),
            'DEPARTAMENTO' => $this->valor('SELECT `nombre` FROM `departamentos` WHERE `id` = ?', [$ambitoId]),
            default => null,
        };

        // Con cargo, solo cuentan las mesas a las que el cargo aplica: la Alcaldia
        // de Arauca no tiene mesas pendientes en Saravena. Se cuenta en SQL con JOIN:
        // materializar los ids de las mesas del ambito (16.000 en un departamento
        // grande) y pasarlos en un IN costaba 150-450 ms por consulta a escala nacional.
        [$donde, $bindings] = $this->condicionAmbito($ambito, $ambitoId, $cargoId);
        $total = 0;
        $reportadas = 0;
        $validadas = 0;

        if ($donde !== null) {
            $total = (int) (Database::connection()->selectOne(
                'SELECT COUNT(*) AS total' . self::DESDE_MESAS . ' WHERE ' . $donde,
                $bindings
            )['total'] ?? 0);

            if ($cargoId !== null && $total > 0) {
                $estados = implode(', ', array_fill(0, 3, '?'));

                $fila = Database::connection()->selectOne(
                    'SELECT COUNT(*) AS total, COALESCE(SUM(s.`estado` = ?), 0) AS validadas FROM `mesa_cargo_status` s'
                    . ' INNER JOIN `mesas` m ON m.`id` = s.`mesa_id`'
                    . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                    . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
                    . " WHERE s.`cargo_id` = ? AND s.`estado` IN ({$estados}) AND " . $donde,
                    ['VALIDADA', $cargoId, 'REPORTADA', 'OBSERVADA', 'VALIDADA', ...$bindings]
                ) ?? [];
                $reportadas = (int) ($fila['total'] ?? 0);
                $validadas = (int) ($fila['validadas'] ?? 0);
            }
        }

        return [
            'nombre' => $nombre,
            'total_mesas' => $total,
            'mesas_reportadas' => $reportadas,
            'mesas_validadas' => $validadas,
            'porcentaje_avance' => $total > 0 ? round(($reportadas / $total) * 100, 2) : 0.0,
        ];
    }

    /**
     * Votantes habilitados (suma de mesas.votantes_habilitados) de las mesas del ambito y del territorio
     * del cargo: el denominador de la participacion. Una sola consulta con JOIN.
     */
    public function habilitados(string $ambito, int $ambitoId, int $cargoId): int
    {
        [$donde, $bindings] = $this->condicionAmbito($ambito, $ambitoId, $cargoId);

        if ($donde === null) {
            return 0;
        }

        return (int) (Database::connection()->selectOne(
            'SELECT COALESCE(SUM(m.`votantes_habilitados`), 0) AS total' . self::DESDE_MESAS . ' WHERE ' . $donde,
            $bindings
        )['total'] ?? 0);
    }

    /**
     * Votantes habilitados de las mesas del ambito cuya acta del cargo ya esta VALIDADA: el denominador de
     * la participacion "sobre mesas informadas" (los sufragantes de los agregados solo vienen de esas actas).
     */
    public function habilitadosValidados(string $ambito, int $ambitoId, int $cargoId): int
    {
        [$donde, $bindings] = $this->condicionAmbito($ambito, $ambitoId, $cargoId);

        if ($donde === null) {
            return 0;
        }

        return (int) (Database::connection()->selectOne(
            'SELECT COALESCE(SUM(m.`votantes_habilitados`), 0) AS total' . self::DESDE_MESAS
            . ' INNER JOIN `mesa_cargo_status` s ON s.`mesa_id` = m.`id` AND s.`cargo_id` = ? AND s.`estado` = ?'
            . ' WHERE ' . $donde,
            [$cargoId, 'VALIDADA', ...$bindings]
        )['total'] ?? 0);
    }

    /** Mesas con su puesto y municipio, para filtrar por territorio sin listas de ids. */
    private const DESDE_MESAS = ' FROM `mesas` m INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
        . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`';

    /**
     * Condicion SQL (sobre los alias m, p y mu) que acota las mesas a un ambito y, si se da
     * cargo, a su territorio. Sirve para filtrar con un JOIN o una subconsulta en vez de
     * enlazar miles de ids de mesa. Devuelve [null, []] si el ambito no existe.
     *
     * @return array{0: string|null, 1: list<int>}
     */
    public function condicionAmbito(string $ambito, int $ambitoId, ?int $cargoId = null): array
    {
        $condicion = match ($ambito) {
            'MESA' => 'm.`id` = ?',
            'PUESTO' => 'p.`id` = ?',
            'COMUNA' => 'p.`zona_electoral_id` = ?',
            'MUNICIPIO' => 'mu.`id` = ?',
            'DEPARTAMENTO' => 'mu.`departamento_id` = ?',
            default => null,
        };

        if ($condicion === null) {
            return [null, []];
        }

        $bindings = [$ambitoId];

        if ($cargoId !== null) {
            $cargo = Database::connection()->selectOne(
                'SELECT `departamento_id`, `municipio_id`, `zona_electoral_id` FROM `election_positions` WHERE `id` = ?',
                [$cargoId]
            );

            if ($cargo !== null && $cargo['municipio_id'] !== null) {
                $condicion .= ' AND p.`municipio_id` = ?';
                $bindings[] = (int) $cargo['municipio_id'];
            }

            // JAL: solo cuentan las mesas de los puestos de su comuna.
            if ($cargo !== null && $cargo['zona_electoral_id'] !== null) {
                $condicion .= ' AND p.`zona_electoral_id` = ?';
                $bindings[] = (int) $cargo['zona_electoral_id'];
            }

            if ($cargo !== null && $cargo['departamento_id'] !== null) {
                $condicion .= ' AND mu.`departamento_id` = ?';
                $bindings[] = (int) $cargo['departamento_id'];
            }
        }

        return [$condicion, $bindings];
    }

    /**
     * Subconsulta de ids de mesa de un ambito (para `columna IN (subconsulta)`), sin enlazar
     * miles de ids. Con ambito desconocido devuelve una subconsulta vacia.
     *
     * @return array{0: string, 1: list<int>}
     */
    public function subconsultaMesas(string $ambito, int $ambitoId, ?int $cargoId = null): array
    {
        [$donde, $bindings] = $this->condicionAmbito($ambito, $ambitoId, $cargoId);

        if ($donde === null) {
            return ['SELECT m.`id`' . self::DESDE_MESAS . ' WHERE 1 = 0', []];
        }

        return ['SELECT m.`id`' . self::DESDE_MESAS . ' WHERE ' . $donde, $bindings];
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
            'COMUNA' => 'SELECT m.`id` FROM `mesas` m'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                . ' WHERE p.`zona_electoral_id` = ?',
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
                'SELECT `departamento_id`, `municipio_id`, `zona_electoral_id` FROM `election_positions` WHERE `id` = ?',
                [$cargoId]
            );

            if ($cargo !== null && ($cargo['departamento_id'] !== null || $cargo['municipio_id'] !== null || $cargo['zona_electoral_id'] !== null)) {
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

                if ($cargo['zona_electoral_id'] !== null) {
                    $filtro .= ' AND p.`zona_electoral_id` = ?';
                    $bindings[] = (int) $cargo['zona_electoral_id'];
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
     * @return array<string, int|null>|null COMUNA es null si el puesto no tiene zona
     */
    private function jerarquia(int $mesaId): ?array
    {
        $fila = Database::connection()->selectOne(
            'SELECT m.`id` AS mesa, p.`id` AS puesto, p.`zona_electoral_id` AS comuna, mu.`id` AS municipio, mu.`departamento_id` AS departamento'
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
            'COMUNA' => $fila['comuna'] === null ? null : (int) $fila['comuna'],
            'MUNICIPIO' => (int) $fila['municipio'],
            'DEPARTAMENTO' => (int) $fila['departamento'],
        ];
    }

    private function recalcularAmbito(string $ambito, int $ambitoId, int $cargoId): void
    {
        $db = Database::connection();
        $ahora = Dates::nowString();
        [$totales, $suma] = $this->sumasDelAmbito($ambito, $ambitoId, $cargoId);

        if ($totales === null) {
            return;
        }

        $totalAmbito = 0;

        foreach ($totales as $fila) {
            $totalAmbito += (int) $fila['votos'];
        }

        if ($totales !== []) {
            // Orden de candidato fijo: dos validaciones simultaneas toman los bloqueos de las
            // filas del mismo ambito en el mismo orden y no se interbloquean.
            $marcadores = implode(', ', array_fill(0, count($totales), '(?, ?, ?, ?, ?, ?, ?)'));
            $valores = [];

            foreach ($totales as $fila) {
                $votos = (int) $fila['votos'];
                array_push(
                    $valores,
                    $ambito,
                    $ambitoId,
                    $cargoId,
                    (int) $fila['candidate_id'],
                    $votos,
                    $totalAmbito > 0 ? round(($votos / $totalAmbito) * 100, 2) : 0,
                    $ahora
                );
            }

            $db->affectingStatement(
                'INSERT INTO `precount_aggregates`'
                . ' (`scope_type`, `scope_id`, `election_position_id`, `candidate_id`, `votos`, `porcentaje`, `updated_at`)'
                . " VALUES {$marcadores}"
                . ' ON DUPLICATE KEY UPDATE `votos` = VALUES(`votos`), `porcentaje` = VALUES(`porcentaje`),'
                . ' `updated_at` = VALUES(`updated_at`)',
                $valores
            );
        }

        $this->recalcularTotales($ambito, $ambitoId, $cargoId, $suma, $ahora);

        // Candidatos que se quedaron sin votos en el ambito: su fila ya no
        // representa nada y falsearia el total.
        $candidatos = array_map(static fn (array $f): int => (int) $f['candidate_id'], $totales);
        $sql = 'DELETE FROM `precount_aggregates` WHERE `scope_type` = ? AND `scope_id` = ? AND `election_position_id` = ?';
        $bindings = [$ambito, $ambitoId, $cargoId];

        if ($candidatos !== []) {
            $sql .= ' AND `candidate_id` NOT IN (' . implode(', ', array_fill(0, count($candidatos), '?')) . ')';
            $bindings = [...$bindings, ...$candidatos];
        }

        $db->affectingStatement($sql, $bindings);
    }

    /**
     * Votos por candidato y totales del ambito. MESA y PUESTO se calculan de las actas VALIDADA
     * (pocas filas); MUNICIPIO y DEPARTAMENTO se suman de las filas ya calculadas del nivel de
     * abajo (puestos del municipio, municipios del departamento): recorrer las 8.000 actas y
     * 65.000 votos de un departamento grande tardaba ~0,5 s por validacion. Es consistente porque
     * las validaciones del mismo cargo y departamento se serializan con bloquear().
     *
     * @return array{0: list<array<string, mixed>>|null, 1: array<string, mixed>} [votos por candidato, totales]
     */
    private function sumasDelAmbito(string $ambito, int $ambitoId, int $cargoId): array
    {
        $db = Database::connection();

        if ($ambito === 'COMUNA' || $ambito === 'MUNICIPIO' || $ambito === 'DEPARTAMENTO') {
            [$hijo, $tabla, $col] = match ($ambito) {
                'COMUNA' => ['PUESTO', 'puestos_votacion', 'zona_electoral_id'],
                'MUNICIPIO' => ['PUESTO', 'puestos_votacion', 'municipio_id'],
                default => ['MUNICIPIO', 'municipios', 'departamento_id'],
            };

            $votos = $db->select(
                'SELECT a.`candidate_id`, SUM(a.`votos`) AS votos FROM `precount_aggregates` a'
                . " INNER JOIN `{$tabla}` t ON t.`id` = a.`scope_id`"
                . " WHERE a.`scope_type` = ? AND a.`election_position_id` = ? AND t.`{$col}` = ?"
                . ' GROUP BY a.`candidate_id` ORDER BY a.`candidate_id`',
                [$hijo, $cargoId, $ambitoId]
            );
            $suma = $db->selectOne(
                'SELECT COALESCE(SUM(a.`actas`), 0) AS actas, COALESCE(SUM(a.`total_sufragantes`), 0) AS sufragantes,'
                . ' COALESCE(SUM(a.`votos_blanco`), 0) AS blanco, COALESCE(SUM(a.`votos_nulos`), 0) AS nulos,'
                . ' COALESCE(SUM(a.`votos_no_marcados`), 0) AS no_marcados FROM `precount_aggregate_totales` a'
                . " INNER JOIN `{$tabla}` t ON t.`id` = a.`scope_id`"
                . " WHERE a.`scope_type` = ? AND a.`election_position_id` = ? AND t.`{$col}` = ?",
                [$hijo, $cargoId, $ambitoId]
            ) ?? [];

            return [$votos, $suma];
        }

        [$donde, $bind] = $this->condicionAmbito($ambito, $ambitoId);

        if ($donde === null) {
            return [null, []];
        }

        $votos = $db->select(
            'SELECT v.`candidate_id`, SUM(v.`votos`) AS votos'
            . ' FROM `precount_records` r'
            . ' INNER JOIN `precount_votes` v ON v.`precount_record_id` = r.`id`'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE r.`estado` = ? AND r.`election_position_id` = ? AND ' . $donde
            . ' GROUP BY v.`candidate_id` ORDER BY v.`candidate_id`',
            [PrecountRecord::ESTADO_VALIDADA, $cargoId, ...$bind]
        );
        $suma = $db->selectOne(
            'SELECT COUNT(*) AS actas, COALESCE(SUM(r.`total_sufragantes`), 0) AS sufragantes,'
            . ' COALESCE(SUM(r.`votos_blanco`), 0) AS blanco, COALESCE(SUM(r.`votos_nulos`), 0) AS nulos,'
            . ' COALESCE(SUM(r.`votos_no_marcados`), 0) AS no_marcados'
            . ' FROM `precount_records` r'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE r.`estado` = ? AND r.`election_position_id` = ? AND ' . $donde,
            [PrecountRecord::ESTADO_VALIDADA, $cargoId, ...$bind]
        ) ?? [];

        return [$votos, $suma];
    }

    /**
     * Candado de aplicacion que serializa las validaciones del mismo cargo y departamento. Sin el,
     * dos validaciones simultaneas se interbloqueaban sobre las filas del agregado departamental
     * (prueba de carga: 65 % de errores 500 con 20 a la vez) y, aun sin error, la segunda
     * sobrescribia el total con una suma que no incluia el acta de la primera (instantanea de
     * REPEATABLE READ). Hay que tomarlo ANTES de abrir la transaccion de la validacion, para que
     * esta lea lo ya confirmado por la anterior.
     *
     * @return string|null nombre del candado tomado, o null si no se obtuvo en 30 s (se sigue sin el)
     */
    public function bloquear(PrecountRecord $record): ?string
    {
        $jerarquia = $this->jerarquia((int) $record->getAttribute('polling_table_id'));

        if ($jerarquia === null) {
            return null;
        }

        $nombre = 'agregados:' . (int) $record->getAttribute('election_position_id') . ':' . $jerarquia['DEPARTAMENTO'];

        try {
            $fila = Database::connection()->selectOne('SELECT GET_LOCK(?, 30) AS ok', [$nombre]);

            return (int) ($fila['ok'] ?? 0) === 1 ? $nombre : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function liberar(?string $nombre): void
    {
        if ($nombre === null) {
            return;
        }

        try {
            Database::connection()->selectOne('SELECT RELEASE_LOCK(?) AS ok', [$nombre]);
        } catch (\Throwable) {
            // Se libera solo al cerrar la conexion.
        }
    }

    /**
     * Totales del ambito (sufragantes, blanco, nulos, no marcados) de las
     * actas validadas. Sin actas validadas la fila se borra.
     *
     * @param array<string, mixed> $suma
     */
    private function recalcularTotales(string $ambito, int $ambitoId, int $cargoId, array $suma, string $ahora): void
    {
        $db = Database::connection();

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
