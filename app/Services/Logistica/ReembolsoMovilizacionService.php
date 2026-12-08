<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\ValidationException;
use App\Models\ReembolsoMovilizacion;
use App\Services\Auditoria;

/**
 * Reembolsos y pagos de movilizacion (alquiler por dia, viaje, peaje, viatico). Valor en pesos colombianos.
 * Al aprobar se crea un gasto pendiente: "transporte" para alquiler, viaje y peaje; "logistica" para viaticos y otros.
 */
final class ReembolsoMovilizacionService extends CostoLogisticoService
{
    public const CONCEPTOS = ['alquiler_dia', 'viaje', 'peaje', 'viatico', 'otro'];

    public const ETIQUETAS = [
        'alquiler_dia' => 'Alquiler por dia',
        'viaje' => 'Pago por viaje',
        'peaje' => 'Peaje',
        'viatico' => 'Viatico',
        'otro' => 'Otro',
    ];

    protected function tabla(): string
    {
        return 'reembolsos_movilizacion';
    }

    protected function entidad(): string
    {
        return 'reembolso_movilizacion';
    }

    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'beneficiario_nombre' => 'required|string|max:150',
            'beneficiario_documento' => 'nullable|string|max:20',
            'vehiculo_id' => 'nullable|integer',
            'conductor_id' => 'nullable|integer',
            'ruta_id' => 'nullable|integer',
            'concepto' => 'required|in:' . implode(',', self::CONCEPTOS),
            'valor' => 'required|numeric|min:1|max:999999999999',
            'fecha' => 'required|' . LogisticaSupport::REGLA_FECHA,
            'notas' => 'nullable|string|max:2000',
        ];
    }

    protected function gastoDe(array $fila): array
    {
        $concepto = (string) $fila['concepto'];

        return [
            'categoria' => in_array($concepto, ['alquiler_dia', 'viaje', 'peaje'], true) ? 'transporte' : 'logistica',
            'subcategoria' => 'reembolso: ' . $concepto,
            'descripcion' => self::ETIQUETAS[$concepto] . ' a ' . $fila['beneficiario_nombre'] . ' (reembolso #' . (int) $fila['id'] . ')',
            'monto' => (float) $fila['valor'],
            'fecha' => substr((string) $fila['fecha'], 0, 10),
            'proveedor' => (string) $fila['beneficiario_nombre'],
            'nit' => $fila['beneficiario_documento'] === null ? null : (string) $fila['beneficiario_documento'],
            'origen' => 'reembolso de movilizacion #' . (int) $fila['id'],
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
    private function validarNegocio(int $campanaId, array $datos): void
    {
        $this->exigirDeLaCampana('vehiculos', $datos['vehiculo_id'] ?? null, $campanaId, 'vehiculo_id', 'El vehiculo');
        $this->exigirDeLaCampana('conductores', $datos['conductor_id'] ?? null, $campanaId, 'conductor_id', 'El conductor');
        $this->exigirDeLaCampana('rutas_transporte', $datos['ruta_id'] ?? null, $campanaId, 'ruta_id', 'La ruta');

        if (($datos['ruta_id'] ?? null) !== null && ($datos['vehiculo_id'] ?? null) !== null) {
            $ruta = Database::connection()->selectOne('SELECT `vehiculo_id` FROM `rutas_transporte` WHERE `id` = ?', [(int) $datos['ruta_id']]);

            if ($ruta !== null && (int) $ruta['vehiculo_id'] !== (int) $datos['vehiculo_id']) {
                throw new ValidationException(['ruta_id' => ['Esa ruta es de otro vehiculo.']]);
            }
        }
    }

    /**
     * @param array<string, mixed> $filtros estado, desde, hasta, vehiculo_id, ruta_id, concepto, q
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>, totales: array{valor: float}}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $this->sincronizar($campanaId);

        $donde = ['r.campana_id = ?'];
        $bind = [$campanaId];
        $this->filtrosComunes($filtros, 'r.fecha', 'r.estado', $donde, $bind);

        foreach (['vehiculo_id', 'ruta_id'] as $campo) {
            if ((int) ($filtros[$campo] ?? 0) > 0) {
                $donde[] = "r.{$campo} = ?";
                $bind[] = (int) $filtros[$campo];
            }
        }

        if (in_array((string) ($filtros['concepto'] ?? ''), self::CONCEPTOS, true)) {
            $donde[] = 'r.concepto = ?';
            $bind[] = (string) $filtros['concepto'];
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(r.beneficiario_nombre LIKE ? OR r.beneficiario_documento LIKE ?)';
            array_push($bind, $like, $like);
        }

        $where = implode(' AND ', $donde);
        $desde = 'FROM `reembolsos_movilizacion` r
            LEFT JOIN `vehiculos` v ON v.id = r.vehiculo_id
            LEFT JOIN `rutas_transporte` t ON t.id = r.ruta_id
            LEFT JOIN `gastos` g ON g.id = r.gasto_id';

        $resultado = $this->paginar(
            'SELECT r.*, v.placa, t.nombre AS ruta_nombre, g.estado AS gasto_estado',
            $desde,
            $where,
            $bind,
            'r.fecha DESC, r.id DESC',
            $pagina,
            $porPagina
        );

        $t = Database::connection()->selectOne(
            "SELECT COALESCE(SUM(r.valor), 0) AS valor {$desde} WHERE {$where} AND r.estado <> 'rechazada'",
            $bind
        ) ?? [];

        $resultado['totales'] = ['valor' => (float) ($t['valor'] ?? 0)];

        return $resultado;
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $campanaId, int $id): ?array
    {
        return Database::connection()->selectOne(
            'SELECT r.*, v.placa, t.nombre AS ruta_nombre, g.estado AS gasto_estado
             FROM `reembolsos_movilizacion` r
             LEFT JOIN `vehiculos` v ON v.id = r.vehiculo_id
             LEFT JOIN `rutas_transporte` t ON t.id = r.ruta_id
             LEFT JOIN `gastos` g ON g.id = r.gasto_id
             WHERE r.id = ? AND r.campana_id = ?',
            [$id, $campanaId]
        );
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $userId = null): ReembolsoMovilizacion
    {
        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos);

        $reembolso = ReembolsoMovilizacion::create($datos + ['campana_id' => $campanaId, 'estado' => 'registrada', 'registrado_por' => $userId]);

        Auditoria::registrar('logistica.reembolso_movilizacion.crear', 'reembolso_movilizacion', (int) $reembolso->getKey(), [
            'campana_id' => $campanaId,
            'concepto' => $datos['concepto'] ?? null,
            'valor' => $datos['valor'] ?? null,
        ]);

        return $reembolso;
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
            throw new ValidationException(['estado' => ['Solo se edita un reembolso que sigue registrado. Uno aprobado ya tiene su gasto enlazado.']]);
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos);

        ReembolsoMovilizacion::find($id)?->update($datos);

        Auditoria::registrar('logistica.reembolso_movilizacion.actualizar', 'reembolso_movilizacion', $id, [
            'campana_id' => $campanaId,
            'campos' => array_keys($datos),
        ]);

        return $this->obtener($campanaId, $id);
    }

    /**
     * Reembolsos y total acumulado de un vehiculo o de una ruta (para sus fichas).
     *
     * @return array{filas: list<array<string, mixed>>, total: float}
     */
    public function deVehiculoORuta(int $campanaId, string $campo, int $id, int $limite = 50): array
    {
        if (!in_array($campo, ['vehiculo_id', 'ruta_id'], true)) {
            return ['filas' => [], 'total' => 0.0];
        }

        $this->sincronizar($campanaId);
        $db = Database::connection();
        $filas = $db->select(
            "SELECT r.id, r.fecha, r.beneficiario_nombre, r.concepto, r.valor, r.estado
             FROM `reembolsos_movilizacion` r WHERE r.campana_id = ? AND r.{$campo} = ? ORDER BY r.fecha DESC, r.id DESC LIMIT " . (int) $limite,
            [$campanaId, $id]
        );
        $t = $db->selectOne(
            "SELECT COALESCE(SUM(valor), 0) AS valor FROM `reembolsos_movilizacion` WHERE campana_id = ? AND {$campo} = ? AND estado <> 'rechazada'",
            [$campanaId, $id]
        ) ?? [];

        return ['filas' => $filas, 'total' => (float) ($t['valor'] ?? 0)];
    }
}
