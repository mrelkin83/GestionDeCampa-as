<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Models\Recurso;
use App\Models\RecursoMovimiento;
use App\Services\Auditoria;
use App\Support\ExportSeguro;

/**
 * Inventario de recursos de la campana (celulares, radios, carpas, chalecos, kits...) y su bitacora de movimientos.
 *
 * Dos modos de control:
 *  - Unidad unica (es_consumible = 0): una fila por equipo, con su estado (disponible, asignado, prestado, devuelto,
 *    no_devuelto, danado, perdido, baja). Solo se presta lo que esta disponible o devuelto.
 *  - Consumible o lote (es_consumible = 1): se controla por existencias; no se entrega mas de lo que hay.
 *
 * Todo cambio de estado o de existencias se hace con un movimiento, dentro de una transaccion con la fila bloqueada
 * (dos personas no pueden prestar la misma unidad). La bitacora solo se inserta: nunca se actualiza ni se borra.
 */
final class RecursoService
{
    public const TIPOS = [
        'celular', 'tablet', 'power_bank', 'radio', 'megafono', 'sonido', 'carpa', 'mesa', 'silla',
        'chaleco', 'camiseta', 'gorra', 'pendon', 'valla', 'volante', 'kit_testigo', 'otro',
    ];

    public const ESTADOS = ['disponible', 'asignado', 'prestado', 'devuelto', 'no_devuelto', 'danado', 'perdido', 'baja'];

    public const MOVIMIENTOS = ['entrada', 'prestamo', 'devolucion', 'entrega_consumible', 'ajuste', 'dano', 'perdida', 'baja', 'no_devuelto'];

    public const ETIQUETAS_MOVIMIENTO = [
        'entrada' => 'Entrada',
        'prestamo' => 'Prestamo',
        'devolucion' => 'Devolucion',
        'entrega_consumible' => 'Entrega de consumible',
        'ajuste' => 'Ajuste de inventario',
        'dano' => 'Dano',
        'perdida' => 'Perdida',
        'baja' => 'Baja',
        'no_devuelto' => 'No devuelto',
    ];

    /** Estados en los que el equipo esta en bodega y se puede prestar. */
    private const PRESTABLES = ['disponible', 'devuelto'];

    /** Estados en los que el equipo esta fuera de bodega, en manos de alguien. */
    private const FUERA = ['prestado', 'asignado', 'no_devuelto'];

    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'tipo' => 'required|in:' . implode(',', self::TIPOS),
            'codigo_interno' => 'required|string|max:40',
            'serial' => 'nullable|string|max:80',
            'es_consumible' => 'nullable|boolean',
            'cantidad_total' => 'nullable|integer|min:0|max:1000000',
            'valor_estimado' => 'nullable|numeric|min:0|max:999999999999',
            'ubicacion' => 'nullable|string|max:150',
            'notas' => 'nullable|string|max:2000',
        ];
    }

    /** @return array<string, string> */
    public function reglasMovimiento(): array
    {
        return [
            'tipo' => 'required|in:' . implode(',', self::MOVIMIENTOS),
            'cantidad' => 'nullable|integer|min:0|max:1000000',
            'responsable_user_id' => 'nullable|integer',
            'responsable_nombre' => 'nullable|string|max:150',
            'responsable_documento' => 'nullable|string|max:20',
            'responsable_telefono' => 'nullable|string|max:20',
            'testigo_user_id' => 'nullable|integer',
            'puesto_votacion_id' => 'nullable|integer',
            'evento_id' => 'nullable|integer',
            'ruta_id' => 'nullable|integer',
            'fecha_compromiso_devolucion' => 'nullable|' . LogisticaSupport::REGLA_FECHA,
            'observaciones' => 'nullable|string|max:1000',
        ];
    }

    // -----------------------------------------------------------------
    // Consulta
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $filtros q, tipo, estado, consumible (0|1), ubicacion
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        [$donde, $bind] = $this->condiciones($campanaId, $filtros);
        $where = implode(' AND ', $donde);
        $db = Database::connection();
        $porPagina = max(1, min($porPagina, 200));
        $pagina = max(1, $pagina);
        $total = (int) ($db->selectOne("SELECT COUNT(*) AS n FROM `recursos` r WHERE {$where}", $bind)['n'] ?? 0);

        $filas = $db->select(
            $this->seleccion() . " FROM `recursos` r WHERE {$where} ORDER BY r.nombre ASC, r.codigo_interno ASC LIMIT {$porPagina} OFFSET " . (($pagina - 1) * $porPagina),
            $bind
        );

        return [
            'data' => array_map($this->conVencimiento(...), $filas),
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

    /** SELECT con el ultimo responsable y la fecha de compromiso del ultimo prestamo. */
    private function seleccion(): string
    {
        $ultimo = static fn (string $columna): string => "(SELECT m.{$columna} FROM `recurso_movimientos` m WHERE m.recurso_id = r.id AND m.tipo = 'prestamo' ORDER BY m.id DESC LIMIT 1)";

        return 'SELECT r.*, ' . $ultimo('responsable_nombre') . ' AS ultimo_responsable, '
            . $ultimo('fecha_compromiso_devolucion') . ' AS fecha_compromiso';
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function condiciones(int $campanaId, array $filtros): array
    {
        $donde = ['r.campana_id = ?'];
        $bind = [$campanaId];

        if (in_array((string) ($filtros['tipo'] ?? ''), self::TIPOS, true)) {
            $donde[] = 'r.tipo = ?';
            $bind[] = (string) $filtros['tipo'];
        }

        if (in_array((string) ($filtros['estado'] ?? ''), self::ESTADOS, true)) {
            $donde[] = 'r.estado = ?';
            $bind[] = (string) $filtros['estado'];
        }

        if (in_array((string) ($filtros['consumible'] ?? ''), ['0', '1'], true)) {
            $donde[] = 'r.es_consumible = ?';
            $bind[] = (int) $filtros['consumible'];
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(r.nombre LIKE ? OR r.codigo_interno LIKE ? OR r.serial LIKE ? OR r.ubicacion LIKE ?)';
            array_push($bind, $like, $like, $like, $like);
        }

        return [$donde, $bind];
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function conVencimiento(array $fila): array
    {
        $fila['fuera'] = in_array((string) $fila['estado'], self::FUERA, true);
        $compromiso = $fila['fecha_compromiso'] === null ? null : substr((string) $fila['fecha_compromiso'], 0, 10);
        $hoy = Dates::today();
        $fila['vencido'] = $fila['fuera'] && ((string) $fila['estado'] === 'no_devuelto' || ($compromiso !== null && $compromiso < $hoy));
        $fila['dias_vencido'] = $compromiso !== null && $compromiso < $hoy
            ? (int) (new \DateTimeImmutable($compromiso))->diff(new \DateTimeImmutable($hoy))->days
            : 0;

        return $fila;
    }

    /**
     * Cifras para la cabecera del inventario.
     *
     * @return array{recursos: int, disponibles: int, fuera: int, vencidos: int, danados: int, perdidos: int, consumibles: int}
     */
    public function resumen(int $campanaId): array
    {
        $db = Database::connection();
        $f = $db->selectOne(
            "SELECT COUNT(*) AS recursos,
                    SUM(CASE WHEN es_consumible = 0 AND estado IN ('disponible', 'devuelto') THEN 1 ELSE 0 END) AS disponibles,
                    SUM(CASE WHEN es_consumible = 0 AND estado IN ('prestado', 'asignado', 'no_devuelto') THEN 1 ELSE 0 END) AS fuera,
                    SUM(CASE WHEN es_consumible = 0 AND estado = 'danado' THEN 1 ELSE 0 END) AS danados,
                    SUM(CASE WHEN es_consumible = 0 AND estado IN ('perdido', 'no_devuelto') THEN 1 ELSE 0 END) AS perdidos,
                    SUM(CASE WHEN es_consumible = 1 THEN 1 ELSE 0 END) AS consumibles
             FROM `recursos` WHERE campana_id = ? AND estado <> 'baja'",
            [$campanaId]
        ) ?? [];

        return [
            'recursos' => (int) ($f['recursos'] ?? 0),
            'disponibles' => (int) ($f['disponibles'] ?? 0),
            'fuera' => (int) ($f['fuera'] ?? 0),
            'vencidos' => count(array_filter($this->pendientes($campanaId), static fn (array $p): bool => $p['vencido'])),
            'danados' => (int) ($f['danados'] ?? 0),
            'perdidos' => (int) ($f['perdidos'] ?? 0),
            'consumibles' => (int) ($f['consumibles'] ?? 0),
        ];
    }

    /**
     * Ficha: el recurso con su bitacora (mas reciente primero) y el prestamo vigente.
     *
     * @return array<string, mixed>|null
     */
    public function obtener(int $campanaId, int $id): ?array
    {
        $db = Database::connection();
        $fila = $db->selectOne($this->seleccion() . ' FROM `recursos` r WHERE r.id = ? AND r.campana_id = ?', [$id, $campanaId]);

        if ($fila === null) {
            return null;
        }

        $fila = $this->conVencimiento($fila);
        $fila['movimientos'] = $db->select(
            "SELECT m.*, CONCAT_WS(' ', u.first_name, u.last_name) AS registrado_por_nombre, p.nombre AS puesto_nombre,
                    CONCAT_WS(' ', t.first_name, t.last_name) AS testigo_nombre, rt.nombre AS ruta_nombre, ev.nombre AS evento_titulo
             FROM `recurso_movimientos` m
             LEFT JOIN `users` u ON u.id = m.user_id
             LEFT JOIN `users` t ON t.id = m.testigo_user_id
             LEFT JOIN `puestos_votacion` p ON p.id = m.puesto_votacion_id
             LEFT JOIN `rutas_transporte` rt ON rt.id = m.ruta_id
             LEFT JOIN `eventos` ev ON ev.id = m.evento_id
             WHERE m.recurso_id = ? AND m.campana_id = ? ORDER BY m.id DESC LIMIT 200",
            [$id, $campanaId]
        );

        return $fila;
    }

    /**
     * Equipos fuera de bodega (prestados, asignados o no devueltos), con su responsable y compromiso.
     * Los vencidos (compromiso pasado o no devueltos) van primero.
     *
     * @return list<array<string, mixed>>
     */
    public function pendientes(int $campanaId): array
    {
        $filas = Database::connection()->select(
            "SELECT r.id, r.nombre, r.tipo, r.codigo_interno, r.estado, r.ubicacion,
                    m.id AS movimiento_id, m.responsable_nombre, m.responsable_documento, m.responsable_telefono,
                    m.fecha_compromiso_devolucion AS fecha_compromiso, m.created_at AS prestado_at, p.nombre AS puesto_nombre
             FROM `recursos` r
             JOIN `recurso_movimientos` m ON m.id = (SELECT MAX(m2.id) FROM `recurso_movimientos` m2 WHERE m2.recurso_id = r.id AND m2.tipo = 'prestamo')
             LEFT JOIN `puestos_votacion` p ON p.id = m.puesto_votacion_id
             WHERE r.campana_id = ? AND r.es_consumible = 0 AND r.estado IN ('prestado', 'asignado', 'no_devuelto')
             ORDER BY r.id ASC LIMIT 2000",
            [$campanaId]
        );

        $filas = array_map($this->conVencimiento(...), $filas);
        usort($filas, static function (array $a, array $b): int {
            if ($a['vencido'] !== $b['vencido']) {
                return $a['vencido'] ? -1 : 1;
            }

            return [$b['dias_vencido'], (string) $a['fecha_compromiso'], (int) $a['id']] <=> [$a['dias_vencido'], (string) $b['fecha_compromiso'], (int) $b['id']];
        });

        return $filas;
    }

    /**
     * Movimiento con su recurso, para el acta de entrega.
     *
     * @return array<string, mixed>|null
     */
    public function movimiento(int $campanaId, int $movimientoId): ?array
    {
        return Database::connection()->selectOne(
            "SELECT m.*, r.nombre AS recurso_nombre, r.tipo AS recurso_tipo, r.codigo_interno, r.serial, r.es_consumible, r.valor_estimado,
                    CONCAT_WS(' ', u.first_name, u.last_name) AS registrado_por_nombre, p.nombre AS puesto_nombre
             FROM `recurso_movimientos` m
             JOIN `recursos` r ON r.id = m.recurso_id
             LEFT JOIN `users` u ON u.id = m.user_id
             LEFT JOIN `puestos_votacion` p ON p.id = m.puesto_votacion_id
             WHERE m.id = ? AND m.campana_id = ?",
            [$movimientoId, $campanaId]
        );
    }

    // -----------------------------------------------------------------
    // Altas y cambios del recurso
    // -----------------------------------------------------------------

    /**
     * Da de alta un recurso con su movimiento de entrada inicial.
     *
     * @param array<string, mixed> $datos
     */
    public function crear(int $campanaId, array $datos, ?int $userId = null): Recurso
    {
        $datos = $this->limpiar($datos);
        $consumible = in_array($datos['es_consumible'] ?? null, [1, '1', true, 'true', 'on'], true);
        $this->validarCodigo($campanaId, (string) ($datos['codigo_interno'] ?? ''), null);

        $cantidad = $consumible ? (int) ($datos['cantidad_total'] ?? 0) : 1;
        $datos['es_consumible'] = $consumible ? 1 : 0;
        $datos['cantidad_total'] = $cantidad;
        $datos['existencias'] = $cantidad;
        $datos['estado'] = 'disponible';
        $datos['campana_id'] = $campanaId;

        $db = Database::connection();

        $recurso = $db->transaction(function () use ($datos, $campanaId, $userId, $cantidad): Recurso {
            $recurso = Recurso::create($datos);

            RecursoMovimiento::create([
                'campana_id' => $campanaId,
                'recurso_id' => (int) $recurso->getKey(),
                'tipo' => 'entrada',
                'cantidad' => $cantidad,
                'user_id' => $userId,
                'estado_resultante' => 'disponible',
                'existencias_resultantes' => $cantidad,
                'observaciones' => 'Alta en el inventario',
            ]);

            return $recurso;
        });

        Auditoria::registrar('logistica.recurso.crear', 'recurso', (int) $recurso->getKey(), [
            'campana_id' => $campanaId,
            'codigo' => $datos['codigo_interno'],
        ]);

        return $recurso;
    }

    /**
     * Edita los datos descriptivos. El estado y las existencias solo cambian con movimientos.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId = null): ?array
    {
        $recurso = $this->modelo($campanaId, $id);

        if ($recurso === null) {
            return null;
        }

        $datos = array_intersect_key($this->limpiar($datos), array_flip(['nombre', 'tipo', 'codigo_interno', 'serial', 'valor_estimado', 'ubicacion', 'notas']));
        $this->validarCodigo($campanaId, (string) ($datos['codigo_interno'] ?? $recurso->getAttribute('codigo_interno')), $id);
        $recurso->update($datos);

        Auditoria::registrar('logistica.recurso.actualizar', 'recurso', $id, ['campana_id' => $campanaId, 'campos' => array_keys($datos)]);

        return $this->obtener($campanaId, $id);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function limpiar(array $datos): array
    {
        return array_map(static fn (mixed $v): mixed => LogisticaSupport::limpiar($v), $datos);
    }

    private function modelo(int $campanaId, int $id): ?Recurso
    {
        $r = Recurso::query()->where('id', '=', $id)->where('campana_id', '=', $campanaId)->first();

        return $r instanceof Recurso ? $r : null;
    }

    private function validarCodigo(int $campanaId, string $codigo, ?int $ignorarId): void
    {
        if ($codigo === '') {
            throw new ValidationException(['codigo_interno' => ['El codigo interno es obligatorio.']]);
        }

        $repetido = Database::connection()->selectOne(
            'SELECT `id` FROM `recursos` WHERE `campana_id` = ? AND `codigo_interno` = ? AND `id` <> ? LIMIT 1',
            [$campanaId, $codigo, $ignorarId ?? 0]
        );

        if ($repetido !== null) {
            throw new ValidationException(['codigo_interno' => ["Ya hay un recurso con el codigo {$codigo} en esta campana."]]);
        }
    }

    // -----------------------------------------------------------------
    // Movimientos
    // -----------------------------------------------------------------

    /**
     * Registra un movimiento y actualiza estado y existencias en la misma transaccion (con la fila bloqueada).
     * Reglas: no se presta lo que no esta disponible ni se entrega mas de lo que hay; un 422 explica por que.
     *
     * @param array<string, mixed> $datos ver reglasMovimiento()
     * @return array{recurso: array<string, mixed>, movimiento_id: int}|null null si el recurso no es de la campana
     */
    public function registrarMovimiento(int $campanaId, int $recursoId, array $datos, ?int $userId): ?array
    {
        $datos = $this->limpiar($datos);
        $tipo = (string) ($datos['tipo'] ?? '');

        if (!in_array($tipo, self::MOVIMIENTOS, true)) {
            throw new ValidationException(['tipo' => ['Tipo de movimiento no valido.']]);
        }

        $db = Database::connection();

        $movimientoId = $db->transaction(function () use ($db, $campanaId, $recursoId, $datos, $tipo, $userId): ?int {
            $r = $db->selectOne('SELECT * FROM `recursos` WHERE `id` = ? AND `campana_id` = ? FOR UPDATE', [$recursoId, $campanaId]);

            if ($r === null) {
                return null;
            }

            $consumible = (int) $r['es_consumible'] === 1;
            $estado = (string) $r['estado'];
            $existencias = (int) $r['existencias'];
            $total = (int) $r['cantidad_total'];
            $cantidad = isset($datos['cantidad']) ? (int) $datos['cantidad'] : 1;
            $observaciones = isset($datos['observaciones']) ? (string) $datos['observaciones'] : null;

            if (!$consumible && $cantidad !== 1 && $tipo !== 'ajuste') {
                throw new ValidationException(['cantidad' => ['Este recurso es una unidad unica: la cantidad es 1.']]);
            }

            if ($tipo !== 'ajuste' && $cantidad < 1) {
                throw new ValidationException(['cantidad' => ['La cantidad debe ser al menos 1.']]);
            }

            $nuevoEstado = $estado;
            $prestamoId = null;
            $this->referencias($campanaId, $datos);

            switch ($tipo) {
                case 'entrada':
                    if ($consumible) {
                        $existencias += $cantidad;
                        $total += $cantidad;
                    } else {
                        $this->exigirEstado($estado, ['danado', 'perdido', 'no_devuelto'], 'Solo ingresa de nuevo un equipo danado, perdido o no devuelto (por ejemplo, reparado o encontrado). Este esta ' . $estado . '.');
                        $nuevoEstado = 'disponible';
                        $existencias = 1;
                    }

                    break;

                case 'prestamo':
                    if ($consumible) {
                        throw new ValidationException(['tipo' => ['Un consumible no se presta: usa "Entrega de consumible".']]);
                    }

                    $this->exigirEstado($estado, self::PRESTABLES, "No se puede prestar: el equipo esta {$estado}.");
                    $datos = $this->completarResponsable($datos);
                    $this->exigirResponsable($datos);
                    $compromiso = $datos['fecha_compromiso_devolucion'] ?? null;

                    if (is_string($compromiso) && $compromiso < Dates::today()) {
                        throw new ValidationException(['fecha_compromiso_devolucion' => ['La fecha de compromiso no puede ser anterior a hoy.']]);
                    }

                    // Con fecha de compromiso es un prestamo; sin ella, una asignacion para toda la jornada.
                    $nuevoEstado = is_string($compromiso) ? 'prestado' : 'asignado';
                    $existencias = 0;

                    break;

                case 'entrega_consumible':
                    if (!$consumible) {
                        throw new ValidationException(['tipo' => ['Esta es una unidad unica: usa "Prestamo".']]);
                    }

                    if ($cantidad > $existencias) {
                        throw new ValidationException(['cantidad' => ["Solo hay {$existencias} en existencia y se piden {$cantidad}."]]);
                    }

                    $datos = $this->completarResponsable($datos);
                    $this->exigirResponsable($datos);
                    $existencias -= $cantidad;

                    break;

                case 'devolucion':
                    if ($consumible) {
                        if ($existencias + $cantidad > $total) {
                            throw new ValidationException(['cantidad' => ["No se puede devolver mas de lo registrado: hay {$existencias} en bodega de {$total}."]]);
                        }

                        $existencias += $cantidad;
                    } else {
                        $this->exigirEstado($estado, self::FUERA, "No hay nada que devolver: el equipo esta {$estado}.");
                        $ultimo = $db->selectOne("SELECT MAX(`id`) AS id FROM `recurso_movimientos` WHERE `recurso_id` = ? AND `tipo` = 'prestamo'", [$recursoId]);
                        $prestamoId = $ultimo === null || $ultimo['id'] === null ? null : (int) $ultimo['id'];
                        $nuevoEstado = 'devuelto';
                        $existencias = 1;
                    }

                    break;

                case 'ajuste':
                    if (!$consumible) {
                        throw new ValidationException(['tipo' => ['El ajuste de existencias es solo para consumibles. En un equipo usa danado, perdido o baja.']]);
                    }

                    if ($observaciones === null) {
                        throw new ValidationException(['observaciones' => ['Explica el motivo del ajuste (por ejemplo, el conteo fisico).']]);
                    }

                    // La cantidad es el conteo fisico: las existencias pasan a ser ese numero.
                    $total = $total - $existencias + $cantidad;
                    $existencias = $cantidad;

                    break;

                case 'dano':
                case 'perdida':
                    if ($observaciones === null) {
                        throw new ValidationException(['observaciones' => ['Describe que paso (donde, cuando y con quien estaba).']]);
                    }

                    if ($consumible) {
                        if ($cantidad > $existencias) {
                            throw new ValidationException(['cantidad' => ["Solo hay {$existencias} en existencia y se reportan {$cantidad}."]]);
                        }

                        $existencias -= $cantidad;
                        $total = max(0, $total - $cantidad);
                    } else {
                        $permitidos = array_merge(self::PRESTABLES, ['prestado', 'asignado']);

                        if ($tipo === 'perdida') {
                            $permitidos[] = 'no_devuelto';
                        }

                        $this->exigirEstado($estado, $permitidos, "No se puede reportar: el equipo esta {$estado}.");
                        $nuevoEstado = $tipo === 'dano' ? 'danado' : 'perdido';
                        $existencias = 0;
                    }

                    break;

                case 'baja':
                    if ($consumible) {
                        if ($cantidad > $existencias) {
                            throw new ValidationException(['cantidad' => ["Solo hay {$existencias} en existencia y se dan de baja {$cantidad}."]]);
                        }

                        $existencias -= $cantidad;
                        $total = max(0, $total - $cantidad);
                    } else {
                        $this->exigirEstado($estado, array_merge(self::PRESTABLES, ['danado', 'perdido', 'no_devuelto']), "No se puede dar de baja: el equipo esta {$estado}. Primero se devuelve.");
                        $nuevoEstado = 'baja';
                        $existencias = 0;
                    }

                    break;

                case 'no_devuelto':
                    if ($consumible) {
                        throw new ValidationException(['tipo' => ['Un consumible no se devuelve; no aplica "no devuelto".']]);
                    }

                    $this->exigirEstado($estado, ['prestado', 'asignado'], "Solo se marca como no devuelto un equipo prestado o asignado (esta {$estado}).");
                    $nuevoEstado = 'no_devuelto';

                    break;
            }

            $campos = ['existencias' => $existencias, 'cantidad_total' => $total, 'estado' => $nuevoEstado];
            Recurso::find($recursoId)?->update($campos);

            $movimiento = RecursoMovimiento::create([
                'campana_id' => $campanaId,
                'recurso_id' => $recursoId,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'user_id' => $userId,
                'responsable_user_id' => $datos['responsable_user_id'] ?? null,
                'responsable_nombre' => $datos['responsable_nombre'] ?? null,
                'responsable_documento' => $datos['responsable_documento'] ?? null,
                'responsable_telefono' => $datos['responsable_telefono'] ?? null,
                'testigo_user_id' => $datos['testigo_user_id'] ?? null,
                'puesto_votacion_id' => $datos['puesto_votacion_id'] ?? null,
                'evento_id' => $datos['evento_id'] ?? null,
                'ruta_id' => $datos['ruta_id'] ?? null,
                'fecha_compromiso_devolucion' => $tipo === 'prestamo' ? ($datos['fecha_compromiso_devolucion'] ?? null) : null,
                'prestamo_id' => $prestamoId,
                'estado_resultante' => $nuevoEstado,
                'existencias_resultantes' => $existencias,
                'observaciones' => $observaciones,
            ]);

            return (int) $movimiento->getKey();
        });

        if ($movimientoId === null) {
            return null;
        }

        Auditoria::registrar('logistica.recurso.' . $tipo, 'recurso', $recursoId, [
            'campana_id' => $campanaId,
            'movimiento_id' => $movimientoId,
            'cantidad' => $datos['cantidad'] ?? 1,
        ]);

        return ['recurso' => $this->obtener($campanaId, $recursoId) ?? [], 'movimiento_id' => $movimientoId];
    }

    /** @param list<string> $permitidos */
    private function exigirEstado(string $estado, array $permitidos, string $mensaje): void
    {
        if (!in_array($estado, $permitidos, true)) {
            throw new ValidationException(['estado' => [$mensaje]]);
        }
    }

    /**
     * Si se eligio un usuario como responsable, completa nombre, documento y telefono con los suyos.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function completarResponsable(array $datos): array
    {
        if (($datos['responsable_user_id'] ?? null) === null) {
            return $datos;
        }

        $u = Database::connection()->selectOne(
            "SELECT CONCAT_WS(' ', first_name, last_name) AS nombre, document_number, phone FROM `users` WHERE `id` = ?",
            [(int) $datos['responsable_user_id']]
        );

        if ($u !== null) {
            $datos['responsable_nombre'] ??= (string) $u['nombre'];
            $datos['responsable_documento'] ??= $u['document_number'] === null ? null : mb_substr((string) $u['document_number'], 0, 20);
            $datos['responsable_telefono'] ??= $u['phone'] === null ? null : mb_substr((string) $u['phone'], 0, 20);
        }

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function exigirResponsable(array $datos): void
    {
        if (($datos['responsable_nombre'] ?? null) === null) {
            throw new ValidationException(['responsable_nombre' => ['Indica quien recibe: elige un usuario o escribe su nombre.']]);
        }
    }

    /**
     * Comprueba que usuarios, puesto, evento y ruta del movimiento existan y sean de la campana.
     *
     * @param array<string, mixed> $datos
     */
    private function referencias(int $campanaId, array $datos): void
    {
        $db = Database::connection();

        foreach (['responsable_user_id', 'testigo_user_id'] as $campo) {
            if (($datos[$campo] ?? null) === null) {
                continue;
            }

            $ok = $db->selectOne(
                'SELECT 1 AS ok FROM `campana_user` WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 1',
                [$campanaId, (int) $datos[$campo]]
            );

            if ($ok === null) {
                throw new ValidationException([$campo => ['Ese usuario no pertenece a esta campana.']]);
            }
        }

        if (($datos['puesto_votacion_id'] ?? null) !== null
            && $db->selectOne('SELECT 1 AS ok FROM `puestos_votacion` WHERE `id` = ?', [(int) $datos['puesto_votacion_id']]) === null) {
            throw new ValidationException(['puesto_votacion_id' => ['El puesto de votacion no existe.']]);
        }

        foreach (['evento_id' => ['eventos', 'El evento'], 'ruta_id' => ['rutas_transporte', 'La ruta']] as $campo => [$tabla, $etiqueta]) {
            if (($datos[$campo] ?? null) !== null
                && $db->selectOne("SELECT 1 AS ok FROM `{$tabla}` WHERE `id` = ? AND `campana_id` = ?", [(int) $datos[$campo], $campanaId]) === null) {
                throw new ValidationException([$campo => ["{$etiqueta} no existe en esta campana."]]);
            }
        }
    }

    // -----------------------------------------------------------------
    // CSV
    // -----------------------------------------------------------------

    /**
     * Inventario completo en CSV (UTF-8 con BOM, formulas neutralizadas).
     *
     * @param array<string, mixed> $filtros
     */
    public function exportarCsv(int $campanaId, array $filtros, ?int $userId = null): string
    {
        [$donde, $bind] = $this->condiciones($campanaId, $filtros);
        $filas = array_map($this->conVencimiento(...), Database::connection()->select(
            $this->seleccion() . ' FROM `recursos` r WHERE ' . implode(' AND ', $donde) . ' ORDER BY r.nombre ASC, r.codigo_interno ASC LIMIT 50000',
            $bind
        ));

        $csv = $this->csv(
            ['Codigo', 'Nombre', 'Tipo', 'Serial', 'Consumible', 'Cantidad total', 'Existencias', 'Estado', 'Valor estimado', 'Ubicacion', 'Ultimo responsable', 'Compromiso de devolucion', 'Vencido'],
            array_map(static fn (array $f): array => [
                $f['codigo_interno'], $f['nombre'], $f['tipo'], $f['serial'] ?? '', (int) $f['es_consumible'] === 1 ? 'Si' : 'No',
                $f['cantidad_total'], $f['existencias'], $f['estado'], $f['valor_estimado'] ?? '', $f['ubicacion'] ?? '',
                $f['fuera'] ? ($f['ultimo_responsable'] ?? '') : '', $f['fuera'] && $f['fecha_compromiso'] !== null ? substr((string) $f['fecha_compromiso'], 0, 10) : '',
                $f['vencido'] ? 'Si' : 'No',
            ], $filas)
        );

        Auditoria::registrar('logistica.recurso.exportar', 'recurso', null, ['campana_id' => $campanaId, 'filas' => count($filas)]);

        return $csv;
    }

    /** Equipos pendientes de devolver en CSV. */
    public function exportarPendientesCsv(int $campanaId, ?int $userId = null): string
    {
        $filas = $this->pendientes($campanaId);
        $csv = $this->csv(
            ['Codigo', 'Equipo', 'Estado', 'Responsable', 'Documento', 'Telefono', 'Puesto', 'Compromiso de devolucion', 'Vencido', 'Dias de atraso'],
            array_map(static fn (array $f): array => [
                $f['codigo_interno'], $f['nombre'], $f['estado'], $f['responsable_nombre'] ?? '', $f['responsable_documento'] ?? '',
                $f['responsable_telefono'] ?? '', $f['puesto_nombre'] ?? '',
                $f['fecha_compromiso'] === null ? '' : substr((string) $f['fecha_compromiso'], 0, 10), $f['vencido'] ? 'Si' : 'No', $f['dias_vencido'],
            ], $filas)
        );

        Auditoria::registrar('logistica.recurso.exportar_pendientes', 'recurso', null, ['campana_id' => $campanaId, 'filas' => count($filas)]);

        return $csv;
    }

    /**
     * @param list<string> $encabezado
     * @param list<list<mixed>> $filas
     */
    private function csv(array $encabezado, array $filas): string
    {
        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, $encabezado);

        foreach ($filas as $fila) {
            fputcsv($salida, ExportSeguro::fila($fila));
        }

        rewind($salida);
        $contenido = (string) stream_get_contents($salida);
        fclose($salida);

        return $contenido;
    }
}
