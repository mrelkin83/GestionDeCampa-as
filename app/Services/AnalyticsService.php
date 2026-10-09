<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use DateTimeImmutable;

/**
 * Analitica de campana.
 *
 * Cinco vistas -general, votantes, financiero, comunicacion y eventos-
 * sobre un rango de fechas, con sus series mensuales y sus comparativas
 * contra el periodo anterior de la misma duracion.
 *
 * Va casi toda en SQL directo: son consultas de agregacion con
 * agrupaciones y sumas condicionales, que leidas como SQL se entienden
 * mejor que encadenadas sobre el constructor de consultas.
 */
final class AnalyticsService
{
    /** Meses que cubre el rango por omision. */
    private const MESES_POR_OMISION = 3;

    /** Importe que cuenta en una donacion: la especie va en su propia columna. */
    private const IMPORTE_DONACION = 'COALESCE(`valor_estimado_especie`, `monto`)';

    /**
     * Estados de gasto que representan dinero ya comprometido.
     *
     * Es a proposito mas amplio que el tope legal, que solo mira
     * 'aprobado': aqui interesa lo realmente gastado, sin importar si ya
     * se registro el pago o el reporte al CNE.
     */
    private const GASTOS_COMPROMETIDOS = ['aprobado', 'pagado', 'reportado_cne'];

    /** @param array<string, mixed> $filtros */
    public function general(int $campanaId, array $filtros): array
    {
        $votantes = $this->votantes($campanaId, $filtros);
        $financiero = $this->financiero($campanaId, $filtros);
        $comunicacion = $this->comunicacion($campanaId, $filtros);
        $eventos = $this->eventos($campanaId, $filtros);

        return [
            'votantes' => $votantes,
            'financiero' => $financiero,
            'comunicacion' => $comunicacion,
            'eventos' => $eventos,
            'resumen_ejecutivo' => [
                'base_votantes' => $this->comparativa(
                    fn (string $d, string $h): float => (float) $this->contar(
                        'votantes',
                        'campana_id = ? AND created_at BETWEEN ? AND ?',
                        [$campanaId, $d, $h]
                    ),
                    $filtros
                ),
                'recaudacion' => $this->comparativa(
                    fn (string $d, string $h): float => $this->sumaDonaciones($campanaId, $d, $h),
                    $filtros
                ),
                'alcance_comunicacion' => $this->comparativa(
                    fn (string $d, string $h): float => (float) $this->contarMensajes($campanaId, $d, $h),
                    $filtros
                ),
                'participacion_eventos' => $this->comparativa(
                    fn (string $d, string $h): float => $this->tasaAsistenciaMedia($campanaId, $d, $h),
                    $filtros
                ),
            ],
        ];
    }

    /** @param array<string, mixed> $filtros */
    public function votantes(int $campanaId, array $filtros): array
    {
        [$desde, $hasta] = $this->rangoFechas($filtros);
        $db = Database::connection();

        $total = $this->contar('votantes', 'campana_id = ? AND created_at BETWEEN ? AND ?', [$campanaId, $desde, $hasta]);

        $inicioMes = Dates::now()->modify('first day of this month')->format('Y-m-d 00:00:00');
        $nuevosMesActual = $this->contar('votantes', 'campana_id = ? AND created_at >= ?', [$campanaId, $inicioMes]);

        $tasaCrecimiento = $this->comparativa(
            fn (string $d, string $h): float => (float) $this->contar(
                'votantes',
                'campana_id = ? AND created_at BETWEEN ? AND ?',
                [$campanaId, $d, $h]
            ),
            ['fecha_inicio' => Dates::now()->modify('first day of this month')->format('Y-m-d'), 'fecha_fin' => Dates::today()]
        );

        $porDepartamento = $db->select(
            'SELECT d.`nombre`, COUNT(*) AS total FROM `votantes` v'
            . ' INNER JOIN `municipios` m ON m.`id` = v.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = m.`departamento_id`'
            . ' WHERE v.`campana_id` = ? AND v.`created_at` BETWEEN ? AND ?'
            . ' GROUP BY d.`nombre` ORDER BY total DESC',
            [$campanaId, $desde, $hasta]
        );

        $porGenero = $db->select(
            'SELECT `genero`, COUNT(*) AS total FROM `votantes`'
            . ' WHERE `campana_id` = ? AND `created_at` BETWEEN ? AND ? AND `deleted_at` IS NULL'
            . ' GROUP BY `genero`',
            [$campanaId, $desde, $hasta]
        );

        $rangos = ['18-25' => [18, 25], '26-35' => [26, 35], '36-45' => [36, 45], '46-60' => [46, 60], '60+' => [61, 130]];
        $distribucionEdad = [];

        foreach ($rangos as $etiqueta => [$min, $max]) {
            $distribucionEdad[] = $this->item(
                $etiqueta,
                (float) $this->contar(
                    'votantes',
                    'campana_id = ? AND created_at BETWEEN ? AND ? AND edad BETWEEN ? AND ?',
                    [$campanaId, $desde, $hasta, $min, $max]
                ),
                (float) $total
            );
        }

        $segmentos = $db->select(
            'SELECT `id`, `nombre`, `total_votantes` FROM `segmentos`'
            // segmentos no lleva borrado logico: su borrado es real.
            . ' WHERE `campana_id` = ?'
            . ' ORDER BY `total_votantes` DESC LIMIT 8',
            [$campanaId]
        );

        $totalSegmentos = max($total, 1);
        $totalDepartamentos = array_sum(array_map(static fn (array $f): int => (int) $f['total'], $porDepartamento));

        return [
            'total_votantes' => $total,
            'nuevos_mes_actual' => $nuevosMesActual,
            'tasa_crecimiento' => $tasaCrecimiento,
            'distribucion_por_departamento' => array_map(
                fn (array $f): array => $this->item((string) $f['nombre'], (float) $f['total'], (float) $totalDepartamentos),
                $porDepartamento
            ),
            'distribucion_por_genero' => array_map(
                fn (array $f): array => $this->item($this->etiquetaGenero($f['genero']), (float) $f['total'], (float) $total),
                $porGenero
            ),
            'distribucion_por_rango_edad' => $distribucionEdad,
            'evolucion_mensual' => $this->serieMensual(
                fn (string $d, string $h): float => (float) $this->contar(
                    'votantes',
                    'campana_id = ? AND created_at BETWEEN ? AND ?',
                    [$campanaId, $d, $h]
                ),
                $desde,
                $hasta
            ),
            'segmentos_mas_grandes' => array_map(static fn (array $s): array => [
                'segmento_id' => (int) $s['id'],
                'nombre' => $s['nombre'],
                'total_votantes' => (int) $s['total_votantes'],
                'porcentaje' => round((int) $s['total_votantes'] / $totalSegmentos * 100, 1),
            ], $segmentos),
        ];
    }

    /** @param array<string, mixed> $filtros */
    public function financiero(int $campanaId, array $filtros): array
    {
        [$desde, $hasta] = $this->rangoFechas($filtros);
        $db = Database::connection();

        $totalIngresos = $this->sumaDonaciones($campanaId, $desde, $hasta);
        $totalEgresos = $this->sumaGastos($campanaId, $desde, $hasta);

        $ingresosPorMes = $this->serieMensual(
            fn (string $d, string $h): float => $this->sumaDonaciones($campanaId, $d, $h),
            $desde,
            $hasta
        );
        $egresosPorMes = $this->serieMensual(
            fn (string $d, string $h): float => $this->sumaGastos($campanaId, $d, $h),
            $desde,
            $hasta
        );

        $balanceAcumulado = [];
        $acumulado = 0.0;

        foreach ($ingresosPorMes as $i => $mes) {
            $acumulado += $mes['valor'] - ($egresosPorMes[$i]['valor'] ?? 0.0);
            $balanceAcumulado[] = ['fecha' => $mes['fecha'], 'valor' => round($acumulado, 2)];
        }

        // Ritmo de quema: media de los egresos de los ultimos tres meses de
        // la serie.
        $ultimos = array_slice($egresosPorMes, -3);
        $tasaQuemado = $ultimos === []
            ? 0.0
            : array_sum(array_column($ultimos, 'valor')) / count($ultimos);

        $balanceActual = $totalIngresos - $totalEgresos;

        $proyeccion = null;

        if ($tasaQuemado > 0 && $balanceActual > 0) {
            $meses = (int) ceil($balanceActual / $tasaQuemado);
            $proyeccion = Dates::now()->modify("+{$meses} months")->format('Y-m-d');
        }

        $estados = implode(', ', array_fill(0, count(self::GASTOS_COMPROMETIDOS), '?'));

        $donacionesPorTipo = $db->select(
            'SELECT `tipo`, SUM(' . self::IMPORTE_DONACION . ') AS total FROM `donaciones`'
            . " WHERE `campana_id` = ? AND `estado` = 'confirmada' AND `deleted_at` IS NULL"
            . ' AND `fecha_donacion` BETWEEN ? AND ? GROUP BY `tipo`',
            [$campanaId, $this->soloFecha($desde), $this->soloFecha($hasta)]
        );

        $gastosPorCategoria = $db->select(
            'SELECT `categoria`, SUM(`monto`) AS total FROM `gastos`'
            . " WHERE `campana_id` = ? AND `estado` IN ({$estados}) AND `deleted_at` IS NULL"
            . ' AND `fecha_gasto` BETWEEN ? AND ? GROUP BY `categoria` ORDER BY total DESC',
            [$campanaId, ...self::GASTOS_COMPROMETIDOS, $this->soloFecha($desde), $this->soloFecha($hasta)]
        );

        $topDonantes = $db->select(
            'SELECT `id`, `tipo`, `nombres`, `apellidos`, `razon_social`, `total_donado`, `numero_donaciones`'
            . ' FROM `donantes` WHERE `campana_id` = ? AND `total_donado` > 0 AND `deleted_at` IS NULL'
            . ' ORDER BY `total_donado` DESC LIMIT 10',
            [$campanaId]
        );

        $totalDonTipo = array_sum(array_map(static fn (array $f): float => (float) $f['total'], $donacionesPorTipo));
        $totalGastoCat = array_sum(array_map(static fn (array $f): float => (float) $f['total'], $gastosPorCategoria));

        return [
            'total_ingresos' => $totalIngresos,
            'total_egresos' => $totalEgresos,
            'balance_actual' => $balanceActual,
            'tasa_quemado' => round($tasaQuemado, 2),
            'proyeccion_agotamiento' => $proyeccion,
            'ingresos_por_mes' => $ingresosPorMes,
            'egresos_por_mes' => $egresosPorMes,
            'balance_acumulado' => $balanceAcumulado,
            'donaciones_por_tipo' => array_map(
                fn (array $f): array => $this->item(ucfirst((string) $f['tipo']), (float) $f['total'], $totalDonTipo),
                $donacionesPorTipo
            ),
            'gastos_por_categoria' => array_map(
                fn (array $f): array => $this->item(ucfirst((string) $f['categoria']), (float) $f['total'], $totalGastoCat),
                $gastosPorCategoria
            ),
            'top_donantes' => array_map(static fn (array $d): array => [
                'donante_id' => (int) $d['id'],
                'nombre' => $d['tipo'] === 'persona_juridica'
                    ? (string) $d['razon_social']
                    : trim(((string) $d['nombres']) . ' ' . ((string) $d['apellidos'])),
                'total_donado' => (float) $d['total_donado'],
                'numero_donaciones' => (int) $d['numero_donaciones'],
            ], $topDonantes),
            'gastos_pendientes_pago' => $this->contar('gastos', "campana_id = ? AND estado = 'aprobado'", [$campanaId]),
            'donaciones_por_confirmar' => $this->contar('donaciones', "campana_id = ? AND estado = 'pendiente'", [$campanaId]),
        ];
    }

    /** @param array<string, mixed> $filtros */
    public function comunicacion(int $campanaId, array $filtros): array
    {
        [$desde, $hasta] = $this->rangoFechas($filtros);
        $db = Database::connection();

        // Los mensajes cuelgan de su envio masivo; los individuales no
        // tienen envio, asi que la campana se resuelve por el votante. El
        // original solo contaba los primeros.
        $from = ' FROM `mensajes` me'
            . ' LEFT JOIN `campanas_comunicacion` cc ON cc.`id` = me.`campana_comunicacion_id`'
            . ' LEFT JOIN `votantes` vo ON vo.`id` = me.`votante_id`'
            . ' WHERE COALESCE(cc.`campana_id`, vo.`campana_id`) = ?'
            . ' AND me.`fecha_envio` BETWEEN ? AND ?';

        $bindings = [$campanaId, $desde, $hasta];

        $fila = $db->selectOne(
            'SELECT COUNT(*) AS total,'
            . ' COUNT(DISTINCT me.`destinatario`) AS unicos,'
            . ' SUM(CASE WHEN me.`fecha_entrega` IS NOT NULL THEN 1 ELSE 0 END) AS entregados,'
            . ' SUM(CASE WHEN me.`fecha_apertura` IS NOT NULL THEN 1 ELSE 0 END) AS abiertos'
            . $from,
            $bindings
        );

        $total = (int) ($fila['total'] ?? 0);
        $entregados = (int) ($fila['entregados'] ?? 0);
        $abiertos = (int) ($fila['abiertos'] ?? 0);

        $porCanal = $db->select('SELECT me.`canal`, COUNT(*) AS total' . $from . ' GROUP BY me.`canal`', $bindings);
        $totalCanal = array_sum(array_map(static fn (array $f): int => (int) $f['total'], $porCanal));

        return [
            'total_mensajes_enviados' => $total,
            'total_destinatarios_unicos' => (int) ($fila['unicos'] ?? 0),
            'tasa_entrega_promedio' => $total > 0 ? round($entregados / $total * 100, 1) : 0,
            'tasa_apertura_promedio' => $total > 0 ? round($abiertos / $total * 100, 1) : 0,
            'mensajes_por_canal' => array_map(
                fn (array $f): array => $this->item(ucfirst((string) $f['canal']), (float) $f['total'], (float) $totalCanal),
                $porCanal
            ),
            'mensajes_por_mes' => $this->serieMensual(
                fn (string $d, string $h): float => (float) $this->contarMensajes($campanaId, $d, $h),
                $desde,
                $hasta
            ),
            'campanas_activas' => $this->contar('campanas_comunicacion', "campana_id = ? AND estado = 'enviando'", [$campanaId]),
            'campanas_completadas' => $this->contar('campanas_comunicacion', "campana_id = ? AND estado = 'completada'", [$campanaId]),
            // Exige saber de que segmento salio cada mensaje, y el mensaje
            // no lo guarda. Se deja vacio en vez de inventar cifras.
            'rendimiento_por_segmento' => [],
        ];
    }

    /** @param array<string, mixed> $filtros */
    public function eventos(int $campanaId, array $filtros): array
    {
        [$desde, $hasta] = $this->rangoFechas($filtros);
        $db = Database::connection();

        $total = $this->contar('eventos', 'campana_id = ? AND fecha_inicio BETWEEN ? AND ?', [$campanaId, $desde, $hasta]);

        $porTipo = $db->select(
            'SELECT `tipo`, COUNT(*) AS total, AVG(`total_asistentes`) AS promedio FROM `eventos`'
            . ' WHERE `campana_id` = ? AND `fecha_inicio` BETWEEN ? AND ? AND `deleted_at` IS NULL'
            . ' GROUP BY `tipo`',
            [$campanaId, $desde, $hasta]
        );

        $mayorAsistencia = $db->select(
            'SELECT `id`, `nombre`, `fecha_inicio`, `total_asistentes`, `meta_asistentes` FROM `eventos`'
            . ' WHERE `campana_id` = ? AND `fecha_inicio` BETWEEN ? AND ? AND `deleted_at` IS NULL'
            . ' ORDER BY `total_asistentes` DESC LIMIT 10',
            [$campanaId, $desde, $hasta]
        );

        $totalTipo = array_sum(array_map(static fn (array $f): int => (int) $f['total'], $porTipo));

        return [
            'total_eventos' => $total,
            'eventos_proximos' => $this->contar('eventos', 'campana_id = ? AND fecha_inicio > ?', [$campanaId, Dates::toSql(Dates::now())]),
            'eventos_completados' => $this->contar(
                'eventos',
                "campana_id = ? AND fecha_inicio BETWEEN ? AND ? AND estado = 'finalizado'",
                [$campanaId, $desde, $hasta]
            ),
            'tasa_asistencia_promedio' => $this->tasaAsistenciaMedia($campanaId, $desde, $hasta),
            'eventos_por_tipo' => array_map(
                fn (array $f): array => $this->item(ucfirst((string) $f['tipo']), (float) $f['total'], (float) $totalTipo),
                $porTipo
            ),
            'eventos_por_mes' => $this->serieMensual(
                fn (string $d, string $h): float => (float) $this->contar(
                    'eventos',
                    'campana_id = ? AND fecha_inicio BETWEEN ? AND ?',
                    [$campanaId, $d, $h]
                ),
                $desde,
                $hasta
            ),
            'asistencia_promedio_por_tipo' => array_map(static fn (array $f): array => [
                'tipo' => $f['tipo'],
                'promedio_asistentes' => round((float) $f['promedio'], 1),
                'total_eventos' => (int) $f['total'],
            ], $porTipo),
            'eventos_mayor_asistencia' => array_map(static fn (array $e): array => [
                'evento_id' => (int) $e['id'],
                'nombre' => $e['nombre'],
                'fecha' => substr((string) $e['fecha_inicio'], 0, 10),
                'total_asistentes' => (int) $e['total_asistentes'],
                'tasa_asistencia' => (int) $e['meta_asistentes'] > 0
                    ? round((int) $e['total_asistentes'] / (int) $e['meta_asistentes'] * 100, 1)
                    : 0,
            ], $mayorAsistencia),
        ];
    }

    // -----------------------------------------------------------------
    // Piezas comunes
    // -----------------------------------------------------------------

    /**
     * Rango de la consulta. Sin fechas, los ultimos tres meses.
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: string}
     */
    public function rangoFechas(array $filtros): array
    {
        $hasta = isset($filtros['fecha_fin']) && $filtros['fecha_fin'] !== ''
            ? (Dates::parse((string) $filtros['fecha_fin']) ?? Dates::now())
            : Dates::now();

        $desde = isset($filtros['fecha_inicio']) && $filtros['fecha_inicio'] !== ''
            ? (Dates::parse((string) $filtros['fecha_inicio']) ?? $hasta)
            : $hasta->modify('-' . self::MESES_POR_OMISION . ' months');

        return [
            $desde->format('Y-m-d 00:00:00'),
            $hasta->format('Y-m-d 23:59:59'),
        ];
    }

    /**
     * Compara el calculo del rango contra el periodo inmediatamente
     * anterior de la misma duracion.
     *
     * @param callable(string, string): float $calcular
     * @param array<string, mixed> $filtros
     */
    public function comparativa(callable $calcular, array $filtros): array
    {
        [$desde, $hasta] = $this->rangoFechas($filtros);

        $inicio = new DateTimeImmutable($desde);
        $fin = new DateTimeImmutable($hasta);
        $dias = (int) $inicio->diff($fin)->days + 1;

        $anteriorDesde = $inicio->modify("-{$dias} days")->format('Y-m-d H:i:s');
        $anteriorHasta = $inicio->modify('-1 second')->format('Y-m-d H:i:s');

        $actual = (float) $calcular($desde, $hasta);
        $anterior = (float) $calcular($anteriorDesde, $anteriorHasta);
        $cambio = $actual - $anterior;

        return [
            'periodo_actual' => $actual,
            'periodo_anterior' => $anterior,
            'cambio_absoluto' => $cambio,
            'cambio_porcentual' => $anterior > 0
                ? round($cambio / $anterior * 100, 1)
                : ($actual > 0 ? 100.0 : 0.0),
            'tendencia' => $cambio > 0 ? 'subiendo' : ($cambio < 0 ? 'bajando' : 'estable'),
        ];
    }

    /**
     * Serie con un punto por mes del rango.
     *
     * @param callable(string, string): float $calcular
     * @return list<array{fecha: string, valor: float}>
     */
    public function serieMensual(callable $calcular, string $desde, string $hasta): array
    {
        $cursor = (new DateTimeImmutable($desde))->modify('first day of this month')->setTime(0, 0);
        $fin = (new DateTimeImmutable($hasta))->modify('first day of this month')->setTime(0, 0);
        $serie = [];

        while ($cursor <= $fin) {
            $serie[] = [
                'fecha' => $cursor->format('Y-m'),
                'valor' => (float) $calcular(
                    $cursor->format('Y-m-d 00:00:00'),
                    $cursor->modify('last day of this month')->format('Y-m-d 23:59:59')
                ),
            ];

            $cursor = $cursor->modify('+1 month');
        }

        return $serie;
    }

    /** @return array{nombre: string, valor: float, porcentaje: float} */
    private function item(string $nombre, float $valor, float $total): array
    {
        return [
            'nombre' => $nombre,
            'valor' => $valor,
            'porcentaje' => $total > 0 ? round($valor / $total * 100, 1) : 0,
        ];
    }

    private function etiquetaGenero(mixed $genero): string
    {
        return match ($genero) {
            'M' => 'Masculino',
            'F' => 'Femenino',
            default => 'Otro',
        };
    }

    /**
     * Cuenta filas de una tabla con borrado logico, anadiendo la condicion
     * de no borradas.
     *
     * @param list<mixed> $bindings
     */
    private function contar(string $tabla, string $condicion, array $bindings): int
    {
        $fila = Database::connection()->selectOne(
            "SELECT COUNT(*) AS total FROM `{$tabla}` WHERE {$condicion} AND `deleted_at` IS NULL",
            $bindings
        );

        return (int) ($fila['total'] ?? 0);
    }

    private function sumaDonaciones(int $campanaId, string $desde, string $hasta): float
    {
        $fila = Database::connection()->selectOne(
            'SELECT COALESCE(SUM(' . self::IMPORTE_DONACION . '), 0) AS total FROM `donaciones`'
            . " WHERE `campana_id` = ? AND `estado` = 'confirmada' AND `deleted_at` IS NULL"
            . ' AND `fecha_donacion` BETWEEN ? AND ?',
            [$campanaId, $this->soloFecha($desde), $this->soloFecha($hasta)]
        );

        return (float) ($fila['total'] ?? 0);
    }

    private function sumaGastos(int $campanaId, string $desde, string $hasta): float
    {
        $estados = implode(', ', array_fill(0, count(self::GASTOS_COMPROMETIDOS), '?'));

        $fila = Database::connection()->selectOne(
            'SELECT COALESCE(SUM(`monto`), 0) AS total FROM `gastos`'
            . " WHERE `campana_id` = ? AND `estado` IN ({$estados}) AND `deleted_at` IS NULL"
            . ' AND `fecha_gasto` BETWEEN ? AND ?',
            [$campanaId, ...self::GASTOS_COMPROMETIDOS, $this->soloFecha($desde), $this->soloFecha($hasta)]
        );

        return (float) ($fila['total'] ?? 0);
    }

    private function contarMensajes(int $campanaId, string $desde, string $hasta): int
    {
        $fila = Database::connection()->selectOne(
            'SELECT COUNT(*) AS total FROM `mensajes` me'
            . ' LEFT JOIN `campanas_comunicacion` cc ON cc.`id` = me.`campana_comunicacion_id`'
            . ' LEFT JOIN `votantes` vo ON vo.`id` = me.`votante_id`'
            . ' WHERE COALESCE(cc.`campana_id`, vo.`campana_id`) = ?'
            . ' AND me.`fecha_envio` BETWEEN ? AND ?',
            [$campanaId, $desde, $hasta]
        );

        return (int) ($fila['total'] ?? 0);
    }

    /**
     * Media de la tasa de asistencia de los eventos con meta.
     *
     * El original la calculaba con una conversion `::float` de PostgreSQL;
     * aqui la division va en SQL estandar y la media se promedia en PHP,
     * que es mas claro y no depende del motor.
     */
    private function tasaAsistenciaMedia(int $campanaId, string $desde, string $hasta): float
    {
        $filas = Database::connection()->select(
            'SELECT `total_asistentes`, `meta_asistentes` FROM `eventos`'
            . ' WHERE `campana_id` = ? AND `meta_asistentes` > 0 AND `deleted_at` IS NULL'
            . ' AND `fecha_inicio` BETWEEN ? AND ?',
            [$campanaId, $desde, $hasta]
        );

        if ($filas === []) {
            return 0.0;
        }

        $suma = 0.0;

        foreach ($filas as $fila) {
            $suma += (int) $fila['total_asistentes'] / (int) $fila['meta_asistentes'] * 100;
        }

        return round($suma / count($filas), 1);
    }

    /** Las columnas de tipo DATE se comparan solo por fecha. */
    private function soloFecha(string $fechaHora): string
    {
        return substr($fechaHora, 0, 10);
    }
}
