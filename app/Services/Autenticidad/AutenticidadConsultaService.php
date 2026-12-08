<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use App\Core\Database;
use App\Models\PrecountValidation;

/**
 * Consultas de solo lectura de la autenticidad del E-14: el resumen y la
 * lista de /dia-d/autenticidad, y el bloque "Autenticidad" de la revision de un acta.
 */
final class AutenticidadConsultaService
{
    /** Filtros de la lista: clave => etiqueta. */
    public const FILTROS = [
        '' => 'Todas',
        'con_alertas' => 'Con alertas de autenticidad pendientes',
        'qr_valido' => 'QR válido',
        'sin_qr' => 'Sin QR legible',
        'duplicados' => 'Duplicados o QR cambiado',
        'cotejadas_ok' => 'Cotejadas con la publicación (coinciden)',
        'discrepancias' => 'Difieren de la publicación',
    ];

    /** Alertas que agrupa cada filtro. */
    private const GRUPOS = [
        'duplicados' => ['QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA', 'FOTO_DUPLICADA'],
        'discrepancias' => ['E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION'],
    ];

    /** @return list<string> */
    private static function tipos(string $grupo): array
    {
        return self::GRUPOS[$grupo] ?? PrecountValidation::TIPOS_AUTENTICIDAD;
    }

    /** "IN ('A', 'B')" a partir de constantes de la clase, nunca de la entrada. */
    private static function enLista(array $tipos): string
    {
        return "IN ('" . implode("', '", $tipos) . "')";
    }

    /**
     * Totales por acta (no por foto).
     *
     * @return array<string, int>
     */
    public function resumen(): array
    {
        // Agrupa las 240.000 filas de acta_autenticidad (1,6 s a escala nacional): el
        // resultado se comparte 30 s entre quienes abren la pantalla.
        return \App\Support\CacheCorta::recordar('autenticidad.resumen', 30, fn (): array => $this->calcularResumen());
    }

    /** @return array<string, int> */
    private function calcularResumen(): array
    {
        $db = Database::connection();

        $actas = $db->selectOne(
            'SELECT COUNT(*) AS analizadas, COALESCE(SUM(qr_ok), 0) AS con_qr_valido, COALESCE(SUM(sin_qr), 0) AS sin_qr,'
            . ' COALESCE(SUM(cot_ok), 0) AS cotejadas_ok, COALESCE(SUM(pendientes), 0) AS pendientes FROM ('
            . 'SELECT `precount_record_id`, MAX(`qr_valido`) AS qr_ok,'
            . " (SUM(`qr_texto` IS NOT NULL) = 0 AND SUM(`estado` = 'procesada') > 0) AS sin_qr,"
            . " MAX(`cotejo_estado` = 'coincide') AS cot_ok, (SUM(`estado` = 'pendiente') > 0) AS pendientes"
            . ' FROM `acta_autenticidad` GROUP BY `precount_record_id`) t'
        ) ?? [];

        $contar = static fn (array $tipos): int => (int) ($db->selectOne(
            'SELECT COUNT(DISTINCT `precount_record_id`) AS n FROM `precount_validations` WHERE `tipo` ' . self::enLista($tipos)
        )['n'] ?? 0);

        $oficiales = $db->selectOne('SELECT COUNT(*) AS n, COALESCE(SUM(`leido_ia`), 0) AS con_votos FROM `e14_oficiales`') ?? [];

        return [
            'analizadas' => (int) ($actas['analizadas'] ?? 0),
            'con_qr_valido' => (int) ($actas['con_qr_valido'] ?? 0),
            'sin_qr' => (int) ($actas['sin_qr'] ?? 0),
            'pendientes' => (int) ($actas['pendientes'] ?? 0),
            'duplicados' => $contar(self::GRUPOS['duplicados']),
            'cotejadas_ok' => (int) ($actas['cotejadas_ok'] ?? 0),
            'discrepancias' => $contar(self::GRUPOS['discrepancias']),
            'oficiales' => (int) ($oficiales['n'] ?? 0),
            'oficiales_con_votos' => (int) ($oficiales['con_votos'] ?? 0),
        ];
    }

    /**
     * Lista paginada de actas con su estado de autenticidad.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(string $filtro, int $pagina, int $porPagina = 25): array
    {
        $db = Database::connection();
        $pagina = max(1, $pagina);
        $filtro = array_key_exists($filtro, self::FILTROS) ? $filtro : '';

        if ($filtro === '') {
            return $this->listarSinFiltro($pagina, $porPagina);
        }

        $alerta = static fn (array $tipos): string => 'EXISTS (SELECT 1 FROM `precount_validations` v WHERE v.`precount_record_id` = r.`id` AND v.`tipo` '
            . self::enLista($tipos) . ')';

        $having = match ($filtro) {
            'qr_valido' => 'HAVING MAX(a.`qr_valido`) = 1',
            'sin_qr' => "HAVING SUM(a.`qr_texto` IS NOT NULL) = 0 AND SUM(a.`estado` = 'procesada') > 0",
            'cotejadas_ok' => "HAVING MAX(a.`cotejo_estado` = 'coincide') = 1",
            default => '',
        };
        $where = match ($filtro) {
            'duplicados', 'discrepancias' => 'WHERE ' . $alerta(self::tipos($filtro)),
            'con_alertas' => 'WHERE EXISTS (SELECT 1 FROM `precount_validations` v WHERE v.`precount_record_id` = r.`id` AND v.`resuelta` = 0 AND v.`tipo` '
                . self::enLista(PrecountValidation::TIPOS_AUTENTICIDAD) . ')',
            default => '',
        };

        $desde = ' FROM `acta_autenticidad` a INNER JOIN `precount_records` r ON r.`id` = a.`precount_record_id`'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' LEFT JOIN `election_positions` ep ON ep.`id` = r.`election_position_id` ' . $where
            . ' GROUP BY r.`id`, r.`version`, r.`estado`, m.`numero`, p.`nombre`, mu.`nombre`, ep.`nombre` ' . $having;

        $total = (int) ($db->selectOne('SELECT COUNT(*) AS n FROM (SELECT r.`id`' . $desde . ') t')['n'] ?? 0);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min($pagina, $ultima);

        $filas = $db->select(
            'SELECT r.`id`, r.`version`, r.`estado`, m.`numero` AS mesa, p.`nombre` AS puesto, mu.`nombre` AS municipio,'
            . ' ep.`nombre` AS cargo, COUNT(*) AS fotos, MAX(a.`qr_valido`) AS qr_valido, SUM(a.`qr_texto` IS NOT NULL) AS fotos_con_qr,'
            . ' MAX(CASE a.`cotejo_estado` WHEN \'difiere\' THEN 3 WHEN \'coincide\' THEN 2 WHEN \'sin_oficial\' THEN 1 ELSE 0 END) AS cotejo,'
            . ' (SELECT COUNT(*) FROM `precount_validations` v WHERE v.`precount_record_id` = r.`id` AND v.`resuelta` = 0 AND v.`tipo` '
            . self::enLista(PrecountValidation::TIPOS_AUTENTICIDAD) . ') AS alertas'
            . $desde . ' ORDER BY alertas DESC, r.`id` DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina)
        );

        return [
            'data' => $filas,
            'meta' => [
                'current_page' => $pagina,
                'last_page' => $ultima,
                'per_page' => $porPagina,
                'total' => $total,
                'from' => $total === 0 ? 0 : ($pagina - 1) * $porPagina + 1,
                'to' => min($total, $pagina * $porPagina),
            ],
        ];
    }

    /**
     * Lista sin filtro, ordenada por alertas pendientes (mas primero) y luego por id (mas nuevo
     * primero). La consulta general calculaba las alertas de CADA acta antes de ordenar (16 s con
     * 240.000 actas): aqui se toman primero las actas con alertas (pocas, por la tabla de alertas)
     * y luego el resto por id descendente, y solo se leen los datos de las 25 de la pagina.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function listarSinFiltro(int $pagina, int $porPagina): array
    {
        $db = Database::connection();
        $tipos = self::enLista(PrecountValidation::TIPOS_AUTENTICIDAD);

        $total = (int) ($db->selectOne('SELECT COUNT(DISTINCT `precount_record_id`) AS n FROM `acta_autenticidad`')['n'] ?? 0);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min($pagina, $ultima);
        $desde = ($pagina - 1) * $porPagina;

        $conAlerta = $db->select(
            'SELECT v.`precount_record_id` AS id, COUNT(*) AS n FROM `precount_validations` v'
            . " WHERE v.`resuelta` = 0 AND v.`tipo` {$tipos}"
            . ' AND EXISTS (SELECT 1 FROM `acta_autenticidad` a WHERE a.`precount_record_id` = v.`precount_record_id`)'
            . ' GROUP BY v.`precount_record_id` ORDER BY n DESC, v.`precount_record_id` DESC'
        );

        $alertas = [];

        foreach ($conAlerta as $f) {
            $alertas[(int) $f['id']] = (int) $f['n'];
        }

        $ids = array_map(static fn (array $f): int => (int) $f['id'], array_slice($conAlerta, $desde, $porPagina));
        $faltan = $porPagina - count($ids);

        if ($faltan > 0 && $total > 0) {
            $resto = $db->select(
                'SELECT a.`precount_record_id` AS id FROM `acta_autenticidad` a'
                . ' LEFT JOIN (SELECT DISTINCT `precount_record_id` FROM `precount_validations`'
                . "   WHERE `resuelta` = 0 AND `tipo` {$tipos}) al ON al.`precount_record_id` = a.`precount_record_id`"
                . ' WHERE al.`precount_record_id` IS NULL'
                . ' GROUP BY a.`precount_record_id` ORDER BY a.`precount_record_id` DESC'
                . ' LIMIT ' . $faltan . ' OFFSET ' . max(0, $desde - count($conAlerta))
            );

            foreach ($resto as $f) {
                $ids[] = (int) $f['id'];
            }
        }

        $filas = [];

        if ($ids !== []) {
            $marcas = implode(', ', array_fill(0, count($ids), '?'));
            $porId = [];

            foreach ($db->select(
                'SELECT r.`id`, r.`version`, r.`estado`, m.`numero` AS mesa, p.`nombre` AS puesto, mu.`nombre` AS municipio,'
                . ' ep.`nombre` AS cargo, COUNT(*) AS fotos, MAX(a.`qr_valido`) AS qr_valido, SUM(a.`qr_texto` IS NOT NULL) AS fotos_con_qr,'
                . " MAX(CASE a.`cotejo_estado` WHEN 'difiere' THEN 3 WHEN 'coincide' THEN 2 WHEN 'sin_oficial' THEN 1 ELSE 0 END) AS cotejo"
                . ' FROM `acta_autenticidad` a INNER JOIN `precount_records` r ON r.`id` = a.`precount_record_id`'
                . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
                . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
                . ' LEFT JOIN `election_positions` ep ON ep.`id` = r.`election_position_id`'
                . " WHERE r.`id` IN ({$marcas})"
                . ' GROUP BY r.`id`, r.`version`, r.`estado`, m.`numero`, p.`nombre`, mu.`nombre`, ep.`nombre`',
                $ids
            ) as $f) {
                $f['alertas'] = $alertas[(int) $f['id']] ?? 0;
                $porId[(int) $f['id']] = $f;
            }

            foreach ($ids as $id) {
                if (isset($porId[$id])) {
                    $filas[] = $porId[$id];
                }
            }
        }

        return [
            'data' => $filas,
            'meta' => [
                'current_page' => $pagina,
                'last_page' => $ultima,
                'per_page' => $porPagina,
                'total' => $total,
                'from' => $total === 0 ? 0 : $desde + 1,
                'to' => min($total, $pagina * $porPagina),
            ],
        ];
    }

    /**
     * Bloque "Autenticidad" de la revision de un acta.
     *
     * @return array{fotos: list<array<string, mixed>>, oficial: array<string, mixed>|null}
     */
    public function deActa(int $recordId): array
    {
        $db = Database::connection();
        $fotos = $db->select(
            'SELECT `precount_evidence_id`, `qr_texto`, `qr_valido`, `huella_formulario`, `huella_copia`, `exif_fecha`, `exif_software`,'
            . ' `exif_modelo`, `distancia_puesto_m`, `cotejo_estado`, `estado`, `resultado`'
            . ' FROM `acta_autenticidad` WHERE `precount_record_id` = ? ORDER BY `precount_evidence_id`',
            [$recordId]
        );

        $fotos = array_map(static function (array $f): array {
            $resultado = json_decode((string) $f['resultado'], true);

            return [
                'evidence_id' => (int) $f['precount_evidence_id'],
                'estado' => $f['estado'],
                'qr_texto' => $f['qr_texto'],
                'qr_valido' => (bool) $f['qr_valido'],
                'huella_formulario' => $f['huella_formulario'] === null ? null : substr((string) $f['huella_formulario'], 0, 12),
                'exif_fecha' => $f['exif_fecha'],
                'exif_software' => $f['exif_software'],
                'exif_modelo' => $f['exif_modelo'],
                'exif_nota' => is_array($resultado) ? ($resultado['exif']['nota'] ?? null) : null,
                'distancia_puesto_m' => $f['distancia_puesto_m'] === null ? null : (int) $f['distancia_puesto_m'],
                'cotejo_estado' => $f['cotejo_estado'],
                'error' => is_array($resultado) ? ($resultado['error'] ?? null) : null,
            ];
        }, $fotos);

        $oficial = $db->selectOne(
            'SELECT o.`corporacion`, o.`archivo`, o.`huella_formulario`, o.`leido_ia`, o.`importado_at`'
            . ' FROM `precount_records` r INNER JOIN `election_positions` ep ON ep.`id` = r.`election_position_id`'
            . ' INNER JOIN `e14_oficiales` o ON o.`mesa_id` = r.`polling_table_id`'
            . " AND o.`corporacion` = CASE ep.`tipo` WHEN 'gobernacion' THEN 'GOB' WHEN 'alcaldia' THEN 'ALC' END"
            . ' WHERE r.`id` = ?',
            [$recordId]
        );

        return [
            'fotos' => $fotos,
            'oficial' => $oficial === null ? null : [
                'corporacion' => $oficial['corporacion'],
                'archivo' => $oficial['archivo'],
                'huella_formulario' => $oficial['huella_formulario'] === null ? null : substr((string) $oficial['huella_formulario'], 0, 12),
                'votos_leidos' => (bool) $oficial['leido_ia'],
                'importado_at' => $oficial['importado_at'],
            ],
        ];
    }
}
