<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Cobertura de testigos por departamento, municipio y puesto (Fase C3) y
 * panel de llegadas del dia D (C4).
 *
 * Una mesa esta cubierta si tiene un testigo PRINCIPAL activo, ya sea porque
 * esa mesa se le asigno directamente o porque el puesto completo (mesa_id NULL)
 * es de un principal. Solo cuentan los testigos con vinculo activo en la
 * campana, igual que TestigoAsignacion::cubreMesa y misMesas.
 *
 * Eficiencia (unos 120.000 mesas y 13.000 puestos): una sola consulta
 * agregada por puesto con subconsultas correlacionadas que usan indices
 * (mesas por puesto; testigo_asignaciones_cobertura_index); el resto es
 * agrupar esa lista en el nivel pedido. Sin consultas por fila desde PHP.
 */
final class CoberturaService
{
    public const NIVELES = ['departamento', 'municipio', 'puesto'];

    /**
     * Cobertura de la campana.
     *
     * @param array<string, mixed> $filtros departamento_id, municipio_id, puesto_id,
     *                                      nivel (por omision depende del filtro), solo_pendientes (bool),
     *                                      orden ('nombre' o 'pendientes')
     * @return array{nivel: string, totales: array<string, int|float>, filas: list<array<string, mixed>>}
     */
    public function cobertura(int $campanaId, array $filtros = []): array
    {
        $nivel = $this->nivel($filtros);
        [$donde, $bind] = $this->filtrosTerritorio($filtros);

        // Cobertura por puesto con dos tablas derivadas agrupadas (mesas por puesto y
        // asignaciones por puesto) en vez de subconsultas correlacionadas por puesto: con
        // 13.000 puestos las correlacionadas tardaban 1,2-2 s; asi, una sola pasada.
        $porPuesto = 'SELECT p.`id` AS puesto_id, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto,'
            . ' mu.`id` AS municipio_id, mu.`nombre` AS municipio, d.`id` AS departamento_id, d.`nombre` AS departamento,'
            . ' COALESCE(mc.`total`, 0) AS total_mesas,'
            . ' COALESCE(ac.`completo`, 0) AS completo,'
            . ' COALESCE(ac.`directas`, 0) AS directas'
            . ' FROM `puestos_votacion` p'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id`'
            . ' LEFT JOIN (SELECT `puesto_votacion_id`, COUNT(*) AS total FROM `mesas` GROUP BY `puesto_votacion_id`) mc'
            . '   ON mc.`puesto_votacion_id` = p.`id`'
            . ' LEFT JOIN (SELECT a.`puesto_votacion_id`, MAX(a.`mesa_id` IS NULL) AS completo, COUNT(DISTINCT a.`mesa_id`) AS directas'
            . '   FROM `testigo_asignaciones` a'
            . '   INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . "   WHERE a.`campana_id` = ? AND a.`tipo` = 'principal' AND a.`is_active` = 1"
            . '   GROUP BY a.`puesto_votacion_id`) ac ON ac.`puesto_votacion_id` = p.`id`'
            . ($donde === [] ? '' : ' WHERE ' . implode(' AND ', $donde));

        $bindings = array_merge([$campanaId], $bind);

        $calculada = 'SELECT t.*,'
            . ' LEAST(t.`total_mesas`, t.`directas`) AS directas_n,'
            . ' CASE WHEN t.`completo` = 1 THEN t.`total_mesas` ELSE LEAST(t.`total_mesas`, t.`directas`) END AS cubiertas'
            . ' FROM (' . $porPuesto . ') t';

        // Las columnas descriptivas van tambien en el GROUP BY: con
        // ONLY_FULL_GROUP_BY MySQL no las deduce de la clave de una tabla derivada.
        [$grupo, $columnasGrupo] = match ($nivel) {
            'departamento' => ['c.`departamento_id`, c.`departamento`', 'c.`departamento_id` AS id, c.`departamento` AS nombre'],
            'municipio' => ['c.`municipio_id`, c.`municipio`, c.`departamento`', 'c.`municipio_id` AS id, c.`municipio` AS nombre, c.`departamento`'],
            default => [
                'c.`puesto_id`, c.`puesto`, c.`puesto_codigo`, c.`municipio`, c.`departamento`',
                'c.`puesto_id` AS id, c.`puesto` AS nombre, c.`puesto_codigo` AS codigo, c.`municipio`, c.`departamento`',
            ],
        };

        $orden = ($filtros['orden'] ?? 'nombre') === 'pendientes'
            ? '(SUM(c.`total_mesas`) - SUM(c.`cubiertas`)) DESC, nombre'
            : 'nombre';

        $sql = 'SELECT ' . $columnasGrupo . ','
            . ' COUNT(*) AS puestos,'
            . ' SUM(c.`total_mesas`) AS total_mesas,'
            . ' SUM(c.`directas_n`) AS directas,'
            . ' SUM(CASE WHEN c.`completo` = 1 THEN c.`total_mesas` - c.`directas_n` ELSE 0 END) AS por_puesto,'
            . ' SUM(c.`cubiertas`) AS cubiertas,'
            . ' SUM(CASE WHEN c.`total_mesas` > 0 AND c.`cubiertas` = 0 THEN 1 ELSE 0 END) AS puestos_sin_cobertura'
            . ' FROM (' . $calculada . ') c'
            . ' GROUP BY ' . $grupo
            . (!empty($filtros['solo_pendientes']) ? ' HAVING SUM(c.`total_mesas`) > SUM(c.`cubiertas`)' : '')
            . ' ORDER BY ' . $orden;

        $filas = [];
        $totales = ['puestos' => 0, 'total_mesas' => 0, 'cubiertas' => 0, 'directas' => 0, 'por_puesto' => 0, 'sin_cobertura' => 0];

        foreach (Database::connection()->select($sql, $bindings) as $f) {
            $fila = $this->darFormato($f);
            $filas[] = $fila;

            foreach (array_keys($totales) as $clave) {
                $totales[$clave] += $fila[$clave];
            }
        }

        $totales['porcentaje'] = $this->porcentaje($totales['cubiertas'], $totales['total_mesas']);

        return ['nivel' => $nivel, 'totales' => $totales, 'filas' => $filas];
    }

    /**
     * Panel de llegadas por puesto: testigos que llegaron, que faltan y que
     * registraron su llegada fuera del radio permitido. Cuenta un testigo por
     * puesto aunque tenga varias asignaciones en el.
     *
     * @param array<string, mixed> $filtros departamento_id, municipio_id, puesto_id,
     *                                      tipo (por omision principal), solo_pendientes (bool), limite
     * @return array{radio_m: int, totales: array<string, int>, puestos: list<array<string, mixed>>}
     */
    public function llegadas(int $campanaId, array $filtros = []): array
    {
        $radio = (int) Config::get('testigos.llegada_radio_m', 300);
        $tipo = in_array($filtros['tipo'] ?? 'principal', ['principal', 'suplente', 'remanente'], true)
            ? (string) ($filtros['tipo'] ?? 'principal')
            : 'principal';
        [$donde, $bind] = $this->filtrosTerritorio($filtros);

        $sql = 'SELECT p.`id` AS puesto_id, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto, mu.`nombre` AS municipio,'
            . ' COUNT(*) AS asignados,'
            . ' SUM(t.`llegada_at` IS NOT NULL AND (t.`distancia` IS NULL OR t.`distancia` <= ?)) AS llegaron,'
            . ' SUM(t.`llegada_at` IS NOT NULL AND t.`distancia` > ?) AS fuera_de_rango,'
            . ' SUM(t.`llegada_at` IS NULL) AS faltan,'
            . ' SUM(t.`llegada_at` IS NOT NULL AND t.`sin_gps` = 1) AS sin_gps'
            . ' FROM (SELECT a.`puesto_votacion_id`, a.`user_id`, MAX(a.`llegada_at`) AS llegada_at,'
            . ' MAX(a.`llegada_distancia_m`) AS distancia, MAX(a.`llegada_lat` IS NULL) AS sin_gps'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            // El territorio se filtra DENTRO de la derivada (antes se agrupaban todas las
            // asignaciones de la campana y se filtraba despues): con un departamento solo
            // se leen sus asignaciones.
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = a.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE a.`campana_id` = ? AND a.`is_active` = 1 AND a.`tipo` = ?'
            . ($donde === [] ? '' : ' AND ' . implode(' AND ', $donde))
            . ' GROUP BY a.`puesto_votacion_id`, a.`user_id`) t'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = t.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' GROUP BY p.`id`, p.`codigo`, p.`nombre`, mu.`nombre`'
            . (!empty($filtros['solo_pendientes']) ? ' HAVING faltan > 0 OR fuera_de_rango > 0' : '')
            . ' ORDER BY fuera_de_rango DESC, faltan DESC, p.`nombre`'
            . (isset($filtros['limite']) && (int) $filtros['limite'] > 0 ? ' LIMIT ' . (int) $filtros['limite'] : '');

        $totales = ['puestos' => 0, 'asignados' => 0, 'llegaron' => 0, 'fuera_de_rango' => 0, 'faltan' => 0, 'sin_gps' => 0];
        $puestos = [];

        foreach (Database::connection()->select($sql, array_merge([$radio, $radio, $campanaId, $tipo], $bind)) as $f) {
            $fila = [
                'puesto_id' => (int) $f['puesto_id'],
                'puesto_codigo' => $f['puesto_codigo'],
                'puesto' => $f['puesto'],
                'municipio' => $f['municipio'],
                'asignados' => (int) $f['asignados'],
                'llegaron' => (int) $f['llegaron'],
                'fuera_de_rango' => (int) $f['fuera_de_rango'],
                'faltan' => (int) $f['faltan'],
                'sin_gps' => (int) $f['sin_gps'],
            ];
            $puestos[] = $fila;
            ++$totales['puestos'];

            foreach (['asignados', 'llegaron', 'fuera_de_rango', 'faltan', 'sin_gps'] as $clave) {
                $totales[$clave] += $fila[$clave];
            }
        }

        return ['radio_m' => $radio, 'totales' => $totales, 'puestos' => $puestos];
    }

    /**
     * Estado de llegada de cada testigo de un puesto.
     *
     * @return list<array<string, mixed>>
     */
    public function llegadasDelPuesto(int $campanaId, int $puestoId, string $tipo = 'principal'): array
    {
        $radio = (int) Config::get('testigos.llegada_radio_m', 300);
        $filas = Database::connection()->select(
            'SELECT a.`user_id`, u.`first_name`, u.`last_name`, tp.`cedula`, tp.`telefono`,'
            . ' MAX(a.`llegada_at`) AS llegada_at, MAX(a.`llegada_distancia_m`) AS distancia'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' INNER JOIN `users` u ON u.`id` = a.`user_id`'
            . ' LEFT JOIN `testigo_perfiles` tp ON tp.`campana_id` = a.`campana_id` AND tp.`user_id` = a.`user_id`'
            . ' WHERE a.`campana_id` = ? AND a.`puesto_votacion_id` = ? AND a.`is_active` = 1 AND a.`tipo` = ?'
            . ' GROUP BY a.`user_id`, u.`first_name`, u.`last_name`, tp.`cedula`, tp.`telefono`'
            . ' ORDER BY u.`first_name`, u.`last_name`',
            [$campanaId, $puestoId, $tipo]
        );

        return array_map(static function (array $f) use ($radio): array {
            $distancia = $f['distancia'] === null ? null : (int) $f['distancia'];
            $estado = $f['llegada_at'] === null
                ? 'falta'
                : ($distancia !== null && $distancia > $radio ? 'fuera_de_rango' : 'llego');

            return [
                'user_id' => (int) $f['user_id'],
                'nombre' => trim($f['first_name'] . ' ' . $f['last_name']),
                'cedula' => $f['cedula'],
                'telefono' => $f['telefono'],
                'estado' => $estado,
                'llegada_at' => $f['llegada_at'],
                'distancia_m' => $distancia,
            ];
        }, $filas);
    }

    // -----------------------------------------------------------------

    /** @param array<string, mixed> $filtros */
    private function nivel(array $filtros): string
    {
        if (isset($filtros['nivel']) && in_array($filtros['nivel'], self::NIVELES, true)) {
            return (string) $filtros['nivel'];
        }

        if (!empty($filtros['puesto_id']) || !empty($filtros['municipio_id'])) {
            return 'puesto';
        }

        return !empty($filtros['departamento_id']) ? 'municipio' : 'departamento';
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{0: list<string>, 1: list<int>}
     */
    private function filtrosTerritorio(array $filtros): array
    {
        $donde = [];
        $bind = [];

        if (!empty($filtros['departamento_id'])) {
            $donde[] = 'mu.`departamento_id` = ?';
            $bind[] = (int) $filtros['departamento_id'];
        }

        if (!empty($filtros['municipio_id'])) {
            $donde[] = 'p.`municipio_id` = ?';
            $bind[] = (int) $filtros['municipio_id'];
        }

        if (!empty($filtros['puesto_id'])) {
            $donde[] = 'p.`id` = ?';
            $bind[] = (int) $filtros['puesto_id'];
        }

        return [$donde, $bind];
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private function darFormato(array $f): array
    {
        $total = (int) $f['total_mesas'];
        $cubiertas = (int) $f['cubiertas'];

        return array_filter([
            'id' => (int) $f['id'],
            'nombre' => $f['nombre'],
            'codigo' => $f['codigo'] ?? null,
            'municipio' => $f['municipio'] ?? null,
            'departamento' => $f['departamento'] ?? null,
            'puestos' => (int) $f['puestos'],
            'total_mesas' => $total,
            'cubiertas' => $cubiertas,
            'directas' => (int) $f['directas'],
            'por_puesto' => (int) $f['por_puesto'],
            'sin_cobertura' => $total - $cubiertas,
            'porcentaje' => $this->porcentaje($cubiertas, $total),
            'puestos_sin_cobertura' => (int) $f['puestos_sin_cobertura'],
        ], static fn (mixed $valor): bool => $valor !== null);
    }

    private function porcentaje(int $cubiertas, int $total): float
    {
        return $total === 0 ? 0.0 : round(100 * $cubiertas / $total, 1);
    }
}
