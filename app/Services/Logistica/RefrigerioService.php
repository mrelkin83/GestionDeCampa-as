<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\ValidationException;
use App\Models\EntregaRefrigerio;
use App\Services\Auditoria;

/**
 * Refrigerios y alimentacion del EQUIPO de la campana el dia D: testigos, conductores, coordinadores y voluntarios.
 *
 * CUMPLIMIENTO: no existe el destinatario "votantes". Es un criterio de prudencia, pendiente de revision juridica:
 * la alimentacion es un apoyo logistico al equipo que trabaja el dia de elecciones, no se entrega a votantes.
 *
 * Dos estados independientes: `estado` (planeada, despachada, entregada, cancelada) y `costo_estado` (frente a Gastos).
 * Aprobar el costo exige que la entrega este entregada y con valor unitario; crea un gasto pendiente de categoria
 * "logistica" por cantidad_entregada x valor_unitario.
 */
final class RefrigerioService extends CostoLogisticoService
{
    public const DESTINATARIOS = ['testigos', 'conductores', 'coordinadores', 'voluntarios', 'otro'];

    public const ETIQUETAS_DESTINATARIOS = [
        'testigos' => 'Testigos',
        'conductores' => 'Conductores',
        'coordinadores' => 'Coordinadores',
        'voluntarios' => 'Voluntarios',
        'otro' => 'Otro integrante del equipo',
    ];

    public const ESTADOS_ENTREGA = ['planeada', 'despachada', 'entregada', 'cancelada'];

    /** Transiciones permitidas del estado de la entrega. */
    public const TRANSICIONES = [
        'planeada' => ['despachada', 'entregada', 'cancelada'],
        'despachada' => ['entregada', 'cancelada'],
        'entregada' => [],
        'cancelada' => ['planeada'],
    ];

    protected function tabla(): string
    {
        return 'entregas_refrigerio';
    }

    protected function entidad(): string
    {
        return 'entrega_refrigerio';
    }

    protected function columnaEstado(): string
    {
        return 'costo_estado';
    }

    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'fecha' => 'required|' . LogisticaSupport::REGLA_FECHA,
            'election_id' => 'nullable|integer',
            'puesto_votacion_id' => 'nullable|integer',
            'punto_encuentro_id' => 'nullable|integer',
            'destinatarios' => 'required|in:' . implode(',', self::DESTINATARIOS),
            'cantidad_planeada' => 'required|integer|min:1|max:100000',
            'cantidad_entregada' => 'nullable|integer|min:0|max:100000',
            'proveedor' => 'nullable|string|max:150',
            'valor_unitario' => 'nullable|numeric|min:0|max:99999999',
            'responsable_nombre' => 'nullable|string|max:150',
            'responsable_telefono' => 'nullable|string|max:20',
            'hora_entrega' => 'nullable|' . LogisticaSupport::REGLA_HORA,
            'notas' => 'nullable|string|max:2000',
        ];
    }

    /** Costo de una entrega: entregados x valor unitario (0 si falta alguno). */
    public static function costoDe(array $fila): float
    {
        if ($fila['cantidad_entregada'] === null || $fila['valor_unitario'] === null) {
            return 0.0;
        }

        return round((float) $fila['cantidad_entregada'] * (float) $fila['valor_unitario'], 2);
    }

    protected function motivoNoAprobable(array $fila): ?string
    {
        if ((string) $fila['estado'] !== 'entregada') {
            return 'El costo se aprueba cuando la entrega ya esta marcada como entregada.';
        }

        if (self::costoDe($fila) <= 0) {
            return 'Para aprobar el costo registra la cantidad entregada y el valor unitario.';
        }

        return null;
    }

    protected function gastoDe(array $fila): array
    {
        $destino = self::ETIQUETAS_DESTINATARIOS[(string) $fila['destinatarios']] ?? 'el equipo';

        return [
            'categoria' => 'logistica',
            'subcategoria' => 'refrigerios',
            'descripcion' => 'Refrigerios para ' . mb_strtolower($destino) . ': ' . (int) $fila['cantidad_entregada']
                . ' x ' . number_format((float) $fila['valor_unitario'], 0, ',', '.') . ' (entrega #' . (int) $fila['id'] . ')',
            'monto' => self::costoDe($fila),
            'fecha' => substr((string) $fila['fecha'], 0, 10),
            'proveedor' => $fila['proveedor'] === null ? null : (string) $fila['proveedor'],
            'origen' => 'entrega de refrigerios #' . (int) $fila['id'],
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
        $this->exigirDeLaCampana('puntos_encuentro', $datos['punto_encuentro_id'] ?? null, $campanaId, 'punto_encuentro_id', 'El punto de encuentro');
        $db = Database::connection();

        if (($datos['puesto_votacion_id'] ?? null) !== null
            && $db->selectOne('SELECT 1 AS ok FROM `puestos_votacion` WHERE `id` = ?', [(int) $datos['puesto_votacion_id']]) === null) {
            throw new ValidationException(['puesto_votacion_id' => ['El puesto de votacion no existe.']]);
        }

        if (($datos['election_id'] ?? null) !== null
            && $db->selectOne('SELECT 1 AS ok FROM `elections` WHERE `id` = ?', [(int) $datos['election_id']]) === null) {
            throw new ValidationException(['election_id' => ['La eleccion no existe.']]);
        }

        if (($datos['cantidad_entregada'] ?? null) !== null && (int) $datos['cantidad_entregada'] > (int) $datos['cantidad_planeada'] * 2 + 50) {
            throw new ValidationException(['cantidad_entregada' => ['La cantidad entregada es mucho mayor que la planeada. Revisala.']]);
        }
    }

    /**
     * @param array<string, mixed> $filtros estado, costo_estado, destinatarios, puesto_id, desde, hasta
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>, totales: array{planeado: int, entregado: int, costo: float}}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $this->sincronizar($campanaId);

        $donde = ['e.campana_id = ?'];
        $bind = [$campanaId];
        $this->filtrosComunes(['desde' => $filtros['desde'] ?? '', 'hasta' => $filtros['hasta'] ?? ''], 'e.fecha', 'e.costo_estado', $donde, $bind);

        if (in_array((string) ($filtros['estado'] ?? ''), self::ESTADOS_ENTREGA, true)) {
            $donde[] = 'e.estado = ?';
            $bind[] = (string) $filtros['estado'];
        }

        if (in_array((string) ($filtros['costo_estado'] ?? ''), self::ESTADOS, true)) {
            $donde[] = 'e.costo_estado = ?';
            $bind[] = (string) $filtros['costo_estado'];
        }

        if (in_array((string) ($filtros['destinatarios'] ?? ''), self::DESTINATARIOS, true)) {
            $donde[] = 'e.destinatarios = ?';
            $bind[] = (string) $filtros['destinatarios'];
        }

        if ((int) ($filtros['puesto_id'] ?? 0) > 0) {
            $donde[] = 'e.puesto_votacion_id = ?';
            $bind[] = (int) $filtros['puesto_id'];
        }

        $where = implode(' AND ', $donde);
        $desde = 'FROM `entregas_refrigerio` e
            LEFT JOIN `puestos_votacion` p ON p.id = e.puesto_votacion_id
            LEFT JOIN `puntos_encuentro` pe ON pe.id = e.punto_encuentro_id
            LEFT JOIN `gastos` g ON g.id = e.gasto_id';

        $resultado = $this->paginar(
            'SELECT e.*, p.nombre AS puesto_nombre, pe.nombre AS punto_nombre, g.estado AS gasto_estado',
            $desde,
            $where,
            $bind,
            'e.fecha DESC, e.id DESC',
            $pagina,
            $porPagina
        );

        foreach ($resultado['data'] as $i => $fila) {
            $resultado['data'][$i]['costo'] = self::costoDe($fila);
        }

        $t = Database::connection()->selectOne(
            "SELECT COALESCE(SUM(CASE WHEN e.estado <> 'cancelada' THEN e.cantidad_planeada ELSE 0 END), 0) AS planeado,
                    COALESCE(SUM(CASE WHEN e.estado = 'entregada' THEN COALESCE(e.cantidad_entregada, 0) ELSE 0 END), 0) AS entregado,
                    COALESCE(SUM(CASE WHEN e.estado = 'entregada' AND e.costo_estado <> 'rechazada' THEN COALESCE(e.cantidad_entregada, 0) * COALESCE(e.valor_unitario, 0) ELSE 0 END), 0) AS costo
             {$desde} WHERE {$where}",
            $bind
        ) ?? [];

        $resultado['totales'] = [
            'planeado' => (int) ($t['planeado'] ?? 0),
            'entregado' => (int) ($t['entregado'] ?? 0),
            'costo' => (float) ($t['costo'] ?? 0),
        ];

        return $resultado;
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $campanaId, int $id): ?array
    {
        $fila = Database::connection()->selectOne(
            'SELECT e.*, p.nombre AS puesto_nombre, pe.nombre AS punto_nombre, g.estado AS gasto_estado
             FROM `entregas_refrigerio` e
             LEFT JOIN `puestos_votacion` p ON p.id = e.puesto_votacion_id
             LEFT JOIN `puntos_encuentro` pe ON pe.id = e.punto_encuentro_id
             LEFT JOIN `gastos` g ON g.id = e.gasto_id
             WHERE e.id = ? AND e.campana_id = ?',
            [$id, $campanaId]
        );

        if ($fila !== null) {
            $fila['costo'] = self::costoDe($fila);
        }

        return $fila;
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $userId = null): EntregaRefrigerio
    {
        $datos = $this->normalizar($datos);
        unset($datos['cantidad_entregada']);
        $this->validarNegocio($campanaId, $datos + ['cantidad_entregada' => null]);

        $entrega = EntregaRefrigerio::create($datos + [
            'campana_id' => $campanaId, 'estado' => 'planeada', 'costo_estado' => 'registrada', 'registrado_por' => $userId,
        ]);

        Auditoria::registrar('logistica.entrega_refrigerio.crear', 'entrega_refrigerio', (int) $entrega->getKey(), [
            'campana_id' => $campanaId,
            'destinatarios' => $datos['destinatarios'] ?? null,
            'cantidad_planeada' => $datos['cantidad_planeada'] ?? null,
        ]);

        return $entrega;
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

        if ((string) $fila['costo_estado'] !== 'registrada') {
            throw new ValidationException(['estado' => ['Esta entrega ya tiene el costo aprobado o rechazado y no se edita.']]);
        }

        $datos = $this->normalizar($datos);

        // La cantidad entregada solo se fija al marcar la entrega como entregada.
        if ((string) $fila['estado'] !== 'entregada') {
            unset($datos['cantidad_entregada']);
        }

        $this->validarNegocio($campanaId, $datos + ['cantidad_entregada' => $fila['cantidad_entregada']]);
        EntregaRefrigerio::find($id)?->update($datos);

        Auditoria::registrar('logistica.entrega_refrigerio.actualizar', 'entrega_refrigerio', $id, [
            'campana_id' => $campanaId,
            'campos' => array_keys($datos),
        ]);

        return $this->obtener($campanaId, $id);
    }

    /**
     * Cambia el estado de la entrega (planeada, despachada, entregada, cancelada).
     *
     * @param array<string, mixed> $datos cantidad_entregada, hora_entrega (al marcar entregada)
     * @return array<string, mixed>|null null si no existe en esta campana
     */
    public function cambiarEstado(int $campanaId, int $id, string $nuevo, array $datos = [], ?int $userId = null): ?array
    {
        if (!in_array($nuevo, self::ESTADOS_ENTREGA, true)) {
            throw new ValidationException(['estado' => ['Estado de entrega no valido.']]);
        }

        $db = Database::connection();

        $ok = $db->transaction(function () use ($db, $campanaId, $id, $nuevo, $datos): ?bool {
            $fila = $db->selectOne('SELECT * FROM `entregas_refrigerio` WHERE `id` = ? AND `campana_id` = ? FOR UPDATE', [$id, $campanaId]);

            if ($fila === null) {
                return null;
            }

            $actual = (string) $fila['estado'];

            if ($actual === $nuevo) {
                return true;
            }

            if (!in_array($nuevo, self::TRANSICIONES[$actual] ?? [], true)) {
                throw new ValidationException(['estado' => ["No se puede pasar una entrega de {$actual} a {$nuevo}."]]);
            }

            if ((string) $fila['costo_estado'] !== 'registrada') {
                throw new ValidationException(['estado' => ['El costo de esta entrega ya se aprobo o se rechazo; no se cambia su estado.']]);
            }

            $cambios = ['estado' => $nuevo];

            if ($nuevo === 'entregada') {
                $cantidad = LogisticaSupport::limpiar($datos['cantidad_entregada'] ?? null);

                if ($cantidad !== null && (!is_numeric($cantidad) || (int) $cantidad < 0 || (int) $cantidad > 100000)) {
                    throw new ValidationException(['cantidad_entregada' => ['La cantidad entregada debe ser un numero entero entre 0 y 100000.']]);
                }

                $cambios['cantidad_entregada'] = $cantidad === null ? (int) $fila['cantidad_planeada'] : (int) $cantidad;
                $hora = LogisticaSupport::limpiar($datos['hora_entrega'] ?? null);

                if (is_string($hora)) {
                    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora) !== 1) {
                        throw new ValidationException(['hora_entrega' => ['La hora debe tener el formato HH:MM.']]);
                    }

                    $cambios['hora_entrega'] = LogisticaSupport::hora($hora);
                }
            }

            EntregaRefrigerio::find($id)?->update($cambios);

            return true;
        });

        if ($ok === null) {
            return null;
        }

        Auditoria::registrar('logistica.entrega_refrigerio.estado', 'entrega_refrigerio', $id, ['campana_id' => $campanaId, 'estado' => $nuevo]);

        return $this->obtener($campanaId, $id);
    }

    /**
     * Sugerencia de planeacion por puesto: testigos asignados al puesto + conductores con ruta (no cancelada) ese dia
     * hacia el puesto. Es solo una ayuda: la cantidad se puede editar al planear.
     *
     * @return list<array{puesto_id: int, puesto: string, municipio: string|null, testigos: int, conductores: int, sugerida: int, planeado: int}>
     */
    public function sugerencias(int $campanaId, string $fecha): array
    {
        $filas = Database::connection()->select(
            "SELECT p.id, p.nombre, m.nombre AS municipio,
                (SELECT COUNT(DISTINCT ta.user_id) FROM `testigo_asignaciones` ta
                  WHERE ta.campana_id = ? AND ta.puesto_votacion_id = p.id AND ta.is_active = 1) AS testigos,
                (SELECT COUNT(DISTINCT rt.conductor_id) FROM `rutas_transporte` rt
                  WHERE rt.campana_id = ? AND rt.fecha = ? AND rt.estado <> 'cancelada' AND rt.puesto_votacion_id = p.id) AS conductores,
                (SELECT COALESCE(SUM(e.cantidad_planeada), 0) FROM `entregas_refrigerio` e
                  WHERE e.campana_id = ? AND e.fecha = ? AND e.estado <> 'cancelada' AND e.puesto_votacion_id = p.id) AS planeado
             FROM `puestos_votacion` p
             LEFT JOIN `municipios` m ON m.id = p.municipio_id
             WHERE p.id IN (SELECT ta2.puesto_votacion_id FROM `testigo_asignaciones` ta2 WHERE ta2.campana_id = ? AND ta2.is_active = 1)
                OR p.id IN (SELECT rt2.puesto_votacion_id FROM `rutas_transporte` rt2 WHERE rt2.campana_id = ? AND rt2.fecha = ? AND rt2.estado <> 'cancelada')
             ORDER BY p.nombre ASC LIMIT 500",
            [$campanaId, $campanaId, $fecha, $campanaId, $fecha, $campanaId, $campanaId, $fecha]
        );

        return array_map(static fn (array $f): array => [
            'puesto_id' => (int) $f['id'],
            'puesto' => (string) $f['nombre'],
            'municipio' => $f['municipio'] === null ? null : (string) $f['municipio'],
            'testigos' => (int) $f['testigos'],
            'conductores' => (int) $f['conductores'],
            'sugerida' => (int) $f['testigos'] + (int) $f['conductores'],
            'planeado' => (int) $f['planeado'],
        ], $filas);
    }
}
