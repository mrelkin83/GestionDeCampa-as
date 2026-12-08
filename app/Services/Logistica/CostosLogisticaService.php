<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Services\Auditoria;
use App\Support\ExportSeguro;

/**
 * Resumen de costos de la logistica por fecha, vehiculo, ruta o puesto.
 *
 * Componentes:
 *  - combustible: cargas no rechazadas.
 *  - reembolsos: reembolsos de movilizacion no rechazados.
 *  - alquiler: costo_dia de cada vehiculo ALQUILADO que tiene alguna ruta no cancelada ese dia, contado una vez por
 *    vehiculo y dia y atribuido a su primera ruta del dia. Si ese dia ya hay un reembolso "alquiler por dia" del mismo
 *    vehiculo (no rechazado), no se cuenta el costo_dia para no duplicar.
 *  - refrigerios: entregas entregadas (cantidad entregada x valor unitario) con costo no rechazado.
 *
 * transporte = combustible + reembolsos + alquiler. Costo por pasajero = transporte / pasajeros de los viajes
 * registrados (los refrigerios no entran: son del equipo, no del traslado).
 * Todo en pesos colombianos; las sumas se hacen en centavos enteros para que las cifras sean exactas.
 */
final class CostosLogisticaService
{
    public const AGRUPACIONES = ['fecha', 'vehiculo', 'ruta', 'puesto'];

    public function __construct(
        private readonly CargaCombustibleService $cargas = new CargaCombustibleService(),
        private readonly ReembolsoMovilizacionService $reembolsos = new ReembolsoMovilizacionService(),
        private readonly RefrigerioService $refrigerios = new RefrigerioService(),
    ) {
    }

    /**
     * @param array<string, mixed> $filtros desde, hasta, vehiculo_id, ruta_id, puesto_id, agrupar
     * @return array<string, mixed>
     */
    public function filtros(array $filtros): array
    {
        $fecha = static fn (mixed $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) === 1 ? (string) $v : '';
        $agrupar = (string) ($filtros['agrupar'] ?? 'fecha');

        return [
            'desde' => $fecha($filtros['desde'] ?? ''),
            'hasta' => $fecha($filtros['hasta'] ?? ''),
            'vehiculo_id' => max(0, (int) ($filtros['vehiculo_id'] ?? 0)),
            'ruta_id' => max(0, (int) ($filtros['ruta_id'] ?? 0)),
            'puesto_id' => max(0, (int) ($filtros['puesto_id'] ?? 0)),
            'agrupar' => in_array($agrupar, self::AGRUPACIONES, true) ? $agrupar : 'fecha',
        ];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{filtros: array<string, mixed>, totales: array<string, mixed>, grupos: list<array<string, mixed>>}
     */
    public function resumen(int $campanaId, array $filtros): array
    {
        $f = $this->filtros($filtros);

        // Los costos reflejan lo que paso en Gastos (pagado, rechazado) antes de sumar.
        $this->cargas->sincronizar($campanaId);
        $this->reembolsos->sincronizar($campanaId);
        $this->refrigerios->sincronizar($campanaId);

        $db = Database::connection();
        $lineas = [];

        $fechaSql = static function (string $campo) use ($f): array {
            $donde = '';
            $bind = [];

            if ($f['desde'] !== '') {
                $donde .= " AND {$campo} >= ?";
                $bind[] = $f['desde'];
            }

            if ($f['hasta'] !== '') {
                $donde .= " AND {$campo} <= ?";
                $bind[] = $f['hasta'];
            }

            return [$donde, $bind];
        };

        // Combustible
        [$w, $b] = $fechaSql('c.fecha');

        foreach ($db->select(
            "SELECT c.fecha, c.vehiculo_id, c.ruta_id, r.puesto_votacion_id AS puesto_id, c.valor, c.estado
             FROM `cargas_combustible` c LEFT JOIN `rutas_transporte` r ON r.id = c.ruta_id
             WHERE c.campana_id = ? AND c.estado <> 'rechazada'{$w}",
            [$campanaId, ...$b]
        ) as $fila) {
            $lineas[] = $this->linea('combustible', $fila, (string) $fila['estado']);
        }

        // Reembolsos
        [$w, $b] = $fechaSql('m.fecha');

        foreach ($db->select(
            "SELECT m.fecha, m.vehiculo_id, m.ruta_id, r.puesto_votacion_id AS puesto_id, m.valor, m.estado
             FROM `reembolsos_movilizacion` m LEFT JOIN `rutas_transporte` r ON r.id = m.ruta_id
             WHERE m.campana_id = ? AND m.estado <> 'rechazada'{$w}",
            [$campanaId, ...$b]
        ) as $fila) {
            $lineas[] = $this->linea('reembolsos', $fila, (string) $fila['estado']);
        }

        // Alquiler de vehiculos por dia (una vez por vehiculo y dia)
        [$w, $b] = $fechaSql('r.fecha');

        foreach ($db->select(
            "SELECT r.fecha, r.vehiculo_id, MIN(r.id) AS ruta_id, v.costo_dia AS valor
             FROM `rutas_transporte` r JOIN `vehiculos` v ON v.id = r.vehiculo_id
             WHERE r.campana_id = ? AND r.estado <> 'cancelada' AND v.tenencia = 'alquilado' AND v.costo_dia IS NOT NULL AND v.costo_dia > 0{$w}
               AND NOT EXISTS (SELECT 1 FROM `reembolsos_movilizacion` m
                    WHERE m.campana_id = r.campana_id AND m.vehiculo_id = r.vehiculo_id AND m.fecha = r.fecha
                      AND m.concepto = 'alquiler_dia' AND m.estado <> 'rechazada')
             GROUP BY r.fecha, r.vehiculo_id, v.costo_dia",
            [$campanaId, ...$b]
        ) as $fila) {
            $puesto = $db->selectOne('SELECT `puesto_votacion_id` FROM `rutas_transporte` WHERE `id` = ?', [(int) $fila['ruta_id']]);
            $fila['puesto_id'] = $puesto['puesto_votacion_id'] ?? null;
            $lineas[] = $this->linea('alquiler', $fila, 'estimado');
        }

        // Refrigerios entregados
        [$w, $b] = $fechaSql('e.fecha');

        foreach ($db->select(
            "SELECT e.fecha, e.puesto_votacion_id AS puesto_id, (e.cantidad_entregada * e.valor_unitario) AS valor, e.costo_estado AS estado
             FROM `entregas_refrigerio` e
             WHERE e.campana_id = ? AND e.estado = 'entregada' AND e.costo_estado <> 'rechazada'
               AND e.cantidad_entregada IS NOT NULL AND e.valor_unitario IS NOT NULL{$w}",
            [$campanaId, ...$b]
        ) as $fila) {
            $fila['vehiculo_id'] = null;
            $fila['ruta_id'] = null;
            $lineas[] = $this->linea('refrigerios', $fila, (string) $fila['estado']);
        }

        // Pasajeros movidos por ruta
        [$w, $b] = $fechaSql('r.fecha');

        foreach ($db->select(
            "SELECT r.fecha, r.vehiculo_id, r.id AS ruta_id, r.puesto_votacion_id AS puesto_id, COALESCE(SUM(vt.pasajeros), 0) AS pasajeros
             FROM `rutas_transporte` r LEFT JOIN `viajes_transporte` vt ON vt.ruta_id = r.id
             WHERE r.campana_id = ? AND r.estado <> 'cancelada'{$w}
             GROUP BY r.id, r.fecha, r.vehiculo_id, r.puesto_votacion_id",
            [$campanaId, ...$b]
        ) as $fila) {
            $lineas[] = ['tipo' => 'pasajeros', 'fecha' => substr((string) $fila['fecha'], 0, 10), 'vehiculo_id' => (int) $fila['vehiculo_id'],
                'ruta_id' => (int) $fila['ruta_id'], 'puesto_id' => $fila['puesto_id'] === null ? null : (int) $fila['puesto_id'],
                'centavos' => 0, 'pasajeros' => (int) $fila['pasajeros'], 'estado' => ''];
        }

        $lineas = array_values(array_filter($lineas, fn (array $l): bool => $this->pasaFiltro($l, $f)));

        return [
            'filtros' => $f,
            'totales' => $this->totales($lineas),
            'grupos' => $this->grupos($campanaId, $lineas, $f['agrupar']),
        ];
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function linea(string $tipo, array $fila, string $estado): array
    {
        return [
            'tipo' => $tipo,
            'fecha' => substr((string) $fila['fecha'], 0, 10),
            'vehiculo_id' => $fila['vehiculo_id'] === null ? null : (int) $fila['vehiculo_id'],
            'ruta_id' => $fila['ruta_id'] === null ? null : (int) $fila['ruta_id'],
            'puesto_id' => ($fila['puesto_id'] ?? null) === null ? null : (int) $fila['puesto_id'],
            'centavos' => (int) round((float) $fila['valor'] * 100),
            'pasajeros' => 0,
            'estado' => $estado,
        ];
    }

    /**
     * @param array<string, mixed> $l
     * @param array<string, mixed> $f
     */
    private function pasaFiltro(array $l, array $f): bool
    {
        foreach (['vehiculo_id', 'ruta_id', 'puesto_id'] as $campo) {
            if ($f[$campo] > 0 && $l[$campo] !== $f[$campo]) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $lineas
     * @return array<string, mixed>
     */
    private function totales(array $lineas): array
    {
        $c = ['combustible' => 0, 'reembolsos' => 0, 'alquiler' => 0, 'refrigerios' => 0];
        $pasajeros = 0;
        $enGastos = 0;
        $pendiente = 0;

        foreach ($lineas as $l) {
            if ($l['tipo'] === 'pasajeros') {
                $pasajeros += $l['pasajeros'];

                continue;
            }

            $c[$l['tipo']] += $l['centavos'];

            if (in_array($l['estado'], ['aprobada', 'reembolsada'], true)) {
                $enGastos += $l['centavos'];
            } elseif ($l['estado'] === 'registrada') {
                $pendiente += $l['centavos'];
            }
        }

        $transporte = $c['combustible'] + $c['reembolsos'] + $c['alquiler'];

        return [
            'combustible' => $c['combustible'] / 100,
            'reembolsos' => $c['reembolsos'] / 100,
            'alquiler' => $c['alquiler'] / 100,
            'refrigerios' => $c['refrigerios'] / 100,
            'transporte' => $transporte / 100,
            'total' => ($transporte + $c['refrigerios']) / 100,
            'pasajeros' => $pasajeros,
            'costo_por_pasajero' => $pasajeros > 0 ? round($transporte / 100 / $pasajeros, 2) : null,
            'en_gastos' => $enGastos / 100,
            'pendiente_aprobacion' => $pendiente / 100,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lineas
     * @return list<array<string, mixed>>
     */
    private function grupos(int $campanaId, array $lineas, string $agrupar): array
    {
        $campo = ['fecha' => 'fecha', 'vehiculo' => 'vehiculo_id', 'ruta' => 'ruta_id', 'puesto' => 'puesto_id'][$agrupar];
        $porClave = [];

        foreach ($lineas as $l) {
            $porClave[(string) ($l[$campo] ?? '')][] = $l;
        }

        $etiquetas = $this->etiquetas($campanaId, $agrupar, array_keys($porClave));
        $sinClave = ['fecha' => 'Sin fecha', 'vehiculo' => 'Sin vehiculo', 'ruta' => 'Sin ruta', 'puesto' => 'Sin puesto'][$agrupar];
        $grupos = [];

        foreach ($porClave as $clave => $grupo) {
            $t = $this->totales($grupo);

            if ($t['total'] == 0 && $t['pasajeros'] === 0) {
                continue;
            }

            $grupos[] = ['clave' => $clave, 'etiqueta' => $clave === '' ? $sinClave : ($etiquetas[$clave] ?? $clave)] + $t;
        }

        usort($grupos, static fn (array $a, array $b): int => $agrupar === 'fecha'
            ? strcmp((string) $a['clave'], (string) $b['clave'])
            : [$b['total'], (string) $a['etiqueta']] <=> [$a['total'], (string) $b['etiqueta']]);

        return $grupos;
    }

    /**
     * @param list<string|int> $claves
     * @return array<string, string>
     */
    private function etiquetas(int $campanaId, string $agrupar, array $claves): array
    {
        $ids = array_values(array_filter(array_map('intval', $claves), static fn (int $i): bool => $i > 0));

        if ($agrupar === 'fecha' || $ids === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($ids), '?'));
        [$sql, $bind] = match ($agrupar) {
            'vehiculo' => ["SELECT id, placa AS etiqueta FROM `vehiculos` WHERE campana_id = ? AND id IN ({$marcas})", [$campanaId, ...$ids]],
            'ruta' => ["SELECT id, nombre AS etiqueta FROM `rutas_transporte` WHERE campana_id = ? AND id IN ({$marcas})", [$campanaId, ...$ids]],
            default => ["SELECT id, nombre AS etiqueta FROM `puestos_votacion` WHERE id IN ({$marcas})", $ids],
        };

        $mapa = [];

        foreach (Database::connection()->select($sql, $bind) as $fila) {
            $mapa[(string) $fila['id']] = (string) $fila['etiqueta'];
        }

        return $mapa;
    }

    /**
     * Costo acumulado de un vehiculo o de una ruta (para sus fichas): combustible + reembolsos no rechazados.
     *
     * @return array{combustible: float, reembolsos: float, total: float}
     */
    public function acumulado(int $campanaId, string $campo, int $id): array
    {
        if (!in_array($campo, ['vehiculo_id', 'ruta_id'], true)) {
            return ['combustible' => 0.0, 'reembolsos' => 0.0, 'total' => 0.0];
        }

        $db = Database::connection();
        $c = (float) ($db->selectOne("SELECT COALESCE(SUM(valor), 0) AS t FROM `cargas_combustible` WHERE campana_id = ? AND {$campo} = ? AND estado <> 'rechazada'", [$campanaId, $id])['t'] ?? 0);
        $r = (float) ($db->selectOne("SELECT COALESCE(SUM(valor), 0) AS t FROM `reembolsos_movilizacion` WHERE campana_id = ? AND {$campo} = ? AND estado <> 'rechazada'", [$campanaId, $id])['t'] ?? 0);

        return ['combustible' => $c, 'reembolsos' => $r, 'total' => round($c + $r, 2)];
    }

    /**
     * CSV del resumen (una fila por grupo y una de totales).
     *
     * @param array<string, mixed> $filtros
     */
    public function exportarCsv(int $campanaId, array $filtros, ?int $userId = null): string
    {
        $r = $this->resumen($campanaId, $filtros);
        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, [ucfirst((string) $r['filtros']['agrupar']), 'Combustible', 'Reembolsos', 'Alquiler', 'Refrigerios', 'Total', 'Pasajeros', 'Costo por pasajero']);

        $fila = static fn (string $etiqueta, array $t): array => ExportSeguro::fila([
            $etiqueta, $t['combustible'], $t['reembolsos'], $t['alquiler'], $t['refrigerios'], $t['total'], $t['pasajeros'],
            $t['costo_por_pasajero'] ?? '',
        ]);

        foreach ($r['grupos'] as $g) {
            fputcsv($salida, $fila((string) $g['etiqueta'], $g));
        }

        fputcsv($salida, $fila('TOTAL', $r['totales']));
        rewind($salida);
        $csv = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('logistica.costos.exportar', 'costos_logistica', null, ['campana_id' => $campanaId, 'filtros' => $r['filtros']]);

        return $csv;
    }
}
