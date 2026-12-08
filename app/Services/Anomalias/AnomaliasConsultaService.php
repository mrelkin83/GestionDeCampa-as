<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\ValidationException;
use App\Services\Auditoria;

/**
 * Consultas y revision de anomalias y conciliacion (Fase K): resumen, listas
 * filtrables, cambio de estado con nota (auditado) y textos explicativos.
 * Todo son indicios para revision humana.
 */
final class AnomaliasConsultaService
{
    public const ESTADOS = ['abierta', 'revisada', 'descartada', 'confirmada'];
    public const SEVERIDADES = ['CRITICAL', 'WARNING', 'INFO'];
    public const ESTADOS_CONCILIACION = ['discrepante', 'una_fuente', 'conciliada'];

    // -----------------------------------------------------------------
    // Resumen
    // -----------------------------------------------------------------

    /**
     * @return array{abiertas: int, criticas: int, warning: int, info: int, total: int, por_tipo: array<string, int>}
     */
    public function resumen(): array
    {
        $db = Database::connection();
        $r = ['abiertas' => 0, 'criticas' => 0, 'warning' => 0, 'info' => 0, 'total' => 0, 'por_tipo' => []];

        foreach ($db->select("SELECT `severidad`, `tipo`, COUNT(*) AS n FROM `anomalias` WHERE `estado` = 'abierta' GROUP BY `severidad`, `tipo`") as $f) {
            $n = (int) $f['n'];
            $r['abiertas'] += $n;
            $r['por_tipo'][(string) $f['tipo']] = ($r['por_tipo'][(string) $f['tipo']] ?? 0) + $n;

            match ($f['severidad']) {
                'CRITICAL' => $r['criticas'] += $n,
                'WARNING' => $r['warning'] += $n,
                default => $r['info'] += $n,
            };
        }

        $r['total'] = (int) ($db->selectOne('SELECT COUNT(*) AS n FROM `anomalias`')['n'] ?? 0);
        arsort($r['por_tipo']);

        return $r;
    }

    /**
     * @return array{conciliada: int, una_fuente: int, discrepante: int, total: int}
     */
    public function resumenConciliacion(): array
    {
        $r = ['conciliada' => 0, 'una_fuente' => 0, 'discrepante' => 0, 'total' => 0];

        foreach (Database::connection()->select('SELECT `estado`, COUNT(*) AS n FROM `conciliacion_mesas` GROUP BY `estado`') as $f) {
            $r[(string) $f['estado']] = (int) $f['n'];
            $r['total'] += (int) $f['n'];
        }

        return $r;
    }

    // -----------------------------------------------------------------
    // Listas
    // -----------------------------------------------------------------

    /**
     * Filtros validados de la lista de anomalias.
     *
     * @param array<string, mixed> $crudos
     * @return array{tipo: string, severidad: string, estado: string, municipio_id: int}
     */
    public static function filtrosAnomalias(array $crudos): array
    {
        $tipo = (string) ($crudos['tipo'] ?? '');
        $severidad = (string) ($crudos['severidad'] ?? '');
        // Sin filtro de estado se muestran las abiertas, que es lo que hay que atender.
        $estado = array_key_exists('estado', $crudos) ? (string) $crudos['estado'] : 'abierta';

        return [
            'tipo' => array_key_exists($tipo, AnomaliasService::ETIQUETAS) ? $tipo : '',
            'severidad' => in_array($severidad, self::SEVERIDADES, true) ? $severidad : '',
            'estado' => in_array($estado, self::ESTADOS, true) ? $estado : '',
            'municipio_id' => max(0, (int) ($crudos['municipio_id'] ?? 0)),
        ];
    }

    /**
     * @param array<string, mixed> $filtros los de filtrosAnomalias()
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(array $filtros, int $pagina, int $porPagina = 25): array
    {
        $db = Database::connection();
        [$donde, $bind] = $this->donde($filtros);
        $desde = ' FROM `anomalias` a LEFT JOIN `mesas` m ON m.`id` = a.`mesa_id`'
            . ' LEFT JOIN `puestos_votacion` p ON p.`id` = COALESCE(a.`puesto_id`, m.`puesto_votacion_id`)'
            . ' LEFT JOIN `municipios` mu ON mu.`id` = a.`municipio_id`'
            . ' LEFT JOIN `election_positions` ep ON ep.`id` = a.`election_position_id`'
            . ' LEFT JOIN `users` u ON u.`id` = a.`revisada_por`' . $donde;

        $total = (int) ($db->selectOne('SELECT COUNT(*) AS n' . $desde, $bind)['n'] ?? 0);
        [$pagina, $meta] = self::paginar($total, $pagina, $porPagina);

        $filas = $db->select(
            'SELECT a.*, m.`numero` AS mesa, p.`nombre` AS puesto, mu.`nombre` AS municipio, ep.`nombre` AS cargo,'
            . " TRIM(CONCAT(COALESCE(u.`first_name`, ''), ' ', COALESCE(u.`last_name`, ''))) AS revisor"
            . $desde
            . " ORDER BY (a.`estado` = 'abierta') DESC, FIELD(a.`severidad`, 'CRITICAL', 'WARNING', 'INFO'), a.`id` DESC"
            . ' LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            $bind
        );

        return ['data' => $this->decodificar($filas), 'meta' => $meta];
    }

    /**
     * Todas las filas (para exportar), sin paginar.
     *
     * @param array<string, mixed> $filtros
     * @return list<array<string, mixed>>
     */
    public function todas(array $filtros): array
    {
        $filas = [];

        for ($p = 1;; ++$p) {
            $pagina = $this->listar($filtros, $p, 500);
            array_push($filas, ...$pagina['data']);

            if ($p >= $pagina['meta']['last_page']) {
                return $filas;
            }
        }
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: list<mixed>}
     */
    private function donde(array $filtros): array
    {
        $cond = [];
        $bind = [];

        foreach (['tipo', 'severidad', 'estado'] as $campo) {
            if (($filtros[$campo] ?? '') !== '') {
                $cond[] = "a.`{$campo}` = ?";
                $bind[] = $filtros[$campo];
            }
        }

        if ((int) ($filtros['municipio_id'] ?? 0) > 0) {
            $cond[] = 'a.`municipio_id` = ?';
            $bind[] = (int) $filtros['municipio_id'];
        }

        return [$cond === [] ? '' : ' WHERE ' . implode(' AND ', $cond), $bind];
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @return list<array<string, mixed>>
     */
    private function decodificar(array $filas): array
    {
        $ids = [];

        foreach ($filas as &$f) {
            $d = json_decode((string) ($f['detalle'] ?? ''), true);
            $f['detalle'] = is_array($d) ? $d : [];
            $this->recogerCandidatos($f['detalle'], $ids);
        }
        unset($f);

        $nombres = $this->nombres(array_keys($ids));

        foreach ($filas as &$f) {
            $f['tipo_etiqueta'] = AnomaliasService::ETIQUETAS[$f['tipo']] ?? $f['tipo'];
            $f['descripcion'] = self::describir((string) $f['tipo'], $f['detalle'], $nombres);
        }
        unset($f);

        return $filas;
    }

    /**
     * Conciliacion: filtros validados.
     *
     * @param array<string, mixed> $crudos
     * @return array{estado: string, municipio_id: int}
     */
    public static function filtrosConciliacion(array $crudos): array
    {
        $estado = array_key_exists('estado', $crudos) ? (string) $crudos['estado'] : 'discrepante';

        return [
            'estado' => in_array($estado, self::ESTADOS_CONCILIACION, true) ? $estado : '',
            'municipio_id' => max(0, (int) ($crudos['municipio_id'] ?? 0)),
        ];
    }

    /**
     * @param array<string, mixed> $filtros los de filtrosConciliacion()
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listarConciliacion(array $filtros, int $pagina, int $porPagina = 25): array
    {
        $db = Database::connection();
        $cond = [];
        $bind = [];

        if (($filtros['estado'] ?? '') !== '') {
            $cond[] = 'c.`estado` = ?';
            $bind[] = $filtros['estado'];
        }

        if ((int) ($filtros['municipio_id'] ?? 0) > 0) {
            $cond[] = 'p.`municipio_id` = ?';
            $bind[] = (int) $filtros['municipio_id'];
        }

        $desde = ' FROM `conciliacion_mesas` c INNER JOIN `mesas` m ON m.`id` = c.`mesa_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `election_positions` ep ON ep.`id` = c.`election_position_id`'
            . ($cond === [] ? '' : ' WHERE ' . implode(' AND ', $cond));

        $total = (int) ($db->selectOne('SELECT COUNT(*) AS n' . $desde, $bind)['n'] ?? 0);
        [$pagina, $meta] = self::paginar($total, $pagina, $porPagina);

        $filas = $db->select(
            'SELECT c.*, m.`numero` AS mesa, p.`nombre` AS puesto, mu.`nombre` AS municipio, ep.`nombre` AS cargo'
            . $desde . ' ORDER BY FIELD(c.`estado`, \'discrepante\', \'una_fuente\', \'conciliada\'), c.`calculada_at` DESC, c.`id` DESC'
            . ' LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            $bind
        );

        $ids = [];

        foreach ($filas as &$f) {
            $f['fuentes'] = (array) json_decode((string) $f['fuentes'], true);
            $f['discrepancias'] = (array) json_decode((string) $f['discrepancias'], true);

            foreach ($f['discrepancias'] as $d) {
                if (($d['candidate_id'] ?? null) !== null) {
                    $ids[(int) $d['candidate_id']] = true;
                }
            }
        }
        unset($f);

        $nombres = $this->nombres(array_keys($ids));

        foreach ($filas as &$f) {
            $f['resumen'] = self::describirDiscrepancias($f['discrepancias'], $f['fuentes'], $nombres);
        }
        unset($f);

        return ['data' => $filas, 'meta' => $meta];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function todasConciliacion(array $filtros): array
    {
        $filas = [];

        for ($p = 1;; ++$p) {
            $pagina = $this->listarConciliacion($filtros, $p, 500);
            array_push($filas, ...$pagina['data']);

            if ($p >= $pagina['meta']['last_page']) {
                return $filas;
            }
        }
    }

    /**
     * Municipios con anomalias o conciliacion, para el filtro.
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function municipios(): array
    {
        return array_map(
            static fn (array $f): array => ['id' => (int) $f['id'], 'nombre' => (string) $f['nombre']],
            Database::connection()->select(
                'SELECT DISTINCT mu.`id`, mu.`nombre` FROM `municipios` mu WHERE mu.`id` IN (SELECT `municipio_id` FROM `anomalias` WHERE `municipio_id` IS NOT NULL)'
                . ' OR mu.`id` IN (SELECT p.`municipio_id` FROM `conciliacion_mesas` c INNER JOIN `mesas` m ON m.`id` = c.`mesa_id`'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`) ORDER BY mu.`nombre`'
            )
        );
    }

    /**
     * @return array{0: int, 1: array<string, int>}
     */
    private static function paginar(int $total, int $pagina, int $porPagina): array
    {
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $ultima);

        return [$pagina, [
            'current_page' => $pagina,
            'last_page' => $ultima,
            'per_page' => $porPagina,
            'total' => $total,
            'from' => $total === 0 ? 0 : ($pagina - 1) * $porPagina + 1,
            'to' => min($total, $pagina * $porPagina),
        ]];
    }

    // -----------------------------------------------------------------
    // Revision
    // -----------------------------------------------------------------

    /**
     * Cambia el estado de una anomalia. La nota (minimo 10 caracteres) es obligatoria y
     * queda en la anomalia y en la auditoria. Devuelve null si no existe.
     *
     * @throws ValidationException estado o nota invalidos
     * @return array<string, mixed>|null la fila actualizada
     */
    public function cambiarEstado(int $id, string $estado, string $nota, ?Model $usuario): ?array
    {
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new ValidationException(['estado' => ['El estado no es válido.']]);
        }

        $nota = trim($nota);

        if (mb_strlen($nota) < 10 || mb_strlen($nota) > 2000) {
            throw new ValidationException(['nota' => ['La nota debe tener entre 10 y 2000 caracteres.']]);
        }

        $db = Database::connection();
        $anomalia = $db->selectOne('SELECT * FROM `anomalias` WHERE `id` = ?', [$id]);

        if ($anomalia === null) {
            return null;
        }

        $ahora = Dates::nowString();
        $db->affectingStatement(
            'UPDATE `anomalias` SET `estado` = ?, `revisada_por` = ?, `revisada_at` = ?, `nota_revision` = ?, `updated_at` = ? WHERE `id` = ?',
            [$estado, $usuario?->getKey(), $ahora, $nota, $ahora, $id]
        );

        Auditoria::registrar('anomalia.revisar', 'anomalia', $id, [
            'tipo' => $anomalia['tipo'],
            'severidad' => $anomalia['severidad'],
            'mesa_id' => $anomalia['mesa_id'],
            'estado_anterior' => $anomalia['estado'],
            'estado' => $estado,
            'nota' => $nota,
        ]);

        return $db->selectOne('SELECT * FROM `anomalias` WHERE `id` = ?', [$id]);
    }

    // -----------------------------------------------------------------
    // Textos
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $detalle
     * @param array<int, true> $ids
     */
    private function recogerCandidatos(array $detalle, array &$ids): void
    {
        if (isset($detalle['candidate_id'])) {
            $ids[(int) $detalle['candidate_id']] = true;
        }

        foreach ((array) ($detalle['candidatos'] ?? []) as $c) {
            $ids[(int) ($c['candidate_id'] ?? 0)] = true;
        }

        foreach ((array) ($detalle['discrepancias'] ?? []) as $d) {
            if (($d['candidate_id'] ?? null) !== null) {
                $ids[(int) $d['candidate_id']] = true;
            }
        }

        unset($ids[0]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function nombres(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $nombres = [];

        foreach (Database::connection()->select(
            'SELECT `id`, `nombre` FROM `candidates` WHERE `id` IN (' . implode(',', array_map('intval', $ids)) . ')'
        ) as $c) {
            $nombres[(int) $c['id']] = (string) $c['nombre'];
        }

        return $nombres;
    }

    private static function pct(mixed $v): string
    {
        return number_format((float) $v * 100, 1, ',', '.') . ' %';
    }

    /**
     * Frase que explica una anomalia con sus valores y umbrales.
     *
     * @param array<string, mixed> $d detalle
     * @param array<int, string> $nombres candidate_id => nombre
     */
    public static function describir(string $tipo, array $d, array $nombres = []): string
    {
        $cand = static fn (mixed $id): string => $nombres[(int) $id] ?? ('candidato #' . (int) $id);

        return match ($tipo) {
            ReglasMesa::PARTICIPACION_IMPOSIBLE => sprintf(
                'Sufragantes %d y votos en urna %d, con %d votantes habilitados (exceso de %d).',
                $d['sufragantes'] ?? 0,
                $d['votos_urna'] ?? 0,
                $d['habilitados'] ?? 0,
                $d['exceso'] ?? 0
            ),
            ReglasMesa::PARTICIPACION_ATIPICA => sprintf(
                'Participación %s (%d de %d habilitados)%s.',
                self::pct($d['participacion'] ?? 0),
                $d['sufragantes'] ?? 0,
                $d['habilitados'] ?? 0,
                isset($d['mediana_puesto'])
                    ? sprintf(
                        '; mediana del puesto %s, z modificado %s (umbral %s) con %d mesas comparables',
                        self::pct($d['mediana_puesto']),
                        number_format((float) ($d['z_modificado'] ?? 0), 2, ',', '.'),
                        number_format((float) ($d['umbral_k'] ?? 0), 1, ',', '.'),
                        $d['comparables'] ?? 0
                    )
                    : ''
            ) . (in_array('maximo', (array) ($d['motivos'] ?? []), true) ? ' Supera el máximo de ' . self::pct($d['umbral_maximo'] ?? 0) . '.' : ''),
            ReglasMesa::CONCENTRACION_EXTREMA => sprintf(
                '%s tiene %d de %d votos válidos (%s; umbral %s).%s',
                $cand($d['candidate_id'] ?? 0),
                $d['votos'] ?? 0,
                $d['votos_validos'] ?? 0,
                self::pct($d['proporcion'] ?? 0),
                self::pct($d['umbral'] ?? 0),
                isset($d['proporcion_resto_puesto']) ? ' En el resto del puesto: ' . self::pct($d['proporcion_resto_puesto']) . '.' : ' No hay otras mesas del puesto con que comparar.'
            ),
            ReglasMesa::VOTOS_CERO_ATIPICO => 'Con cero votos en la mesa: ' . implode('; ', array_map(
                static fn (array $c): string => $cand($c['candidate_id'] ?? 0) . ' (promedia ' . self::pct($c['proporcion_resto_puesto'] ?? 0) . ' en el resto del puesto)',
                (array) ($d['candidatos'] ?? [])
            )) . '.',
            ReglasMesa::RESULTADOS_CLONADOS => sprintf(
                'Mismo resultado en todas las casillas (%d votos) que la(s) mesa(s) %s del municipio.',
                $d['total_votos'] ?? 0,
                implode(', ', array_map(static fn (array $m): string => (string) ($m['numero'] ?? $m['mesa_id'] ?? '?'), (array) ($d['mesas_iguales'] ?? [])))
            ),
            ReglasMesa::NULOS_ALTOS => sprintf('Nulos: %d de %d votos en urna (%s; umbral %s).', $d['cantidad'] ?? 0, $d['votos_urna'] ?? 0, self::pct($d['proporcion'] ?? 0), self::pct($d['umbral'] ?? 0)),
            ReglasMesa::NO_MARCADOS_ALTOS => sprintf('No marcados: %d de %d votos en urna (%s; umbral %s).', $d['cantidad'] ?? 0, $d['votos_urna'] ?? 0, self::pct($d['proporcion'] ?? 0), self::pct($d['umbral'] ?? 0)),
            AnomaliasService::DIFERENCIA_FUENTES => self::describirDiscrepancias((array) ($d['discrepancias'] ?? []), [], $nombres),
            AnomaliasService::ULTIMO_DIGITO => sprintf(
                'Chi-cuadrado %s con %d g.l. (p = %s) sobre %d observaciones; umbral p < %s. Indicio débil, no prueba.',
                number_format((float) ($d['chi2'] ?? 0), 2, ',', '.'),
                $d['grados_libertad'] ?? 9,
                rtrim(rtrim(number_format((float) ($d['p_valor'] ?? 1), 6, ',', '.'), '0'), ','),
                $d['observaciones'] ?? 0,
                (string) ($d['umbral_p'] ?? '')
            ),
            default => $tipo,
        };
    }

    /**
     * Texto de las casillas en las que difieren las fuentes.
     *
     * @param list<array<string, mixed>> $discrepancias
     * @param list<array<string, mixed>> $fuentes
     * @param array<int, string> $nombres
     */
    public static function describirDiscrepancias(array $discrepancias, array $fuentes, array $nombres = []): string
    {
        if ($discrepancias === []) {
            return '';
        }

        $etiquetas = [];

        foreach ($fuentes as $f) {
            $etiquetas[(string) ($f['clave'] ?? '')] = (string) ($f['etiqueta'] ?? '');
        }

        $corta = static fn (string $clave): string => match (true) {
            $clave === 'testigo_vigente' => 'testigo',
            $clave === 'lectura_ia' => 'IA',
            $clave === 'e14_oficial' => 'oficial',
            default => $etiquetas[$clave] ?? $clave,
        };

        $partes = [];

        foreach (array_slice($discrepancias, 0, 6) as $d) {
            $campo = ($d['candidate_id'] ?? null) !== null
                ? ($nombres[(int) $d['candidate_id']] ?? 'candidato #' . (int) $d['candidate_id'])
                : (ConciliacionService::TOTALES[$d['campo'] ?? ''] ?? (string) ($d['campo'] ?? ''));
            $valores = [];

            foreach ((array) ($d['valores'] ?? []) as $clave => $v) {
                $valores[] = $corta((string) $clave) . ' ' . (int) $v;
            }

            $partes[] = $campo . ': ' . implode(' / ', $valores);
        }

        return implode('; ', $partes) . (count($discrepancias) > 6 ? '; y ' . (count($discrepancias) - 6) . ' más' : '') . '.';
    }
}
