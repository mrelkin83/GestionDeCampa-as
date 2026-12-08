<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\ValidationException;
use App\Services\Auditoria;

/**
 * Base de los costos de logistica que terminan en el modulo de Gastos: cargas de combustible, reembolsos de
 * movilizacion y costo de refrigerios.
 *
 * Ciclo: registrada -> aprobada (se crea UN gasto pendiente y se enlaza por gasto_id, en la misma transaccion)
 * o rechazada (no se crea nada). Si despues el gasto se paga, el costo pasa a reembolsada; si el gasto se
 * rechaza o desaparece, el costo pasa a rechazada (ver sincronizar). Aprobar dos veces no duplica el gasto.
 * Un registro solo se edita mientras esta registrada. Nada se borra.
 */
abstract class CostoLogisticoService
{
    public const ESTADOS = ['registrada', 'aprobada', 'rechazada', 'reembolsada'];

    abstract protected function tabla(): string;

    /** Nombre corto para la auditoria. */
    abstract protected function entidad(): string;

    /**
     * Datos del gasto a crear a partir del registro.
     *
     * @param array<string, mixed> $fila
     * @return array{categoria: string, subcategoria: string, descripcion: string, monto: float, fecha: string, proveedor?: string|null, nit?: string|null, factura?: string|null, origen: string}
     */
    abstract protected function gastoDe(array $fila): array;

    /** Columna que guarda el estado del costo ('estado', o 'costo_estado' en refrigerios). */
    protected function columnaEstado(): string
    {
        return 'estado';
    }

    /**
     * Motivo (texto para el usuario) por el que el registro todavia no se puede aprobar; null si se puede.
     *
     * @param array<string, mixed> $fila
     */
    protected function motivoNoAprobable(array $fila): ?string
    {
        return null;
    }

    /** Reglas de validacion del formulario (altas y ediciones). */
    abstract public function reglas(): array;

    /**
     * @param array<string, mixed> $filtros
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    abstract public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array;

    /** @return array<string, mixed>|null registro con sus datos relacionados, solo si es de la campana */
    abstract public function obtener(int $campanaId, int $id): ?array;

    /** @param array<string, mixed> $datos */
    abstract public function crear(int $campanaId, array $datos, ?int $userId = null): Model;

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>|null null si no existe en esta campana
     */
    abstract public function actualizar(int $campanaId, int $id, array $datos, ?int $userId = null): ?array;

    /** @return array<string, mixed>|null fila cruda de la tabla, solo si es de la campana */
    public function fila(int $campanaId, int $id): ?array
    {
        return Database::connection()->selectOne(
            'SELECT * FROM `' . $this->tabla() . '` WHERE `id` = ? AND `campana_id` = ?',
            [$id, $campanaId]
        );
    }

    /**
     * Aprueba el costo y crea su gasto pendiente en la misma transaccion. Idempotente: si ya estaba aprobado
     * devuelve el mismo gasto sin crear otro.
     *
     * @return array{fila: array<string, mixed>, creado: bool}|null null si no existe en esta campana
     */
    public function aprobar(int $campanaId, int $id, int $userId): ?array
    {
        $db = Database::connection();
        $tabla = $this->tabla();
        $col = $this->columnaEstado();

        $resultado = $db->transaction(function () use ($db, $campanaId, $id, $userId, $tabla, $col): ?array {
            $fila = $db->selectOne("SELECT * FROM `{$tabla}` WHERE `id` = ? AND `campana_id` = ? FOR UPDATE", [$id, $campanaId]);

            if ($fila === null) {
                return null;
            }

            $estado = (string) $fila[$col];

            if ($fila['gasto_id'] !== null && in_array($estado, ['aprobada', 'reembolsada'], true)) {
                return ['fila' => $fila, 'creado' => false];
            }

            if ($estado !== 'registrada') {
                throw new ValidationException(['estado' => ["Solo se puede aprobar un costo que esta registrado (este esta {$estado})."]]);
            }

            $motivo = $this->motivoNoAprobable($fila);

            if ($motivo !== null) {
                throw new ValidationException(['estado' => [$motivo]]);
            }

            $gastoId = GastoEnlaceService::crear($campanaId, $this->gastoDe($fila), $userId);

            $db->affectingStatement(
                "UPDATE `{$tabla}` SET `{$col}` = 'aprobada', `aprobado_por` = ?, `aprobado_at` = ?, `motivo_rechazo` = NULL, `gasto_id` = ?, `updated_at` = ? WHERE `id` = ?",
                [$userId, Dates::nowString(), $gastoId, Dates::nowString(), $id]
            );

            return ['fila' => $this->fila($campanaId, $id) ?? $fila, 'creado' => true];
        });

        if ($resultado !== null && $resultado['creado']) {
            Auditoria::registrar('logistica.' . $this->entidad() . '.aprobar', $this->entidad(), $id, [
                'campana_id' => $campanaId,
                'gasto_id' => $resultado['fila']['gasto_id'],
            ]);
        }

        return $resultado;
    }

    /**
     * Rechaza un costo registrado (no crea ningun gasto). Un costo ya aprobado se anula desde Gastos.
     *
     * @return array<string, mixed>|null null si no existe en esta campana
     */
    public function rechazar(int $campanaId, int $id, string $motivo, int $userId): ?array
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw new ValidationException(['motivo' => ['Escribe el motivo del rechazo.']]);
        }

        $db = Database::connection();
        $tabla = $this->tabla();
        $col = $this->columnaEstado();

        $fila = $db->transaction(function () use ($db, $campanaId, $id, $userId, $motivo, $tabla, $col): ?array {
            $actual = $db->selectOne("SELECT * FROM `{$tabla}` WHERE `id` = ? AND `campana_id` = ? FOR UPDATE", [$id, $campanaId]);

            if ($actual === null) {
                return null;
            }

            if ((string) $actual[$col] !== 'registrada') {
                throw new ValidationException(['estado' => ['Solo se puede rechazar un costo registrado. Si ya se aprobo, el gasto se anula desde Gastos.']]);
            }

            $db->affectingStatement(
                "UPDATE `{$tabla}` SET `{$col}` = 'rechazada', `aprobado_por` = ?, `aprobado_at` = ?, `motivo_rechazo` = ?, `updated_at` = ? WHERE `id` = ?",
                [$userId, Dates::nowString(), mb_substr($motivo, 0, 500), Dates::nowString(), $id]
            );

            return $this->fila($campanaId, $id);
        });

        if ($fila !== null) {
            Auditoria::registrar('logistica.' . $this->entidad() . '.rechazar', $this->entidad(), $id, ['campana_id' => $campanaId]);
        }

        return $fila;
    }

    /**
     * Refleja en los costos el estado de su gasto enlazado: pagado -> reembolsada; rechazado, anulado o eliminado
     * -> rechazada. Idempotente; se llama al listar y al resumir.
     *
     * @return int filas cambiadas
     */
    public function sincronizar(int $campanaId): int
    {
        $db = Database::connection();
        $tabla = $this->tabla();
        $col = $this->columnaEstado();
        $ahora = Dates::nowString();

        $pagados = $db->affectingStatement(
            "UPDATE `{$tabla}` t JOIN `gastos` g ON g.`id` = t.`gasto_id`
             SET t.`{$col}` = 'reembolsada', t.`updated_at` = ?
             WHERE t.`campana_id` = ? AND t.`{$col}` = 'aprobada' AND g.`estado` = 'pagado' AND g.`deleted_at` IS NULL",
            [$ahora, $campanaId]
        );

        $anulados = $db->affectingStatement(
            "UPDATE `{$tabla}` t JOIN `gastos` g ON g.`id` = t.`gasto_id`
             SET t.`{$col}` = 'rechazada', t.`motivo_rechazo` = 'El gasto enlazado se rechazo o se anulo en Gastos', t.`updated_at` = ?
             WHERE t.`campana_id` = ? AND t.`{$col}` IN ('aprobada', 'reembolsada') AND (g.`estado` = 'rechazado' OR g.`deleted_at` IS NOT NULL)",
            [$ahora, $campanaId]
        );

        $huerfanos = $db->affectingStatement(
            "UPDATE `{$tabla}` SET `{$col}` = 'rechazada', `motivo_rechazo` = 'El gasto enlazado fue eliminado', `updated_at` = ?
             WHERE `campana_id` = ? AND `{$col}` IN ('aprobada', 'reembolsada') AND `gasto_id` IS NULL",
            [$ahora, $campanaId]
        );

        return $pagados + $anulados + $huerfanos;
    }

    /**
     * Pagina una consulta ya armada (select, desde, donde).
     *
     * @param list<mixed> $bind
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    protected function paginar(string $select, string $desde, string $donde, array $bind, string $orden, int $pagina, int $porPagina): array
    {
        $db = Database::connection();
        $porPagina = max(1, min($porPagina, 200));
        $pagina = max(1, $pagina);
        $total = (int) ($db->selectOne("SELECT COUNT(*) AS n {$desde} WHERE {$donde}", $bind)['n'] ?? 0);
        $filas = $db->select(
            "{$select} {$desde} WHERE {$donde} ORDER BY {$orden} LIMIT {$porPagina} OFFSET " . (($pagina - 1) * $porPagina),
            $bind
        );

        return [
            'data' => $filas,
            'meta' => [
                'current_page' => $pagina,
                'per_page' => $porPagina,
                'total' => $total,
                'last_page' => (int) max(1, (int) ceil($total / $porPagina)),
                'from' => $total === 0 ? 0 : (($pagina - 1) * $porPagina) + 1,
                'to' => min($pagina * $porPagina, $total),
            ],
        ];
    }

    /** Falla (422) si el id no es de una fila de la campana en esa tabla. */
    protected function exigirDeLaCampana(string $tabla, mixed $id, int $campanaId, string $campo, string $etiqueta): void
    {
        if ($id === null || $id === '') {
            return;
        }

        $existe = Database::connection()->selectOne(
            "SELECT 1 AS ok FROM `{$tabla}` WHERE `id` = ? AND `campana_id` = ?",
            [(int) $id, $campanaId]
        );

        if ($existe === null) {
            throw new ValidationException([$campo => ["{$etiqueta} no existe en esta campana."]]);
        }
    }

    /**
     * Condiciones comunes de listado: estado, rango de fechas y busqueda por id de vehiculo.
     *
     * @param array<string, mixed> $filtros
     * @param list<string> $donde
     * @param list<mixed> $bind
     */
    protected function filtrosComunes(array $filtros, string $campoFecha, string $campoEstado, array &$donde, array &$bind): void
    {
        $estado = (string) ($filtros['estado'] ?? '');

        if (in_array($estado, static::ESTADOS, true)) {
            $donde[] = "{$campoEstado} = ?";
            $bind[] = $estado;
        }

        foreach (['desde' => '>=', 'hasta' => '<='] as $clave => $operador) {
            $f = (string) ($filtros[$clave] ?? '');

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) === 1) {
                $donde[] = "{$campoFecha} {$operador} ?";
                $bind[] = $f;
            }
        }
    }
}
