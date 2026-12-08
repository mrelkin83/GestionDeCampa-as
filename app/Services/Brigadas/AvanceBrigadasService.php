<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\Dates;
use App\Services\Auditoria;
use App\Support\CacheCorta;
use App\Support\ExportSeguro;
use DateTimeImmutable;

/**
 * Tablero de avance de la puerta a puerta: por territorio y por equipo.
 *
 * Definiciones (documentadas en docs/VOLUNTARIOS-Y-BRIGADAS.md):
 *  - Visitas: todas las filas de visitas_puerta del periodo.
 *  - Viviendas visitadas: direcciones distintas (normalizadas) con al menos una visita cuyo resultado NO fue
 *    "direccion invalida". Una vivienda a la que hay que "volver" cuenta como visitada.
 *  - Cobertura %: viviendas visitadas sobre viviendas estimadas del territorio, con tope de 100 (null si no hay estimado).
 *  - Fichas nuevas: visitas que crearon una ficha de votante nueva con autorizacion de la persona.
 *  - Ritmo: visitas por dia con actividad (visitas / dias distintos con visitas).
 *
 * Son consultas agregadas sobre indices cubrientes (ver visitas_puerta_tablero_index y visitas_puerta_dia_index): no leen
 * la tabla completa. El resultado se guarda 10 s en una cache corta (no en pruebas).
 */
final class AvanceBrigadasService
{
    /** Dias de la serie del ritmo diario cuando no se pide un periodo. */
    private const DIAS_RITMO = 14;

    /**
     * @param array<string, mixed> $filtros equipo_id, municipio_id, estado, desde, hasta (Y-m-d)
     * @return array<string, mixed>
     */
    public function resumen(int $campanaId, array $filtros = [], int $ttlSegundos = 10): array
    {
        $f = $this->filtros($filtros);

        return CacheCorta::recordar(
            'brigadas.avance.' . $campanaId . '.' . md5((string) json_encode($f)),
            $ttlSegundos,
            fn (): array => $this->calcular($campanaId, $f)
        );
    }

    /**
     * Filtros saneados.
     *
     * @param array<string, mixed> $filtros
     * @return array{equipo_id: int, municipio_id: int, estado: string, desde: string, hasta: string}
     */
    public function filtros(array $filtros): array
    {
        $estado = (string) ($filtros['estado'] ?? '');
        $desde = (string) ($filtros['desde'] ?? '');
        $hasta = (string) ($filtros['hasta'] ?? '');

        return [
            'equipo_id' => max(0, (int) ($filtros['equipo_id'] ?? 0)),
            'municipio_id' => max(0, (int) ($filtros['municipio_id'] ?? 0)),
            'estado' => isset(BrigadasSupport::ESTADOS_TERRITORIO[$estado]) ? $estado : '',
            'desde' => BrigadasSupport::fechaValida($desde) ? $desde : '',
            'hasta' => BrigadasSupport::fechaValida($hasta) ? $hasta : '',
        ];
    }

    /**
     * @param array{equipo_id: int, municipio_id: int, estado: string, desde: string, hasta: string} $f
     * @return array<string, mixed>
     */
    private function calcular(int $campanaId, array $f): array
    {
        $db = Database::connection();

        // 1) Territorios del filtro.
        $cond = 't.`campana_id` = ?';
        $bind = [$campanaId];

        if ($f['equipo_id'] > 0) {
            $cond .= ' AND t.`equipo_id` = ?';
            $bind[] = $f['equipo_id'];
        }

        if ($f['municipio_id'] > 0) {
            $cond .= ' AND t.`municipio_id` = ?';
            $bind[] = $f['municipio_id'];
        }

        if ($f['estado'] !== '') {
            $cond .= ' AND t.`estado` = ?';
            $bind[] = $f['estado'];
        }

        $territorios = $db->select(
            'SELECT t.`id`, t.`nombre`, t.`barrio`, t.`estado`, t.`viviendas_estimadas`, t.`equipo_id`, e.`nombre` AS equipo, m.`nombre` AS municipio'
            . ' FROM `territorios_brigada` t LEFT JOIN `equipos` e ON e.`id` = t.`equipo_id` LEFT JOIN `municipios` m ON m.`id` = t.`municipio_id`'
            . " WHERE {$cond} ORDER BY t.`nombre` ASC, t.`id` ASC",
            $bind
        );

        // 2) Agregado de visitas por territorio (una sola consulta cubierta por el indice).
        $condV = 'v.`campana_id` = ?';
        $bindV = [$campanaId];

        if ($f['desde'] !== '') {
            $condV .= ' AND v.`fecha` >= ?';
            $bindV[] = $f['desde'];
        }

        if ($f['hasta'] !== '') {
            $condV .= ' AND v.`fecha` <= ?';
            $bindV[] = $f['hasta'];
        }

        $agregado = [];

        // Tres consultas baratas, cada una cubierta por el indice del tablero, en vez de una con varios COUNT(DISTINCT)
        // (que con 100.000 visitas es ~4 veces mas lenta).
        foreach ($db->select(
            'SELECT v.`territorio_id`, COUNT(*) AS visitas,'
            . " SUM(v.`resultado` = 'contactado') AS contactados, SUM(v.`resultado` = 'ausente') AS ausentes,"
            . " SUM(v.`resultado` = 'rechazo') AS rechazos, SUM(v.`resultado` = 'volver') AS volver,"
            . " SUM(v.`resultado` = 'direccion_invalida') AS invalidas, SUM(v.`ficha_creada`) AS fichas"
            . " FROM `visitas_puerta` v WHERE {$condV} GROUP BY v.`territorio_id`",
            $bindV
        ) as $fila) {
            $agregado[(int) $fila['territorio_id']] = $fila;
        }

        foreach ($db->select(
            "SELECT v.`territorio_id`, COUNT(DISTINCT v.`direccion_clave`) AS viviendas FROM `visitas_puerta` v WHERE {$condV} AND v.`resultado` <> 'direccion_invalida' GROUP BY v.`territorio_id`",
            $bindV
        ) as $fila) {
            $agregado[(int) $fila['territorio_id']]['viviendas'] = $fila['viviendas'];
        }

        // Dias con actividad por territorio (y de ahi, por equipo y en total): una fila por territorio y dia.
        $equipoDe = [];

        foreach ($territorios as $t) {
            $equipoDe[(int) $t['id']] = $t['equipo_id'] === null ? 0 : (int) $t['equipo_id'];
        }

        $diasTerritorio = [];
        $diasEquipo = [];
        $diasTotal = [];

        foreach ($db->select(
            "SELECT v.`territorio_id`, v.`fecha` FROM `visitas_puerta` v WHERE {$condV} GROUP BY v.`territorio_id`, v.`fecha`",
            $bindV
        ) as $fila) {
            $id = (int) $fila['territorio_id'];

            if (!isset($equipoDe[$id])) {
                continue;
            }

            $dia = (string) $fila['fecha'];
            $diasTerritorio[$id] = ($diasTerritorio[$id] ?? 0) + 1;
            $diasEquipo[$equipoDe[$id]][$dia] = true;
            $diasTotal[$dia] = true;
            $agregado[$id]['ultima'] = max((string) ($agregado[$id]['ultima'] ?? ''), $dia);
        }

        $porTerritorio = [];
        $porEquipo = [];
        $totales = $this->vacio();
        $idsFiltrados = [];

        foreach ($territorios as $t) {
            $id = (int) $t['id'];
            $idsFiltrados[] = $id;
            $a = $agregado[$id] ?? [];
            $est = (int) $t['viviendas_estimadas'];
            $fila = [
                'territorio_id' => $id,
                'nombre' => (string) $t['nombre'],
                'barrio' => $t['barrio'],
                'municipio' => $t['municipio'],
                'estado' => (string) $t['estado'],
                'equipo_id' => $t['equipo_id'] === null ? null : (int) $t['equipo_id'],
                'equipo' => $t['equipo'] ?? null,
                'viviendas_estimadas' => $est,
                'visitas' => (int) ($a['visitas'] ?? 0),
                'viviendas_visitadas' => (int) ($a['viviendas'] ?? 0),
                'contactados' => (int) ($a['contactados'] ?? 0),
                'ausentes' => (int) ($a['ausentes'] ?? 0),
                'rechazos' => (int) ($a['rechazos'] ?? 0),
                'volver' => (int) ($a['volver'] ?? 0),
                'invalidas' => (int) ($a['invalidas'] ?? 0),
                'fichas_nuevas' => (int) ($a['fichas'] ?? 0),
                'dias_con_visitas' => $diasTerritorio[$id] ?? 0,
                'ultima_visita' => ($a['ultima'] ?? '') === '' ? null : $a['ultima'],
            ];
            $fila['cobertura_pct'] = $this->cobertura($fila['viviendas_visitadas'], $est);
            $fila['ritmo_por_dia'] = $fila['dias_con_visitas'] > 0 ? round($fila['visitas'] / $fila['dias_con_visitas'], 1) : 0.0;
            $porTerritorio[] = $fila;

            $clave = $fila['equipo_id'] ?? 0;
            $porEquipo[$clave] ??= ['equipo_id' => $clave, 'equipo' => $fila['equipo'] ?? 'Sin equipo'] + $this->vacio() + ['territorios' => 0];
            $this->sumar($porEquipo[$clave], $fila);
            ++$porEquipo[$clave]['territorios'];
            $this->sumar($totales, $fila);
        }

        // Dias distintos con actividad de cada equipo y del total (no se pueden sumar los de cada territorio).
        $totales['dias_con_visitas'] = count($diasTotal);

        foreach ($porEquipo as &$e) {
            $e['dias_con_visitas'] = count($diasEquipo[(int) $e['equipo_id']] ?? []);
            $this->cerrar($e);
        }

        unset($e);
        $this->cerrar($totales);
        $totales['territorios'] = count($porTerritorio);

        uasort($porEquipo, static fn (array $a, array $b): int => [$a['equipo_id'] === 0 ? 1 : 0, $a['equipo']] <=> [$b['equipo_id'] === 0 ? 1 : 0, $b['equipo']]);

        return [
            'filtros' => $f,
            'totales' => $totales,
            'por_territorio' => $porTerritorio,
            'por_equipo' => array_values($porEquipo),
            'ritmo_diario' => $this->ritmoDiario($campanaId, $f, $idsFiltrados),
            'generado' => Dates::nowString(),
        ];
    }

    /**
     * Serie por dia (visitas, contactados, fichas) del periodo: los ultimos 14 dias si no se pide uno.
     *
     * @param array{equipo_id: int, municipio_id: int, estado: string, desde: string, hasta: string} $f
     * @param list<int> $ids territorios del filtro
     * @return list<array{fecha: string, visitas: int, contactados: int, fichas_nuevas: int}>
     */
    private function ritmoDiario(int $campanaId, array $f, array $ids): array
    {
        $hasta = $f['hasta'] !== '' ? $f['hasta'] : Dates::today();
        $desde = $f['desde'] !== '' ? $f['desde'] : (new DateTimeImmutable($hasta))->modify('-' . (self::DIAS_RITMO - 1) . ' days')->format('Y-m-d');

        // Tope de 120 dias para que la serie siga siendo legible y barata.
        $tope = (new DateTimeImmutable($hasta))->modify('-119 days')->format('Y-m-d');
        $desde = max($desde, $tope);

        // FORCE INDEX: sin la pista el optimizador elige el indice por usuario y la serie tarda 4 veces mas (medido con 100.000 visitas).
        $sql = 'SELECT v.`fecha`, COUNT(*) AS visitas, SUM(v.`resultado` = \'contactado\') AS contactados, SUM(v.`ficha_creada`) AS fichas'
            . ' FROM `visitas_puerta` v FORCE INDEX (`visitas_puerta_dia_index`) WHERE v.`campana_id` = ? AND v.`fecha` BETWEEN ? AND ?';
        $bind = [$campanaId, $desde, $hasta];

        $filtradoPorTerritorio = $f['equipo_id'] > 0 || $f['municipio_id'] > 0 || $f['estado'] !== '';

        if ($filtradoPorTerritorio) {
            if ($ids === []) {
                return $this->rellenar($desde, $hasta, []);
            }

            $sql .= ' AND v.`territorio_id` IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $bind = array_merge($bind, $ids);
        }

        $dias = [];

        foreach (Database::connection()->select($sql . ' GROUP BY v.`fecha`', $bind) as $fila) {
            $dias[(string) $fila['fecha']] = [
                'visitas' => (int) $fila['visitas'],
                'contactados' => (int) $fila['contactados'],
                'fichas_nuevas' => (int) $fila['fichas'],
            ];
        }

        return $this->rellenar($desde, $hasta, $dias);
    }

    /**
     * @param array<string, array{visitas: int, contactados: int, fichas_nuevas: int}> $dias
     * @return list<array{fecha: string, visitas: int, contactados: int, fichas_nuevas: int}>
     */
    private function rellenar(string $desde, string $hasta, array $dias): array
    {
        $serie = [];

        for ($d = new DateTimeImmutable($desde), $fin = new DateTimeImmutable($hasta); $d <= $fin; $d = $d->modify('+1 day')) {
            $clave = $d->format('Y-m-d');
            $serie[] = ['fecha' => $clave] + ($dias[$clave] ?? ['visitas' => 0, 'contactados' => 0, 'fichas_nuevas' => 0]);
        }

        return $serie;
    }

    /** @return array<string, int|float|null> */
    private function vacio(): array
    {
        return [
            'viviendas_estimadas' => 0, 'visitas' => 0, 'viviendas_visitadas' => 0, 'contactados' => 0, 'ausentes' => 0,
            'rechazos' => 0, 'volver' => 0, 'invalidas' => 0, 'fichas_nuevas' => 0, 'dias_con_visitas' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $destino
     * @param array<string, mixed> $fila
     */
    private function sumar(array &$destino, array $fila): void
    {
        foreach (['viviendas_estimadas', 'visitas', 'viviendas_visitadas', 'contactados', 'ausentes', 'rechazos', 'volver', 'invalidas', 'fichas_nuevas'] as $c) {
            $destino[$c] = (int) $destino[$c] + (int) $fila[$c];
        }

    }

    /** @param array<string, mixed> $r */
    private function cerrar(array &$r): void
    {
        $r['cobertura_pct'] = $this->cobertura((int) $r['viviendas_visitadas'], (int) $r['viviendas_estimadas']);
        $r['ritmo_por_dia'] = (int) $r['dias_con_visitas'] > 0 ? round((int) $r['visitas'] / (int) $r['dias_con_visitas'], 1) : 0.0;
    }

    private function cobertura(int $visitadas, int $estimadas): ?float
    {
        return $estimadas > 0 ? round(min(100.0, $visitadas * 100 / $estimadas), 1) : null;
    }

    // -----------------------------------------------------------------
    // Exportacion
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $filtros */
    public function exportarCsv(int $campanaId, array $filtros, ?int $actorId = null): string
    {
        $r = $this->resumen($campanaId, $filtros, 0);

        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, [
            'Territorio', 'Barrio o vereda', 'Municipio', 'Equipo', 'Estado', 'Viviendas estimadas', 'Visitas', 'Viviendas visitadas',
            'Cobertura (%)', 'Contactados', 'Ausentes', 'Rechazos', 'Volver', 'Direcciones invalidas', 'Fichas nuevas con consentimiento',
            'Dias con visitas', 'Visitas por dia', 'Ultima visita',
        ]);

        $fila = static fn (array $t): array => [
            $t['nombre'] ?? 'TOTAL', $t['barrio'] ?? '', $t['municipio'] ?? '', $t['equipo'] ?? '',
            isset($t['estado']) ? (BrigadasSupport::ESTADOS_TERRITORIO[$t['estado']] ?? $t['estado']) : '',
            $t['viviendas_estimadas'], $t['visitas'], $t['viviendas_visitadas'],
            $t['cobertura_pct'] === null ? '' : number_format((float) $t['cobertura_pct'], 1, ',', ''),
            $t['contactados'], $t['ausentes'], $t['rechazos'], $t['volver'], $t['invalidas'], $t['fichas_nuevas'],
            $t['dias_con_visitas'], number_format((float) $t['ritmo_por_dia'], 1, ',', ''), $t['ultima_visita'] ?? '',
        ];

        foreach ($r['por_territorio'] as $t) {
            fputcsv($salida, ExportSeguro::fila($fila($t)));
        }

        fputcsv($salida, ExportSeguro::fila($fila($r['totales'])));

        fputcsv($salida, []);
        fputcsv($salida, ['Por equipo']);
        fputcsv($salida, ['Equipo', 'Territorios', 'Viviendas estimadas', 'Visitas', 'Viviendas visitadas', 'Cobertura (%)', 'Contactados', 'Ausentes', 'Rechazos', 'Fichas nuevas con consentimiento']);

        foreach ($r['por_equipo'] as $e) {
            fputcsv($salida, ExportSeguro::fila([
                $e['equipo'], $e['territorios'], $e['viviendas_estimadas'], $e['visitas'], $e['viviendas_visitadas'],
                $e['cobertura_pct'] === null ? '' : number_format((float) $e['cobertura_pct'], 1, ',', ''),
                $e['contactados'], $e['ausentes'], $e['rechazos'], $e['fichas_nuevas'],
            ]));
        }

        fputcsv($salida, []);
        fputcsv($salida, ['Ritmo por dia']);
        fputcsv($salida, ['Fecha', 'Visitas', 'Contactados', 'Fichas nuevas con consentimiento']);

        foreach ($r['ritmo_diario'] as $d) {
            fputcsv($salida, [$d['fecha'], $d['visitas'], $d['contactados'], $d['fichas_nuevas']]);
        }

        rewind($salida);
        $csv = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('brigadas.exportar_avance', 'territorio_brigada', null, [
            'campana_id' => $campanaId,
            'territorios' => count($r['por_territorio']),
        ]);

        return $csv;
    }
}
