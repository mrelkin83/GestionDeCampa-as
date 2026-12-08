<?php

declare(strict_types=1);

namespace App\Services\CallCenter;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Models\Contacto;
use App\Services\Auditoria;
use App\Services\BajaComunicacionService;
use App\Services\ConsentimientoService;
use App\Services\Logistica\MovilizacionService;
use DateTimeImmutable;

/**
 * Cola de llamadas del operador.
 *
 * El operador pulsa "Siguiente llamada" y recibe UNA persona de las campanas de llamadas vigentes. Garantias:
 *
 *  - Sin duplicados: cada candidato se bloquea (SELECT ... FOR UPDATE sobre su fila de votantes) y se vuelve a
 *    comprobar dentro de la transaccion, de modo que dos operadores simultaneos no reciben a la misma persona.
 *  - La asignacion vence a los N minutos (config callcenter.asignacion_minutos) si no se resuelve: la persona vuelve
 *    a la cola. Un vencimiento no cuenta como intento.
 *  - Solo entra quien tiene consentimiento VIGENTE, telefono, ninguna baja del canal "llamada" y acepta el contacto
 *    telefonico (canales_preferidos vacio o con "llamada"). Es la misma regla de ConsentimientoService que usan los envios.
 *  - "Volver a llamar" respeta su fecha; un no contesto/ocupado/buzon espera callcenter.espera_reintento_minutos; el
 *    maximo de intentos resueltos es configurable. Contesto, numero errado y "no volver a llamar" cierran a la persona.
 *  - Fuera del horario configurado no asigna nada (si el operador ya tenia una llamada abierta, puede resolverla).
 *
 * El sistema NO marca ni graba llamadas: el operador llama desde su telefono.
 */
final class ColaLlamadasService
{
    public const RESULTADOS = ['contesto', 'no_contesto', 'ocupado', 'numero_errado', 'buzon', 'volver_a_llamar', 'no_volver_a_llamar'];

    /** Resultados que cierran a la persona en esa campana de llamadas. */
    public const TERMINALES = ['contesto', 'numero_errado', 'no_volver_a_llamar'];

    /** Resultados de "no hubo conversacion": se reintentan tras una espera. */
    public const REINTENTABLES = ['no_contesto', 'ocupado', 'buzon'];

    /** Resultado del contacto en el CRM (contactos.resultado) por cada resultado de llamada. */
    private const RESULTADO_CRM = [
        'contesto' => 'exitoso', 'no_contesto' => 'sin_respuesta', 'ocupado' => 'sin_respuesta', 'numero_errado' => 'sin_respuesta',
        'buzon' => 'sin_respuesta', 'volver_a_llamar' => 'pendiente', 'no_volver_a_llamar' => 'rechazado',
    ];

    private const CANDIDATOS_POR_INTENTO = 25;

    public function __construct(private readonly CampanaLlamadasService $campanas = new CampanaLlamadasService())
    {
    }

    // -----------------------------------------------------------------
    // Asignacion
    // -----------------------------------------------------------------

    /**
     * Entrega la siguiente llamada al operador.
     *
     * @return array{estado: string, llamada_id: int|null, mensaje: string}
     *   estado: asignada | reanudada (ya tenia una abierta) | fuera_de_horario | sin_campanas | sin_pendientes
     */
    public function siguiente(int $campanaId, int $userId, ?int $campanaLlamadaId = null, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= Dates::now();
        $ahoraSql = $ahora->format('Y-m-d H:i:s');

        // Si ya tiene una abierta (no vencida), esa es la siguiente: nunca se le entrega una segunda.
        $abierta = $this->abiertaDe($campanaId, $userId, $ahoraSql);

        if ($abierta !== null) {
            return ['estado' => 'reanudada', 'llamada_id' => (int) $abierta['id'], 'mensaje' => 'Tienes una llamada pendiente por resolver.'];
        }

        if (!self::dentroDeHorario($ahora)) {
            return [
                'estado' => 'fuera_de_horario', 'llamada_id' => null,
                'mensaje' => 'Fuera del horario de llamadas (' . config('callcenter.horario_inicio', '08:00') . ' a ' . config('callcenter.horario_fin', '20:00') . ').',
            ];
        }

        $vigentes = $this->campanas->vigentes($campanaId, $ahora->format('Y-m-d'), $campanaLlamadaId);

        if ($vigentes === []) {
            return ['estado' => 'sin_campanas', 'llamada_id' => null, 'mensaje' => 'No hay campanas de llamadas activas.'];
        }

        foreach ($vigentes as $cl) {
            $id = $this->asignarDe($cl, $userId, $ahora);

            if ($id !== null) {
                return ['estado' => 'asignada', 'llamada_id' => $id, 'mensaje' => 'Llamada asignada.'];
            }
        }

        return ['estado' => 'sin_pendientes', 'llamada_id' => null, 'mensaje' => 'No quedan personas por llamar en este momento.'];
    }

    /** True si la hora local esta dentro del horario permitido (inicio inclusivo, fin exclusivo). */
    public static function dentroDeHorario(DateTimeImmutable $ahora): bool
    {
        $hm = $ahora->format('H:i');
        $inicio = (string) config('callcenter.horario_inicio', '08:00');
        $fin = (string) config('callcenter.horario_fin', '20:00');

        return $hm >= $inicio && $hm < $fin;
    }

    /**
     * La llamada abierta (sin resultado y no vencida) del operador, o null.
     *
     * @return array<string, mixed>|null
     */
    public function abiertaDe(int $campanaId, int $userId, ?string $ahoraSql = null): ?array
    {
        return Database::connection()->selectOne(
            'SELECT * FROM `llamadas` WHERE `campana_id` = ? AND `user_id` = ? AND `resultado` IS NULL AND `asignacion_vence_at` > ? ORDER BY `id` LIMIT 1',
            [$campanaId, $userId, $ahoraSql ?? Dates::nowString()]
        );
    }

    /** @param array<string, mixed> $cl campana de llamadas */
    private function asignarDe(array $cl, int $userId, DateTimeImmutable $ahora): ?int
    {
        $db = Database::connection();
        $ahoraSql = $ahora->format('Y-m-d H:i:s');
        [$donde, $bind] = $this->condiciones($cl, $ahoraSql, true);

        // Candidatos fuera de transaccion (lectura simple): la comprobacion que vale es la de cada uno, bloqueado.
        $candidatos = $db->select(
            "SELECT v.`id` FROM `votantes` v WHERE {$donde} ORDER BY " . $this->orden($cl) . ', v.`id` ASC LIMIT ' . self::CANDIDATOS_POR_INTENTO,
            $bind
        );

        $minutos = max(1, (int) config('callcenter.asignacion_minutos', 15));
        $vence = $ahora->modify("+{$minutos} minutes")->format('Y-m-d H:i:s');

        foreach ($candidatos as $c) {
            $votanteId = (int) $c['id'];

            $id = $db->transaction(function () use ($db, $cl, $userId, $votanteId, $ahoraSql, $vence, $donde, $bind): ?int {
                // Primera lectura de la transaccion y BLOQUEANTE: si otro operador tiene a esta persona entre manos espera
                // a que confirme, y las lecturas siguientes (ya con instantanea nueva) ven su asignacion.
                $db->selectOne('SELECT `id` FROM `votantes` WHERE `id` = ? FOR UPDATE', [$votanteId]);

                $sigueElegible = $db->selectOne(
                    "SELECT v.`id` FROM `votantes` v WHERE v.`id` = ? AND {$donde}",
                    array_merge([$votanteId], $bind)
                );

                if ($sigueElegible === null) {
                    return null;
                }

                return $db->insert(
                    'INSERT INTO `llamadas` (`campana_id`, `campana_llamada_id`, `votante_id`, `user_id`, `asignada_at`, `asignacion_vence_at`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(int) $cl['campana_id'], (int) $cl['id'], $votanteId, $userId, $ahoraSql, $vence, $ahoraSql, $ahoraSql]
                );
            });

            if ($id !== null) {
                Auditoria::registrar('callcenter.llamada_asignada', 'llamada', $id, ['campana_id' => (int) $cl['campana_id'], 'campana_llamada_id' => (int) $cl['id']]);

                return $id;
            }
        }

        return null;
    }

    /**
     * Condiciones de elegibilidad de una persona para una campana de llamadas (alias v = votantes). Una sola fuente: las
     * usan la asignacion, la comprobacion bloqueada y la cifra de "pendientes" de la supervision.
     *
     * @param array<string, mixed> $cl
     * @param bool $conTiempo true = tambien exige "ahora": sin asignacion abierta ni espera de reintento pendiente
     * @return array{0: string, 1: list<mixed>} sql con el prefijo ya incluido y binds EN ORDEN (la ultima ? del ORDER BY va aparte)
     */
    public function condiciones(array $cl, string $ahoraSql, bool $conTiempo): array
    {
        $clId = (int) $cl['id'];
        $max = $this->maxIntentos($cl);
        $espera = max(0, (int) config('callcenter.espera_reintento_minutos', 120));
        $terminales = "'" . implode("', '", self::TERMINALES) . "'";
        $reintentables = "'" . implode("', '", self::REINTENTABLES) . "'";

        $sql = [
            'v.`campana_id` = ?',
            'v.`deleted_at` IS NULL',
            ConsentimientoService::sqlMotivoExclusion('v', 'llamada') . ' IS NULL',
            "COALESCE(NULLIF(v.`celular`, ''), NULLIF(v.`telefono`, '')) IS NOT NULL",
            "(v.`canales_preferidos` IS NULL OR JSON_LENGTH(v.`canales_preferidos`) = 0 OR JSON_CONTAINS(v.`canales_preferidos`, '\"llamada\"'))",
        ];
        $bind = [(int) $cl['campana_id']];

        if ($cl['segmento_id'] !== null) {
            $sql[] = 'EXISTS (SELECT 1 FROM `segmento_votante` sv WHERE sv.`segmento_id` = ? AND sv.`votante_id` = v.`id`)';
            $bind[] = (int) $cl['segmento_id'];
        }

        $filtros = CampanaLlamadasService::decodificarFiltros($cl['filtros'] ?? null);

        foreach (['municipio_id', 'puesto_votacion_id', 'lider_asignado_id'] as $campo) {
            if (isset($filtros[$campo])) {
                $sql[] = "v.`{$campo}` = ?";
                $bind[] = (int) $filtros[$campo];
            }
        }

        if (isset($filtros['barrio'])) {
            $sql[] = 'v.`barrio` = ?';
            $bind[] = (string) $filtros['barrio'];
        }

        if (isset($filtros['intencion_voto'])) {
            $sql[] = 'v.`intencion_voto` = ?';
            $bind[] = (string) $filtros['intencion_voto'];
        }

        // Historial en ESTA campana de llamadas.
        $sql[] = "NOT EXISTS (SELECT 1 FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IN ({$terminales}))";
        $sql[] = "(SELECT COUNT(*) FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IS NOT NULL) < {$max}";

        if ($conTiempo) {
            $sql[] = "NOT EXISTS (SELECT 1 FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IS NULL AND l.`asignacion_vence_at` > ?)";
            $bind[] = $ahoraSql;
            $sql[] = "NOT EXISTS (SELECT 1 FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IS NOT NULL"
                . " AND l.`id` = (SELECT MAX(l3.`id`) FROM `llamadas` l3 WHERE l3.`campana_llamada_id` = {$clId} AND l3.`votante_id` = v.`id` AND l3.`resultado` IS NOT NULL)"
                . " AND ((l.`resultado` = 'volver_a_llamar' AND COALESCE(l.`proxima_llamada_at`, DATE_ADD(l.`resuelta_at`, INTERVAL {$espera} MINUTE)) > ?)"
                . " OR (l.`resultado` IN ({$reintentables}) AND DATE_ADD(l.`resuelta_at`, INTERVAL {$espera} MINUTE) > ?)))";
            $bind[] = $ahoraSql;
            $bind[] = $ahoraSql;
        }

        return [implode(' AND ', $sql), $bind];
    }

    /**
     * Prioridad: 0 = devolver una llamada que se prometio (volver_a_llamar), 1 = nunca llamado, 2 = reintento.
     *
     * @param array<string, mixed> $cl
     */
    private function orden(array $cl): string
    {
        $clId = (int) $cl['id'];

        return "CASE COALESCE((SELECT l.`resultado` FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IS NOT NULL ORDER BY l.`id` DESC LIMIT 1), 'nunca')"
            . " WHEN 'volver_a_llamar' THEN 0 WHEN 'nunca' THEN 1 ELSE 2 END, "
            . "(SELECT COUNT(*) FROM `llamadas` l WHERE l.`campana_llamada_id` = {$clId} AND l.`votante_id` = v.`id` AND l.`resultado` IS NOT NULL) ASC";
    }

    /** @param array<string, mixed> $cl */
    public function maxIntentos(array $cl): int
    {
        $propio = $cl['max_intentos'] ?? null;

        return max(1, (int) ($propio !== null && $propio !== '' ? $propio : config('callcenter.max_intentos', 3)));
    }

    // -----------------------------------------------------------------
    // Pantalla del operador
    // -----------------------------------------------------------------

    /**
     * La llamada con los datos MINIMOS que el operador necesita (nombre, telefono, barrio, puesto) y su guion con los
     * campos resueltos. Solo si es del operador (nadie ve la llamada de otro) y de la campana.
     *
     * @return array<string, mixed>|null
     */
    public function detalleParaOperador(int $campanaId, int $userId, int $llamadaId): ?array
    {
        $db = Database::connection();
        $l = $db->selectOne(
            "SELECT l.*, cl.nombre AS campana_llamada, cl.guion_id,
                    v.primer_nombre, v.primer_apellido,
                    CONCAT_WS(' ', v.primer_nombre, v.segundo_nombre, v.primer_apellido, v.segundo_apellido) AS nombre_completo,
                    COALESCE(NULLIF(v.celular, ''), NULLIF(v.telefono, '')) AS telefono,
                    v.barrio, v.necesita_transporte, p.nombre AS puesto, m.nombre AS municipio
             FROM `llamadas` l
             JOIN `campanas_llamadas` cl ON cl.id = l.campana_llamada_id
             JOIN `votantes` v ON v.id = l.votante_id
             LEFT JOIN `puestos_votacion` p ON p.id = v.puesto_votacion_id
             LEFT JOIN `municipios` m ON m.id = v.municipio_id
             WHERE l.id = ? AND l.campana_id = ? AND l.user_id = ?",
            [$llamadaId, $campanaId, $userId]
        );

        if ($l === null) {
            return null;
        }

        $guion = $l['guion_id'] === null ? null : (new GuionLlamadaService())->obtener($campanaId, (int) $l['guion_id']);
        $l['guion_titulo'] = $guion['titulo'] ?? null;
        $l['guion_texto'] = $guion === null ? '' : GuionLlamadaService::resolver((string) $guion['texto'], [
            'nombre' => $l['primer_nombre'], 'apellido' => $l['primer_apellido'], 'nombre_completo' => $l['nombre_completo'],
            'municipio' => $l['municipio'], 'barrio' => $l['barrio'], 'puesto' => $l['puesto'],
        ]);
        $l['preguntas'] = $guion['preguntas'] ?? [];

        return $l;
    }

    /** Marca la hora en que el operador abrio la llamada (una sola vez). */
    public function marcarIniciada(int $llamadaId): void
    {
        $ahora = Dates::nowString();
        Database::connection()->affectingStatement(
            'UPDATE `llamadas` SET `iniciada_at` = ?, `updated_at` = ? WHERE `id` = ? AND `iniciada_at` IS NULL AND `resultado` IS NULL',
            [$ahora, $ahora, $llamadaId]
        );
    }

    /**
     * Resumen del dia del operador (lo suyo, nada de otros).
     *
     * @return array{hechas: int, contactados: int, pendientes: int}
     */
    public function resumenDelDia(int $campanaId, int $userId, ?string $fecha = null): array
    {
        $fecha ??= Dates::today();
        $f = Database::connection()->selectOne(
            "SELECT COUNT(*) AS hechas, COALESCE(SUM(`resultado` = 'contesto'), 0) AS contactados
             FROM `llamadas` WHERE `campana_id` = ? AND `user_id` = ? AND `resultado` IS NOT NULL AND DATE(`resuelta_at`) = ?",
            [$campanaId, $userId, $fecha]
        );

        return [
            'hechas' => (int) ($f['hechas'] ?? 0),
            'contactados' => (int) ($f['contactados'] ?? 0),
            'pendientes' => $this->abiertaDe($campanaId, $userId) === null ? 0 : 1,
        ];
    }

    // -----------------------------------------------------------------
    // Resultado
    // -----------------------------------------------------------------

    /**
     * Registra el resultado de una llamada del operador.
     *
     * @param array<string, mixed> $datos resultado, observaciones, duracion_seg, proxima_llamada_at, respuestas[clave],
     *                                    necesita_transporte, punto_encuentro_id, puesto_confirmado (si|no)
     * @param bool $puedeActualizarTransporte true si el rol tiene movilizacion.marcar (sin el, esos campos se rechazan)
     * @return array{llamada_id: int, resultado: string, votante_id: int, baja_registrada: bool}
     * @throws ValidationException
     */
    public function resolver(int $campanaId, int $userId, int $llamadaId, array $datos, bool $puedeActualizarTransporte, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= Dates::now();
        $ahoraSql = $ahora->format('Y-m-d H:i:s');
        $db = Database::connection();

        $resultado = (string) ($datos['resultado'] ?? '');

        if (!in_array($resultado, self::RESULTADOS, true)) {
            throw new ValidationException(['resultado' => ['Elige un resultado valido.']]);
        }

        return $db->transaction(function () use ($db, $campanaId, $userId, $llamadaId, $datos, $resultado, $puedeActualizarTransporte, $ahora, $ahoraSql): array {
            $l = $db->selectOne(
                'SELECT * FROM `llamadas` WHERE `id` = ? AND `campana_id` = ? AND `user_id` = ? FOR UPDATE',
                [$llamadaId, $campanaId, $userId]
            );

            if ($l === null) {
                throw new ValidationException(['llamada' => ['Esa llamada no existe o no es tuya.']]);
            }

            if ($l['resultado'] !== null) {
                throw new ValidationException(['llamada' => ['Esta llamada ya tiene resultado registrado.']]);
            }

            if ((string) $l['asignacion_vence_at'] <= $ahoraSql) {
                // Vencida: solo se acepta si nadie mas la tomo mientras tanto.
                $otra = $db->selectOne(
                    'SELECT `id` FROM `llamadas` WHERE `campana_llamada_id` = ? AND `votante_id` = ? AND `id` <> ? AND `resultado` IS NULL AND `asignacion_vence_at` > ?',
                    [(int) $l['campana_llamada_id'], (int) $l['votante_id'], $llamadaId, $ahoraSql]
                );

                if ($otra !== null) {
                    throw new ValidationException(['llamada' => ['La asignacion vencio y esa persona ya se le entrego a otro operador.']]);
                }
            }

            $observaciones = trim((string) ($datos['observaciones'] ?? ''));

            if (mb_strlen($observaciones) > 2000) {
                throw new ValidationException(['observaciones' => ['Las observaciones admiten hasta 2000 caracteres.']]);
            }

            $duracion = $datos['duracion_seg'] ?? '';

            if ($duracion !== '' && $duracion !== null && (!ctype_digit((string) $duracion) || (int) $duracion > 14400)) {
                throw new ValidationException(['duracion_seg' => ['La duracion debe ser un numero de segundos (maximo 14400).']]);
            }

            $proxima = null;

            if ($resultado === 'volver_a_llamar') {
                $texto = trim((string) ($datos['proxima_llamada_at'] ?? ''));
                $f = $texto === '' ? null : Dates::parse($texto);

                if ($texto !== '' && $f === null) {
                    throw new ValidationException(['proxima_llamada_at' => ['Fecha y hora no validas.']]);
                }

                $proxima = ($f ?? $ahora->modify('+' . max(1, (int) config('callcenter.volver_a_llamar_minutos', 240)) . ' minutes'))->format('Y-m-d H:i:s');
            }

            $respuestas = $resultado === 'contesto' ? $this->respuestasValidas($campanaId, (int) $l['campana_llamada_id'], $datos) : [];
            $cambioDatos = false;
            $votanteId = (int) $l['votante_id'];
            $extra = [];

            if ($resultado === 'contesto') {
                $quiereTransporte = ($datos['necesita_transporte'] ?? '') !== '';
                $punto = ($datos['punto_encuentro_id'] ?? '') !== '' ? (int) $datos['punto_encuentro_id'] : null;

                if ($quiereTransporte || $punto !== null) {
                    if (!$puedeActualizarTransporte) {
                        throw new ValidationException(['necesita_transporte' => ['Tu rol no puede actualizar el transporte del votante.']]);
                    }

                    $actual = $db->selectOne('SELECT `necesita_transporte`, `punto_encuentro_id` FROM `votantes` WHERE `id` = ?', [$votanteId]);
                    $necesita = $quiereTransporte
                        ? filter_var($datos['necesita_transporte'], FILTER_VALIDATE_BOOLEAN)
                        : (int) ($actual['necesita_transporte'] ?? 0) === 1;
                    $r = (new MovilizacionService())->actualizarTransporte($campanaId, $votanteId, $necesita, $punto ?? ($actual['punto_encuentro_id'] === null ? null : (int) $actual['punto_encuentro_id']), $userId);

                    if ($r === null) {
                        throw new ValidationException(['necesita_transporte' => ['No se pudo actualizar el transporte (el votante no es de esta campana o el punto de encuentro no es valido).']]);
                    }

                    $cambioDatos = true;
                    $extra['necesita_transporte'] = $necesita;
                }

                $confirma = (string) ($datos['puesto_confirmado'] ?? '');

                if (in_array($confirma, ['si', 'no'], true)) {
                    $extra['puesto_confirmado'] = $confirma === 'si';
                }
            }

            $db->affectingStatement(
                'UPDATE `llamadas` SET `resultado` = ?, `resuelta_at` = ?, `iniciada_at` = COALESCE(`iniciada_at`, `asignada_at`), `duracion_seg` = ?, `respuestas` = ?,'
                . ' `proxima_llamada_at` = ?, `observaciones` = ?, `updated_at` = ? WHERE `id` = ?',
                [
                    $resultado, $ahoraSql, ($duracion === '' || $duracion === null) ? null : (int) $duracion,
                    $respuestas === [] && $extra === [] ? null : json_encode($respuestas + ($extra === [] ? [] : ['_datos' => $extra]), JSON_UNESCAPED_UNICODE),
                    $proxima, $observaciones === '' ? null : $observaciones, $ahoraSql, $llamadaId,
                ]
            );

            // "No volver a llamar": baja del canal telefonico (misma tabla y regla que las bajas de mensajes).
            $baja = false;

            if ($resultado === 'no_volver_a_llamar') {
                (new BajaComunicacionService())->registrar($votanteId, 'llamada', 'llamada', null, $userId);
                $baja = true;
            }

            // Contacto en el CRM (historial del votante).
            Contacto::create([
                'campana_id' => $campanaId, 'votante_id' => $votanteId, 'user_id' => $userId, 'tipo' => 'llamada',
                'resultado' => self::RESULTADO_CRM[$resultado],
                'notas' => $observaciones === '' ? null : $observaciones,
                'datos_adicionales' => ['llamada_id' => $llamadaId, 'campana_llamada_id' => (int) $l['campana_llamada_id'], 'resultado_llamada' => $resultado] + $extra,
                'cambio_datos_contacto' => $cambioDatos ? 1 : 0,
                'requiere_seguimiento' => $resultado === 'volver_a_llamar' ? 1 : 0,
                'fecha_seguimiento' => $proxima === null ? null : substr($proxima, 0, 10),
            ]);

            if ($resultado === 'contesto') {
                $db->affectingStatement(
                    'UPDATE `votantes` SET `numero_contactos` = `numero_contactos` + 1, `ultimo_contacto` = ?, `updated_at` = ? WHERE `id` = ?',
                    [$ahoraSql, $ahoraSql, $votanteId]
                );
            }

            Auditoria::registrar('callcenter.llamada_resuelta', 'llamada', $llamadaId, [
                'campana_id' => $campanaId, 'campana_llamada_id' => (int) $l['campana_llamada_id'], 'resultado' => $resultado,
            ]);

            return ['llamada_id' => $llamadaId, 'resultado' => $resultado, 'votante_id' => $votanteId, 'baja_registrada' => $baja];
        });
    }

    /**
     * Respuestas del guion: solo las claves de sus preguntas, y las cerradas deben ser una de sus opciones.
     *
     * @param array<string, mixed> $datos
     * @return array<string, string>
     * @throws ValidationException
     */
    private function respuestasValidas(int $campanaId, int $campanaLlamadaId, array $datos): array
    {
        $enviadas = $datos['respuestas'] ?? [];

        if (!is_array($enviadas) || $enviadas === []) {
            return [];
        }

        $cl = $this->campanas->obtener($campanaId, $campanaLlamadaId);
        $guion = $cl === null || $cl['guion_id'] === null ? null : (new GuionLlamadaService())->obtener($campanaId, (int) $cl['guion_id']);
        $r = [];

        foreach ($guion['preguntas'] ?? [] as $p) {
            $valor = $enviadas[$p['clave']] ?? '';
            $valor = is_scalar($valor) ? trim((string) $valor) : '';

            if ($valor === '') {
                continue;
            }

            if ($p['opciones'] !== [] && !in_array($valor, $p['opciones'], true)) {
                throw new ValidationException(['respuestas' => ['La respuesta a "' . $p['texto'] . '" debe ser una de las opciones del guion.']]);
            }

            $r[$p['clave']] = mb_substr($valor, 0, 500);
        }

        return $r;
    }
}
