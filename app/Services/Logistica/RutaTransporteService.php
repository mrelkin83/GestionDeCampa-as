<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\ValidationException;
use App\Models\Conductor;
use App\Models\PuntoEncuentro;
use App\Models\RutaParada;
use App\Models\RutaTransporte;
use App\Models\Vehiculo;
use App\Models\ViajeTransporte;
use App\Services\Auditoria;

/**
 * Rutas de transporte del dia D: vehiculo + conductor + puesto destino + paradas ordenadas + viajes reales.
 *
 * Regla central: un vehiculo y un conductor no pueden estar en dos rutas NO canceladas que se solapen en
 * fecha y hora (error 422 con el nombre de la ruta en conflicto). Una ruta que empieza justo cuando otra
 * termina no se considera solapada.
 */
final class RutaTransporteService
{
    public const ESTADOS = ['planeada', 'en_curso', 'finalizada', 'cancelada'];

    /** Transiciones permitidas del estado de una ruta. */
    public const TRANSICIONES = [
        'planeada' => ['en_curso', 'cancelada'],
        'en_curso' => ['finalizada', 'cancelada'],
        'finalizada' => [],
        'cancelada' => ['planeada'],
    ];

    /** Estados en los que aun se puede editar la ruta y sus paradas. */
    private const EDITABLES = ['planeada', 'en_curso'];

    /** @return array<string, string|list<string>> */
    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'fecha' => 'required|' . LogisticaSupport::REGLA_FECHA,
            'vehiculo_id' => 'required|integer',
            'conductor_id' => 'required|integer',
            'coordinador_user_id' => 'nullable|integer',
            'puesto_votacion_id' => 'required|integer|exists:puestos_votacion,id',
            'hora_inicio' => 'required|' . LogisticaSupport::REGLA_HORA,
            'hora_fin' => 'required|' . LogisticaSupport::REGLA_HORA,
            'election_id' => 'nullable|integer|exists:elections,id',
            'notas' => 'nullable|string|max:2000',
        ];
    }

    /** @return array<string, string|list<string>> */
    public function reglasViaje(): array
    {
        return [
            'salida_at' => 'nullable|string|max:25',
            'llegada_at' => 'nullable|string|max:25',
            'pasajeros' => 'required|integer|min:0|max:1000',
            'observaciones' => 'nullable|string|max:500',
        ];
    }

    // -----------------------------------------------------------------
    // Consulta
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $filtros fecha (Y-m-d), estado, puesto_id, q
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $donde = ['r.campana_id = ?'];
        $bind = [$campanaId];

        $fecha = (string) ($filtros['fecha'] ?? '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1) {
            $donde[] = 'r.fecha = ?';
            $bind[] = $fecha;
        }

        $estado = (string) ($filtros['estado'] ?? '');

        if (in_array($estado, self::ESTADOS, true)) {
            $donde[] = 'r.estado = ?';
            $bind[] = $estado;
        }

        if ((int) ($filtros['puesto_id'] ?? 0) > 0) {
            $donde[] = 'r.puesto_votacion_id = ?';
            $bind[] = (int) $filtros['puesto_id'];
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(r.nombre LIKE ? OR v.placa LIKE ? OR c.nombre LIKE ?)';
            array_push($bind, $like, $like, $like);
        }

        $where = implode(' AND ', $donde);
        $db = Database::connection();
        $desde = 'FROM `rutas_transporte` r
            JOIN `vehiculos` v ON v.id = r.vehiculo_id
            JOIN `conductores` c ON c.id = r.conductor_id
            JOIN `puestos_votacion` p ON p.id = r.puesto_votacion_id';

        $total = (int) ($db->selectOne("SELECT COUNT(*) AS n {$desde} WHERE {$where}", $bind)['n'] ?? 0);
        $porPagina = max(1, min($porPagina, 200));
        $pagina = max(1, $pagina);

        $filas = $db->select(
            "SELECT r.id, r.nombre, r.fecha, r.hora_inicio, r.hora_fin, r.estado, r.puesto_votacion_id,
                    v.placa, v.tipo AS vehiculo_tipo, v.capacidad_pasajeros, c.nombre AS conductor_nombre,
                    p.nombre AS puesto_nombre,
                    (SELECT COUNT(*) FROM `ruta_paradas` rp WHERE rp.ruta_id = r.id) AS paradas,
                    (SELECT COALESCE(SUM(vt.pasajeros), 0) FROM `viajes_transporte` vt WHERE vt.ruta_id = r.id) AS pasajeros_movidos
             {$desde} WHERE {$where}
             ORDER BY r.fecha DESC, r.hora_inicio ASC, r.id ASC
             LIMIT {$porPagina} OFFSET " . (($pagina - 1) * $porPagina),
            $bind
        );

        $ultima = (int) max(1, (int) ceil($total / $porPagina));

        return [
            'data' => $filas,
            'meta' => [
                'current_page' => $pagina,
                'per_page' => $porPagina,
                'total' => $total,
                'last_page' => $ultima,
                'from' => $total === 0 ? 0 : (($pagina - 1) * $porPagina) + 1,
                'to' => min($pagina * $porPagina, $total),
            ],
        ];
    }

    /**
     * Ruta completa (para el detalle y la hoja de ruta): vehiculo, conductor, coordinador, puesto, paradas
     * con su responsable y viajes. null si no es de esta campana.
     *
     * @return array<string, mixed>|null
     */
    public function obtener(int $campanaId, int $id): ?array
    {
        $db = Database::connection();
        $ruta = $db->selectOne(
            'SELECT r.*, p.nombre AS puesto_nombre, p.direccion AS puesto_direccion, m.nombre AS puesto_municipio,
                    u.first_name AS coordinador_nombre, u.last_name AS coordinador_apellido, u.phone AS coordinador_telefono
             FROM `rutas_transporte` r
             JOIN `puestos_votacion` p ON p.id = r.puesto_votacion_id
             LEFT JOIN `municipios` m ON m.id = p.municipio_id
             LEFT JOIN `users` u ON u.id = r.coordinador_user_id
             WHERE r.id = ? AND r.campana_id = ?',
            [$id, $campanaId]
        );

        if ($ruta === null) {
            return null;
        }

        $vehiculo = Vehiculo::find((int) $ruta['vehiculo_id']);
        $conductor = Conductor::find((int) $ruta['conductor_id']);
        $fecha = substr((string) $ruta['fecha'], 0, 10);

        $ruta['vehiculo'] = $vehiculo?->toArray();
        $ruta['conductor'] = $conductor?->toArray();
        $ruta['avisos'] = array_merge(
            $vehiculo === null ? [] : VehiculoService::avisos($vehiculo, $fecha),
            $conductor === null ? [] : ConductorService::avisos($conductor, $fecha)
        );
        $ruta['coordinador_completo'] = trim((string) ($ruta['coordinador_nombre'] ?? '') . ' ' . (string) ($ruta['coordinador_apellido'] ?? ''));
        $ruta['paradas'] = $db->select(
            'SELECT rp.id, rp.orden, rp.hora_estimada, rp.punto_encuentro_id, pe.nombre, pe.direccion, pe.barrio_vereda,
                    pe.responsable_nombre, pe.responsable_telefono, pe.latitud, pe.longitud
             FROM `ruta_paradas` rp JOIN `puntos_encuentro` pe ON pe.id = rp.punto_encuentro_id
             WHERE rp.ruta_id = ? ORDER BY rp.orden ASC, rp.id ASC',
            [$id]
        );
        $ruta['viajes'] = $db->select(
            'SELECT vt.id, vt.salida_at, vt.llegada_at, vt.pasajeros, vt.observaciones
             FROM `viajes_transporte` vt WHERE vt.ruta_id = ? ORDER BY vt.salida_at ASC, vt.id ASC',
            [$id]
        );
        $ruta['pasajeros_movidos'] = array_sum(array_map(static fn (array $v): int => (int) $v['pasajeros'], $ruta['viajes']));
        $ruta['transiciones'] = self::TRANSICIONES[(string) $ruta['estado']] ?? [];

        return $ruta;
    }

    // -----------------------------------------------------------------
    // Altas y cambios
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $datos
     * @return array{ruta: Model, advertencias: list<string>}
     */
    public function crear(int $campanaId, array $datos, ?int $userId = null): array
    {
        $datos = $this->normalizar($datos);
        $this->validar($campanaId, $datos, null, 'planeada');

        $ruta = RutaTransporte::create($datos + ['campana_id' => $campanaId, 'estado' => 'planeada']);

        Auditoria::registrar('logistica.ruta.crear', 'ruta_transporte', (int) $ruta->getKey(), [
            'campana_id' => $campanaId,
            'fecha' => $datos['fecha'],
        ]);

        return ['ruta' => $ruta, 'advertencias' => $this->advertencias($datos)];
    }

    /**
     * @param array<string, mixed> $datos
     * @return array{ruta: Model, advertencias: list<string>}|null null si no es de esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId = null): ?array
    {
        $ruta = $this->modelo($campanaId, $id);

        if ($ruta === null) {
            return null;
        }

        $estado = (string) $ruta->getAttribute('estado');

        if (!in_array($estado, self::EDITABLES, true)) {
            throw new ValidationException(['_' => ["Una ruta {$estado} ya no se puede editar."]]);
        }

        $datos = $this->normalizar($datos);
        $this->validar($campanaId, $datos, $id, $estado);

        $ruta->update($datos);

        Auditoria::registrar('logistica.ruta.actualizar', 'ruta_transporte', $id, [
            'campana_id' => $campanaId,
            'campos' => array_keys($datos),
        ]);

        return ['ruta' => $ruta, 'advertencias' => $this->advertencias($datos)];
    }

    /** @return Model|null null si no es de esta campana */
    public function cambiarEstado(int $campanaId, int $id, string $nuevo, ?int $userId = null): ?Model
    {
        $ruta = $this->modelo($campanaId, $id);

        if ($ruta === null) {
            return null;
        }

        $actual = (string) $ruta->getAttribute('estado');

        if ($actual === $nuevo) {
            return $ruta;
        }

        if (!in_array($nuevo, self::TRANSICIONES[$actual] ?? [], true)) {
            throw new ValidationException(['estado' => ["No se puede pasar una ruta de {$actual} a {$nuevo}."]]);
        }

        // Reactivar una ruta cancelada vuelve a ocupar el vehiculo y el conductor: se revisa el solapamiento.
        if ($actual === 'cancelada') {
            $this->validarSolapamiento(
                $campanaId,
                substr((string) $ruta->getAttribute('fecha'), 0, 10),
                (string) $ruta->getAttribute('hora_inicio'),
                (string) $ruta->getAttribute('hora_fin'),
                (int) $ruta->getAttribute('vehiculo_id'),
                (int) $ruta->getAttribute('conductor_id'),
                $id
            );
        }

        $ruta->update(['estado' => $nuevo]);

        Auditoria::registrar('logistica.ruta.estado', 'ruta_transporte', $id, [
            'campana_id' => $campanaId,
            'de' => $actual,
            'a' => $nuevo,
        ]);

        return $ruta;
    }

    // -----------------------------------------------------------------
    // Paradas
    // -----------------------------------------------------------------

    public function agregarParada(int $campanaId, int $rutaId, int $puntoId, ?string $horaEstimada = null): ?Model
    {
        $ruta = $this->modeloEditable($campanaId, $rutaId);

        if ($ruta === null) {
            return null;
        }

        $punto = PuntoEncuentro::query()->where('id', '=', $puntoId)->where('campana_id', '=', $campanaId)->first();

        if (!$punto instanceof Model || (string) $punto->getAttribute('estado') !== 'activo') {
            throw new ValidationException(['punto_encuentro_id' => ['Ese punto de encuentro no existe o esta inactivo.']]);
        }

        if (RutaParada::query()->where('ruta_id', '=', $rutaId)->where('punto_encuentro_id', '=', $puntoId)->exists()) {
            throw new ValidationException(['punto_encuentro_id' => ['Ese punto ya es una parada de esta ruta.']]);
        }

        $hora = $this->horaOpcional($horaEstimada, 'hora_estimada');
        $siguiente = (int) (Database::connection()->selectOne(
            'SELECT COALESCE(MAX(`orden`), 0) + 1 AS n FROM `ruta_paradas` WHERE `ruta_id` = ?',
            [$rutaId]
        )['n'] ?? 1);

        $parada = RutaParada::create([
            'campana_id' => $campanaId,
            'ruta_id' => $rutaId,
            'punto_encuentro_id' => $puntoId,
            'orden' => $siguiente,
            'hora_estimada' => $hora,
        ]);

        Auditoria::registrar('logistica.ruta.parada_agregar', 'ruta_transporte', $rutaId, [
            'campana_id' => $campanaId,
            'punto_encuentro_id' => $puntoId,
        ]);

        return $parada;
    }

    public function quitarParada(int $campanaId, int $rutaId, int $paradaId): bool
    {
        if ($this->modeloEditable($campanaId, $rutaId) === null) {
            return false;
        }

        $borradas = Database::connection()->affectingStatement(
            'DELETE FROM `ruta_paradas` WHERE `id` = ? AND `ruta_id` = ? AND `campana_id` = ?',
            [$paradaId, $rutaId, $campanaId]
        );

        if ($borradas === 0) {
            return false;
        }

        $this->renumerar($rutaId);

        Auditoria::registrar('logistica.ruta.parada_quitar', 'ruta_transporte', $rutaId, [
            'campana_id' => $campanaId,
            'parada_id' => $paradaId,
        ]);

        return true;
    }

    /** Sube o baja una parada intercambiando su orden con la vecina. $direccion: 'subir' | 'bajar'. */
    public function moverParada(int $campanaId, int $rutaId, int $paradaId, string $direccion): bool
    {
        if (!in_array($direccion, ['subir', 'bajar'], true)) {
            throw new ValidationException(['direccion' => ['La direccion debe ser subir o bajar.']]);
        }

        if ($this->modeloEditable($campanaId, $rutaId) === null) {
            return false;
        }

        $db = Database::connection();

        $movida = (bool) $db->transaction(function () use ($db, $rutaId, $paradaId, $direccion): bool {
            $ids = array_map('intval', array_column($db->select(
                'SELECT `id` FROM `ruta_paradas` WHERE `ruta_id` = ? ORDER BY `orden`, `id` FOR UPDATE',
                [$rutaId]
            ), 'id'));

            $pos = array_search($paradaId, $ids, true);

            if ($pos === false) {
                return false;
            }

            $otro = $direccion === 'subir' ? $pos - 1 : $pos + 1;

            if ($otro >= 0 && $otro < count($ids)) {
                [$ids[$pos], $ids[$otro]] = [$ids[$otro], $ids[$pos]];
            }

            foreach ($ids as $i => $idParada) {
                $db->affectingStatement('UPDATE `ruta_paradas` SET `orden` = ?, `updated_at` = ? WHERE `id` = ?', [$i + 1, Dates::nowString(), $idParada]);
            }

            return true;
        });

        if ($movida) {
            Auditoria::registrar('logistica.ruta.parada_mover', 'ruta_transporte', $rutaId, [
                'campana_id' => $campanaId,
                'parada_id' => $paradaId,
                'direccion' => $direccion,
            ]);
        }

        return $movida;
    }

    // -----------------------------------------------------------------
    // Viajes (despachos reales)
    // -----------------------------------------------------------------

    /**
     * Registra la salida de un viaje (y, opcionalmente, su llegada). Si la ruta estaba planeada pasa a en_curso.
     *
     * @param array<string, mixed> $datos salida_at, llegada_at, pasajeros, observaciones
     */
    public function registrarViaje(int $campanaId, int $rutaId, array $datos, ?int $userId): ?Model
    {
        $ruta = $this->modelo($campanaId, $rutaId);

        if ($ruta === null) {
            return null;
        }

        $estado = (string) $ruta->getAttribute('estado');

        if (!in_array($estado, self::EDITABLES, true)) {
            throw new ValidationException(['_' => ["No se pueden registrar viajes en una ruta {$estado}."]]);
        }

        $salida = $this->fechaHora($datos['salida_at'] ?? null, 'salida_at') ?? Dates::nowString();
        $llegada = $this->fechaHora($datos['llegada_at'] ?? null, 'llegada_at');
        $pasajeros = (int) ($datos['pasajeros'] ?? 0);

        if ($llegada !== null && $llegada < $salida) {
            throw new ValidationException(['llegada_at' => ['La llegada no puede ser anterior a la salida.']]);
        }

        $this->validarCapacidad((int) $ruta->getAttribute('vehiculo_id'), $pasajeros);

        $viaje = ViajeTransporte::create([
            'campana_id' => $campanaId,
            'ruta_id' => $rutaId,
            'salida_at' => $salida,
            'llegada_at' => $llegada,
            'pasajeros' => $pasajeros,
            'observaciones' => LogisticaSupport::limpiar($datos['observaciones'] ?? null),
            'registrado_por' => $userId,
        ]);

        if ($estado === 'planeada') {
            $ruta->update(['estado' => 'en_curso']);
            Auditoria::registrar('logistica.ruta.estado', 'ruta_transporte', $rutaId, [
                'campana_id' => $campanaId, 'de' => 'planeada', 'a' => 'en_curso', 'motivo' => 'primer viaje',
            ]);
        }

        Auditoria::registrar('logistica.viaje.registrar', 'viaje_transporte', (int) $viaje->getKey(), [
            'campana_id' => $campanaId,
            'ruta_id' => $rutaId,
            'pasajeros' => $pasajeros,
        ]);

        return $viaje;
    }

    /**
     * Registra la llegada de un viaje ya despachado (y puede corregir pasajeros y observaciones).
     *
     * @param array<string, mixed> $datos llegada_at, pasajeros, observaciones
     */
    public function registrarLlegada(int $campanaId, int $viajeId, array $datos, ?int $userId = null): ?Model
    {
        $viaje = ViajeTransporte::query()->where('id', '=', $viajeId)->where('campana_id', '=', $campanaId)->first();

        if (!$viaje instanceof Model) {
            return null;
        }

        $llegada = $this->fechaHora($datos['llegada_at'] ?? null, 'llegada_at') ?? Dates::nowString();

        if ($llegada < (string) $viaje->getAttribute('salida_at')) {
            throw new ValidationException(['llegada_at' => ['La llegada no puede ser anterior a la salida.']]);
        }

        $cambios = ['llegada_at' => $llegada];

        if (array_key_exists('pasajeros', $datos) && $datos['pasajeros'] !== null && $datos['pasajeros'] !== '') {
            $ruta = $this->modelo($campanaId, (int) $viaje->getAttribute('ruta_id'));
            $this->validarCapacidad((int) ($ruta?->getAttribute('vehiculo_id') ?? 0), (int) $datos['pasajeros']);
            $cambios['pasajeros'] = (int) $datos['pasajeros'];
        }

        if (array_key_exists('observaciones', $datos)) {
            $cambios['observaciones'] = LogisticaSupport::limpiar($datos['observaciones']);
        }

        $viaje->update($cambios);

        Auditoria::registrar('logistica.viaje.llegada', 'viaje_transporte', $viajeId, [
            'campana_id' => $campanaId,
            'ruta_id' => (int) $viaje->getAttribute('ruta_id'),
        ]);

        return $viaje;
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    private function modelo(int $campanaId, int $id): ?Model
    {
        $ruta = RutaTransporte::query()->where('id', '=', $id)->where('campana_id', '=', $campanaId)->first();

        return $ruta instanceof Model ? $ruta : null;
    }

    private function modeloEditable(int $campanaId, int $id): ?Model
    {
        $ruta = $this->modelo($campanaId, $id);

        if ($ruta === null) {
            return null;
        }

        $estado = (string) $ruta->getAttribute('estado');

        if (!in_array($estado, self::EDITABLES, true)) {
            throw new ValidationException(['_' => ["Una ruta {$estado} ya no se puede modificar."]]);
        }

        return $ruta;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        $datos = array_map(static fn (mixed $v): mixed => LogisticaSupport::limpiar($v), $datos);

        foreach (['hora_inicio', 'hora_fin'] as $campo) {
            if (isset($datos[$campo]) && is_string($datos[$campo])) {
                $datos[$campo] = LogisticaSupport::hora($datos[$campo]);
            }
        }

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function validar(int $campanaId, array $datos, ?int $ignorarId, string $estado): void
    {
        if (LogisticaSupport::hora((string) $datos['hora_fin']) <= LogisticaSupport::hora((string) $datos['hora_inicio'])) {
            throw new ValidationException(['hora_fin' => ['La hora de fin debe ser posterior a la de inicio.']]);
        }

        $vehiculo = Vehiculo::query()->where('id', '=', (int) $datos['vehiculo_id'])->where('campana_id', '=', $campanaId)->first();

        if (!$vehiculo instanceof Model || (string) $vehiculo->getAttribute('estado') !== 'activo') {
            throw new ValidationException(['vehiculo_id' => ['Ese vehiculo no existe en esta campana o esta inactivo.']]);
        }

        $conductor = Conductor::query()->where('id', '=', (int) $datos['conductor_id'])->where('campana_id', '=', $campanaId)->first();

        if (!$conductor instanceof Model || (string) $conductor->getAttribute('estado') !== 'activo') {
            throw new ValidationException(['conductor_id' => ['Ese conductor no existe en esta campana o esta inactivo.']]);
        }

        $coordinador = $datos['coordinador_user_id'] ?? null;

        if ($coordinador !== null) {
            $pertenece = Database::connection()->selectOne(
                'SELECT 1 AS ok FROM `campana_user` WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 1 LIMIT 1',
                [$campanaId, (int) $coordinador]
            );

            if ($pertenece === null) {
                throw new ValidationException(['coordinador_user_id' => ['Ese usuario no pertenece a esta campana.']]);
            }
        }

        if ($estado !== 'cancelada') {
            $this->validarSolapamiento(
                $campanaId,
                (string) $datos['fecha'],
                (string) $datos['hora_inicio'],
                (string) $datos['hora_fin'],
                (int) $datos['vehiculo_id'],
                (int) $datos['conductor_id'],
                $ignorarId
            );
        }
    }

    /** Un vehiculo o un conductor no puede estar en dos rutas no canceladas que se solapen ese dia. */
    private function validarSolapamiento(
        int $campanaId,
        string $fecha,
        string $inicio,
        string $fin,
        int $vehiculoId,
        int $conductorId,
        ?int $ignorarId
    ): void {
        $inicio = LogisticaSupport::hora(substr($inicio, 0, 8));
        $fin = LogisticaSupport::hora(substr($fin, 0, 8));

        $choques = Database::connection()->select(
            "SELECT `id`, `nombre`, `vehiculo_id`, `conductor_id`, `hora_inicio`, `hora_fin`
             FROM `rutas_transporte`
             WHERE `campana_id` = ? AND `fecha` = ? AND `estado` <> 'cancelada' AND `id` <> ?
               AND (`vehiculo_id` = ? OR `conductor_id` = ?) AND `hora_inicio` < ? AND `hora_fin` > ?",
            [$campanaId, $fecha, $ignorarId ?? 0, $vehiculoId, $conductorId, $fin, $inicio]
        );

        $errores = [];

        foreach ($choques as $c) {
            $tramo = substr((string) $c['hora_inicio'], 0, 5) . ' a ' . substr((string) $c['hora_fin'], 0, 5);

            if ((int) $c['vehiculo_id'] === $vehiculoId && !isset($errores['vehiculo_id'])) {
                $errores['vehiculo_id'] = ["El vehiculo ya esta en la ruta \"{$c['nombre']}\" de {$tramo} ese dia."];
            }

            if ((int) $c['conductor_id'] === $conductorId && !isset($errores['conductor_id'])) {
                $errores['conductor_id'] = ["El conductor ya esta en la ruta \"{$c['nombre']}\" de {$tramo} ese dia."];
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }
    }

    /**
     * Advertencias fuertes: documentos que estaran vencidos el dia de la ruta. No bloquean.
     *
     * @param array<string, mixed> $datos
     * @return list<string>
     */
    private function advertencias(array $datos): array
    {
        $fecha = (string) $datos['fecha'];
        $vehiculo = Vehiculo::find((int) $datos['vehiculo_id']);
        $conductor = Conductor::find((int) $datos['conductor_id']);
        $texto = [];

        foreach ($vehiculo === null ? [] : VehiculoService::avisos($vehiculo, $fecha) as $aviso) {
            if ($aviso['estado'] === 'vencido') {
                $texto[] = 'ADVERTENCIA: ' . $aviso['documento'] . ' del vehiculo ' . $vehiculo->getAttribute('placa')
                    . ' estara vencido el dia de la ruta (vencio el ' . $aviso['fecha'] . ').';
            }
        }

        foreach ($conductor === null ? [] : ConductorService::avisos($conductor, $fecha) as $aviso) {
            if ($aviso['estado'] === 'vencido') {
                $texto[] = 'ADVERTENCIA: la licencia de ' . $conductor->getAttribute('nombre')
                    . ' estara vencida el dia de la ruta (vencio el ' . $aviso['fecha'] . ').';
            }
        }

        return $texto;
    }

    private function validarCapacidad(int $vehiculoId, int $pasajeros): void
    {
        $vehiculo = Vehiculo::find($vehiculoId);
        $capacidad = (int) ($vehiculo?->getAttribute('capacidad_pasajeros') ?? 0);

        if ($capacidad > 0 && $pasajeros > $capacidad) {
            throw new ValidationException(['pasajeros' => ["Los pasajeros ({$pasajeros}) superan la capacidad del vehiculo ({$capacidad})."]]);
        }
    }

    private function renumerar(int $rutaId): void
    {
        $db = Database::connection();
        $ids = array_column($db->select('SELECT `id` FROM `ruta_paradas` WHERE `ruta_id` = ? ORDER BY `orden`, `id`', [$rutaId]), 'id');

        foreach ($ids as $i => $idParada) {
            $db->affectingStatement('UPDATE `ruta_paradas` SET `orden` = ? WHERE `id` = ?', [$i + 1, (int) $idParada]);
        }
    }

    private function horaOpcional(?string $hora, string $campo): ?string
    {
        $hora = $hora === null ? null : trim($hora);

        if ($hora === null || $hora === '') {
            return null;
        }

        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora) !== 1) {
            throw new ValidationException([$campo => ['La hora debe tener el formato HH:MM.']]);
        }

        return LogisticaSupport::hora($hora);
    }

    /** Acepta 'Y-m-d H:i[:s]' o 'Y-m-dTH:i[:s]' y devuelve 'Y-m-d H:i:s'. */
    private function fechaHora(mixed $valor, string $campo): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $texto = str_replace('T', ' ', trim((string) $valor));

        if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})(?::(\d{2}))?$/', $texto, $m) !== 1) {
            throw new ValidationException([$campo => ['La fecha y hora debe tener el formato AAAA-MM-DD HH:MM.']]);
        }

        return $m[1] . ' ' . $m[2] . ':' . $m[3] . ':' . ($m[4] ?? '00');
    }
}
