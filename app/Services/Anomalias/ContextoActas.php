<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Core\Database;
use App\Services\Autenticidad\CotejoOficialService;

/**
 * Carga de las actas de un cargo con todo lo que necesitan las reglas y la
 * conciliacion (Fase K). Solo lectura.
 *
 * Por cada mesa con acta devuelve el acta VIGENTE (la VALIDADA si la hay; si
 * no, la version mas alta; las REEMPLAZADA son historia y no cuentan), las
 * versiones restantes (para conciliar con otros testigos), la ultima lectura de
 * IA completada del acta vigente y el E-14 oficial leido, si existen.
 *
 * Forma de cada mesa:
 *   mesa_id, numero, puesto_id, municipio_id, municipio_codigo, habilitados, cargo_id,
 *   vigente{record_id, version, estado, usuario_id, sufragantes, nulos, blanco,
 *           blanco_reportado, no_marcados, votos[candidate_id => int]},
 *   otras[] (misma forma que vigente), ia|null y oficial|null (lecturas normalizadas).
 */
final class ContextoActas
{
    /** Ids por consulta IN (...). */
    private const LOTE = 1000;

    /**
     * @param array{puesto_id?: int, mesa_ids?: list<int>} $alcance sin claves = todo el cargo
     * @param bool $conFuentes false omite la lectura de IA y el E-14 oficial (no hacen falta para las reglas)
     * @return array<int, array<string, mixed>> mesa_id => mesa
     */
    public function cargar(int $cargoId, array $alcance = [], bool $conFuentes = true): array
    {
        $db = Database::connection();
        $bind = [$cargoId];
        $donde = '';

        if (isset($alcance['puesto_id'])) {
            $donde = ' AND m.`puesto_votacion_id` = ?';
            $bind[] = $alcance['puesto_id'];
        } elseif (isset($alcance['mesa_ids'])) {
            if ($alcance['mesa_ids'] === []) {
                return [];
            }

            $donde = ' AND r.`polling_table_id` IN (' . implode(',', array_map('intval', $alcance['mesa_ids'])) . ')';
        }

        $filas = $db->select(
            'SELECT r.`id`, r.`polling_table_id` AS mesa_id, r.`version`, r.`estado`, r.`total_sufragantes`, r.`votos_nulos`,'
            . ' r.`votos_blanco`, r.`blanco_reportado`, r.`votos_no_marcados`, m.`numero`, m.`votantes_habilitados`,'
            . ' m.`puesto_votacion_id` AS puesto_id, p.`municipio_id`, mu.`codigo` AS municipio_codigo'
            . ' FROM `precount_records` r'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . " WHERE r.`election_position_id` = ? AND r.`estado` <> 'REEMPLAZADA'" . $donde
            . ' ORDER BY r.`id`',
            $bind
        );

        if ($filas === []) {
            return [];
        }

        $ids = array_map(static fn (array $f): int => (int) $f['id'], $filas);
        $votos = $this->votos($ids);
        $usuarios = $this->usuarios($ids);

        /** @var array<int, list<array<string, mixed>>> $porMesa */
        $porMesa = [];
        $mesas = [];

        foreach ($filas as $f) {
            $id = (int) $f['id'];
            $mesaId = (int) $f['mesa_id'];
            $porMesa[$mesaId][] = [
                'record_id' => $id,
                'version' => (int) $f['version'],
                'estado' => (string) $f['estado'],
                'usuario_id' => $usuarios[$id] ?? null,
                'sufragantes' => (int) $f['total_sufragantes'],
                'nulos' => (int) $f['votos_nulos'],
                'blanco' => (int) $f['votos_blanco'],
                'blanco_reportado' => (bool) $f['blanco_reportado'],
                'no_marcados' => (int) $f['votos_no_marcados'],
                'votos' => $votos[$id] ?? [],
            ];
            $mesas[$mesaId] ??= [
                'mesa_id' => $mesaId,
                'numero' => (string) $f['numero'],
                'puesto_id' => (int) $f['puesto_id'],
                'municipio_id' => (int) $f['municipio_id'],
                'municipio_codigo' => (string) $f['municipio_codigo'],
                'habilitados' => (int) $f['votantes_habilitados'],
                'cargo_id' => $cargoId,
            ];
        }

        foreach ($porMesa as $mesaId => $actas) {
            [$vigente, $otras] = self::vigente($actas);
            $mesas[$mesaId]['vigente'] = $vigente;
            $mesas[$mesaId]['otras'] = $otras;
            $mesas[$mesaId]['ia'] = null;
            $mesas[$mesaId]['oficial'] = null;
        }

        if ($conFuentes) {
            $this->adjuntarFuentes($cargoId, $mesas);
        }

        return $mesas;
    }

    /**
     * Separa el acta vigente de las demas: la VALIDADA (la de mayor version si hubiera
     * varias) o, si no hay, la version mas alta.
     *
     * @param list<array<string, mixed>> $actas
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    public static function vigente(array $actas): array
    {
        usort($actas, static function (array $a, array $b): int {
            $va = $a['estado'] === 'VALIDADA' ? 1 : 0;
            $vb = $b['estado'] === 'VALIDADA' ? 1 : 0;

            return [$vb, (int) $b['version']] <=> [$va, (int) $a['version']];
        });

        $vigente = array_shift($actas);

        return [$vigente, $actas];
    }

    /**
     * La mesa en la forma que esperan las reglas (acta vigente).
     *
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    public static function paraReglas(array $ctx): array
    {
        $v = $ctx['vigente'];

        return [
            'mesa_id' => (int) $ctx['mesa_id'],
            'numero' => $ctx['numero'] ?? null,
            'puesto_id' => $ctx['puesto_id'] ?? null,
            'habilitados' => (int) ($ctx['habilitados'] ?? 0),
            'sufragantes' => (int) $v['sufragantes'],
            'nulos' => (int) $v['nulos'],
            'blanco' => (int) $v['blanco'],
            'no_marcados' => (int) $v['no_marcados'],
            'votos' => (array) $v['votos'],
        ];
    }

    /**
     * @param list<int> $recordIds
     * @return array<int, array<int, int>> record_id => [candidate_id => votos]
     */
    private function votos(array $recordIds): array
    {
        $salida = [];

        foreach (array_chunk($recordIds, self::LOTE) as $lote) {
            foreach (Database::connection()->select(
                'SELECT `precount_record_id`, `candidate_id`, `votos` FROM `precount_votes` WHERE `precount_record_id` IN (' . implode(',', $lote) . ')'
            ) as $v) {
                $salida[(int) $v['precount_record_id']][(int) $v['candidate_id']] = (int) $v['votos'];
            }
        }

        return $salida;
    }

    /**
     * @param list<int> $recordIds
     * @return array<int, int> record_id => usuario que lo reporto
     */
    private function usuarios(array $recordIds): array
    {
        $salida = [];

        foreach (array_chunk($recordIds, self::LOTE) as $lote) {
            foreach (Database::connection()->select(
                'SELECT `precount_record_id`, `reportado_por_usuario_id` FROM `precount_metadata` WHERE `precount_record_id` IN (' . implode(',', $lote) . ') ORDER BY `id` DESC'
            ) as $m) {
                $salida[(int) $m['precount_record_id']] = (int) $m['reportado_por_usuario_id'];
            }
        }

        return $salida;
    }

    /**
     * Lectura de IA (ultima completada del acta vigente) y E-14 oficial leido.
     *
     * @param array<int, array<string, mixed>> $mesas
     */
    private function adjuntarFuentes(int $cargoId, array &$mesas): void
    {
        $db = Database::connection();
        $recordIds = [];
        $porRecord = [];

        foreach ($mesas as $mesaId => $m) {
            $recordIds[] = (int) $m['vigente']['record_id'];
            $porRecord[(int) $m['vigente']['record_id']] = $mesaId;
        }

        foreach (array_chunk($recordIds, self::LOTE) as $lote) {
            foreach ($db->select(
                "SELECT `precount_record_id`, `resultado` FROM `precount_lecturas_ia` WHERE `estado` = 'completada'"
                . ' AND `resultado` IS NOT NULL AND `precount_record_id` IN (' . implode(',', $lote) . ') ORDER BY `id`'
            ) as $l) {
                $lectura = json_decode((string) $l['resultado'], true);

                if (is_array($lectura)) {
                    $mesas[$porRecord[(int) $l['precount_record_id']]]['ia'] = $lectura;
                }
            }
        }

        $tipo = $db->selectOne('SELECT `tipo` FROM `election_positions` WHERE `id` = ?', [$cargoId]);
        $corporacion = CotejoOficialService::corporacionDeTipo($tipo['tipo'] ?? null);

        if ($corporacion === null) {
            return;
        }

        foreach (array_chunk(array_keys($mesas), self::LOTE) as $lote) {
            foreach ($db->select(
                'SELECT `mesa_id`, `votos` FROM `e14_oficiales` WHERE `corporacion` = ? AND `votos` IS NOT NULL AND `mesa_id` IN (' . implode(',', array_map('intval', $lote)) . ')',
                [$corporacion]
            ) as $o) {
                $votos = json_decode((string) $o['votos'], true);

                if (is_array($votos)) {
                    $mesas[(int) $o['mesa_id']]['oficial'] = $votos;
                }
            }
        }
    }
}
