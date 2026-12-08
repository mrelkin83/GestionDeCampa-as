<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Models\CargaCombustible;
use App\Services\Auditoria;

/**
 * Cargas de combustible de los vehiculos de la movilizacion. Unidad: GALONES; valor en pesos colombianos.
 * Al aprobar una carga se crea un gasto pendiente de categoria "transporte" (ver CostoLogisticoService).
 */
final class CargaCombustibleService extends CostoLogisticoService
{
    protected function tabla(): string
    {
        return 'cargas_combustible';
    }

    protected function entidad(): string
    {
        return 'carga_combustible';
    }

    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'vehiculo_id' => 'required|integer',
            'conductor_id' => 'nullable|integer',
            'ruta_id' => 'nullable|integer',
            'fecha' => 'required|' . LogisticaSupport::REGLA_FECHA,
            'estacion' => 'required|string|max:150',
            'galones' => 'required|numeric|min:0.01|max:99999',
            'valor' => 'required|numeric|min:1|max:999999999999',
            'kilometraje' => 'nullable|integer|min:0|max:9999999',
            'numero_recibo' => 'nullable|string|max:60',
            'notas' => 'nullable|string|max:2000',
        ];
    }

    protected function gastoDe(array $fila): array
    {
        $vehiculo = Database::connection()->selectOne('SELECT `placa` FROM `vehiculos` WHERE `id` = ?', [(int) $fila['vehiculo_id']]);
        $placa = (string) ($vehiculo['placa'] ?? '');

        return [
            'categoria' => 'transporte',
            'subcategoria' => 'combustible',
            'descripcion' => 'Combustible ' . ($placa !== '' ? "del vehiculo {$placa}" : 'de la movilizacion')
                . ': ' . rtrim(rtrim(number_format((float) $fila['galones'], 2, '.', ''), '0'), '.') . ' galones en ' . $fila['estacion']
                . ' (carga #' . (int) $fila['id'] . ')',
            'monto' => (float) $fila['valor'],
            'fecha' => substr((string) $fila['fecha'], 0, 10),
            'proveedor' => (string) $fila['estacion'],
            'factura' => $fila['numero_recibo'] === null ? null : (string) $fila['numero_recibo'],
            'origen' => 'carga de combustible #' . (int) $fila['id'],
        ];
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        $datos = array_map(static fn (mixed $v): mixed => LogisticaSupport::limpiar($v), $datos);

        return array_intersect_key($datos, $this->reglas());
    }

    /** @param array<string, mixed> $datos */
    private function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $this->exigirDeLaCampana('vehiculos', $datos['vehiculo_id'] ?? null, $campanaId, 'vehiculo_id', 'El vehiculo');
        $this->exigirDeLaCampana('conductores', $datos['conductor_id'] ?? null, $campanaId, 'conductor_id', 'El conductor');
        $this->exigirDeLaCampana('rutas_transporte', $datos['ruta_id'] ?? null, $campanaId, 'ruta_id', 'La ruta');

        $db = Database::connection();

        if (($datos['ruta_id'] ?? null) !== null) {
            $ruta = $db->selectOne('SELECT `vehiculo_id` FROM `rutas_transporte` WHERE `id` = ?', [(int) $datos['ruta_id']]);

            if ($ruta !== null && (int) $ruta['vehiculo_id'] !== (int) $datos['vehiculo_id']) {
                throw new ValidationException(['ruta_id' => ['Esa ruta es de otro vehiculo.']]);
            }
        }

        $recibo = $datos['numero_recibo'] ?? null;

        if (is_string($recibo) && $recibo !== '') {
            $repetido = $db->selectOne(
                "SELECT `id` FROM `cargas_combustible` WHERE `campana_id` = ? AND `estacion` = ? AND `numero_recibo` = ? AND `estado` <> 'rechazada' AND `id` <> ? LIMIT 1",
                [$campanaId, (string) $datos['estacion'], $recibo, $ignorarId ?? 0]
            );

            if ($repetido !== null) {
                throw new ValidationException(['numero_recibo' => ["Ya hay una carga registrada con el recibo {$recibo} en esa estacion (#{$repetido['id']})."]]);
            }
        }
    }

    /**
     * @param array<string, mixed> $filtros estado, desde, hasta, vehiculo_id, ruta_id, q
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>, totales: array{valor: float, galones: float}}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $this->sincronizar($campanaId);

        $donde = ['c.campana_id = ?'];
        $bind = [$campanaId];
        $this->filtrosComunes($filtros, 'c.fecha', 'c.estado', $donde, $bind);

        foreach (['vehiculo_id', 'ruta_id'] as $campo) {
            if ((int) ($filtros[$campo] ?? 0) > 0) {
                $donde[] = "c.{$campo} = ?";
                $bind[] = (int) $filtros[$campo];
            }
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(c.estacion LIKE ? OR c.numero_recibo LIKE ? OR v.placa LIKE ?)';
            array_push($bind, $like, $like, $like);
        }

        $where = implode(' AND ', $donde);
        $desde = 'FROM `cargas_combustible` c
            JOIN `vehiculos` v ON v.id = c.vehiculo_id
            LEFT JOIN `conductores` d ON d.id = c.conductor_id
            LEFT JOIN `rutas_transporte` r ON r.id = c.ruta_id
            LEFT JOIN `gastos` g ON g.id = c.gasto_id';

        $resultado = $this->paginar(
            'SELECT c.*, v.placa, d.nombre AS conductor_nombre, r.nombre AS ruta_nombre, g.estado AS gasto_estado',
            $desde,
            $where,
            $bind,
            'c.fecha DESC, c.id DESC',
            $pagina,
            $porPagina
        );

        // Totales del filtro completo (sin los rechazados, que no son costo).
        $t = Database::connection()->selectOne(
            "SELECT COALESCE(SUM(c.valor), 0) AS valor, COALESCE(SUM(c.galones), 0) AS galones {$desde} WHERE {$where} AND c.estado <> 'rechazada'",
            $bind
        ) ?? [];

        $resultado['totales'] = ['valor' => (float) ($t['valor'] ?? 0), 'galones' => (float) ($t['galones'] ?? 0)];

        return $resultado;
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $campanaId, int $id): ?array
    {
        return Database::connection()->selectOne(
            'SELECT c.*, v.placa, d.nombre AS conductor_nombre, r.nombre AS ruta_nombre, g.estado AS gasto_estado
             FROM `cargas_combustible` c
             JOIN `vehiculos` v ON v.id = c.vehiculo_id
             LEFT JOIN `conductores` d ON d.id = c.conductor_id
             LEFT JOIN `rutas_transporte` r ON r.id = c.ruta_id
             LEFT JOIN `gastos` g ON g.id = c.gasto_id
             WHERE c.id = ? AND c.campana_id = ?',
            [$id, $campanaId]
        );
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $userId = null): CargaCombustible
    {
        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, null);

        $carga = CargaCombustible::create($datos + ['campana_id' => $campanaId, 'estado' => 'registrada', 'registrado_por' => $userId]);

        Auditoria::registrar('logistica.carga_combustible.crear', 'carga_combustible', (int) $carga->getKey(), [
            'campana_id' => $campanaId,
            'valor' => $datos['valor'] ?? null,
        ]);

        return $carga;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId = null): ?array
    {
        $fila = $this->fila($campanaId, $id);

        if ($fila === null) {
            return null;
        }

        if ((string) $fila['estado'] !== 'registrada') {
            throw new ValidationException(['estado' => ['Solo se edita una carga que sigue registrada. Una aprobada ya tiene su gasto enlazado.']]);
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, $id);

        $modelo = CargaCombustible::find($id);
        $modelo?->update($datos);

        Auditoria::registrar('logistica.carga_combustible.actualizar', 'carga_combustible', $id, [
            'campana_id' => $campanaId,
            'campos' => array_keys($datos),
        ]);

        return $this->obtener($campanaId, $id);
    }

    /**
     * Cargas y costo acumulado de un vehiculo o de una ruta (para sus fichas).
     *
     * @return array{filas: list<array<string, mixed>>, total: float, galones: float}
     */
    public function deVehiculoORuta(int $campanaId, string $campo, int $id, int $limite = 50): array
    {
        if (!in_array($campo, ['vehiculo_id', 'ruta_id'], true)) {
            return ['filas' => [], 'total' => 0.0, 'galones' => 0.0];
        }

        $this->sincronizar($campanaId);
        $db = Database::connection();
        $filas = $db->select(
            "SELECT c.id, c.fecha, c.estacion, c.galones, c.valor, c.estado, c.numero_recibo
             FROM `cargas_combustible` c WHERE c.campana_id = ? AND c.{$campo} = ? ORDER BY c.fecha DESC, c.id DESC LIMIT " . (int) $limite,
            [$campanaId, $id]
        );
        $t = $db->selectOne(
            "SELECT COALESCE(SUM(valor), 0) AS valor, COALESCE(SUM(galones), 0) AS galones FROM `cargas_combustible`
             WHERE campana_id = ? AND {$campo} = ? AND estado <> 'rechazada'",
            [$campanaId, $id]
        ) ?? [];

        return ['filas' => $filas, 'total' => (float) ($t['valor'] ?? 0), 'galones' => (float) ($t['galones'] ?? 0)];
    }
}
