<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\TerritorioBrigada;
use App\Models\VisitaPuerta;
use App\Models\Votante;
use App\Services\Auditoria;
use App\Services\ConsentimientoService;
use PDOException;

/**
 * Registro de visitas puerta a puerta.
 *
 * Reglas de privacidad (Ley 1581, supuestos pendientes de revision juridica; ver docs/VOLUNTARIOS-Y-BRIGADAS.md):
 *  - Una visita SIN autorizacion guarda solo el conteo: direccion visitada, resultado, fecha y quien la hizo. Cualquier
 *    dato personal que llegue en la peticion se descarta.
 *  - La ficha del votante solo se crea o actualiza si el resultado es "contactado" Y la persona autoriza (autoriza_datos),
 *    con consentimiento fechado y medio "puerta_a_puerta". Se reutiliza ConsentimientoService (las mismas reglas del CRM).
 *  - La intencion de voto es dato sensible: solo con autoriza_sensibles; sin esa autorizacion se rechaza la visita.
 *  - La fecha y la hora las pone el servidor. Latitud y longitud son opcionales y nunca obligatorias.
 */
final class VisitaService
{
    public function __construct(
        private readonly ConsentimientoService $consentimiento = new ConsentimientoService(),
        private readonly TerritorioService $territorios = new TerritorioService()
    ) {
    }

    /** @return array<string, string> reglas de la visita (los datos de la persona se validan aparte, solo si se usan) */
    public function reglas(): array
    {
        return [
            'direccion' => 'required|string|max:255',
            'resultado' => 'required|in:' . implode(',', array_keys(BrigadasSupport::RESULTADOS)),
            'observaciones' => 'nullable|string|max:1000',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'cliente_uid' => 'nullable|string|max:40|regex:/^[A-Za-z0-9_\-]+$/',
            'autoriza_datos' => 'nullable|boolean',
            'autoriza_comunicaciones' => 'nullable|boolean',
            'autoriza_sensibles' => 'nullable|boolean',
            'intencion_voto' => 'nullable|in:a_favor,en_contra,indeciso,sin_definir',
            'tipo_documento' => 'nullable|in:CC,CE,TI,PAS',
            'documento' => 'nullable|string|max:20',
            'primer_nombre' => 'nullable|string|max:50',
            'primer_apellido' => 'nullable|string|max:50',
            'celular' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
        ];
    }

    /**
     * Registra una visita en un territorio.
     *
     * @param array<string, mixed> $datos ya validado con reglas()
     * @param bool $alcanceCompleto true si quien registra puede hacerlo en cualquier territorio (brigadas.manage)
     * @return array{visita: VisitaPuerta, duplicada: bool, ficha: string|null}|null null si el territorio no existe, es de
     *         otra campana o el usuario no tiene acceso (el controlador responde 404)
     */
    public function registrar(int $campanaId, int $territorioId, int $userId, array $datos, bool $alcanceCompleto): ?array
    {
        $territorio = $this->territorios->obtener($campanaId, $territorioId);

        if ($territorio === null) {
            return null;
        }

        if (!$alcanceCompleto && !in_array($territorioId, $this->territorios->idsDelUsuario($campanaId, $userId), true)) {
            return null;
        }

        if ((string) $territorio->getAttribute('estado') === 'terminado') {
            throw new ValidationException(['_' => ['Este territorio ya está terminado: pide a la coordinación que lo reabra para registrar más visitas.']]);
        }

        $datos = array_map(static fn (mixed $v): mixed => BrigadasSupport::limpiar($v), $datos);
        $uid = isset($datos['cliente_uid']) ? (string) $datos['cliente_uid'] : null;

        if ($uid !== null) {
            $previa = VisitaPuerta::query()->where('cliente_uid', '=', $uid)->first();

            if ($previa instanceof VisitaPuerta) {
                // El telefono reenvio la misma visita (mala senal): no se duplica.
                if ((int) $previa->getAttribute('campana_id') === $campanaId && (int) $previa->getAttribute('territorio_id') === $territorioId
                    && (int) $previa->getAttribute('registrado_por') === $userId) {
                    return ['visita' => $previa, 'duplicada' => true, 'ficha' => null];
                }

                throw new ValidationException(['cliente_uid' => ['Ese identificador de visita ya se usó.']]);
            }
        }

        $lat = $datos['lat'] ?? null;
        $lng = $datos['lng'] ?? null;

        if (($lat === null) !== ($lng === null)) {
            $lat = $lng = null;
        }

        if ($lat !== null && ((float) $lat < -90.0 || (float) $lat > 90.0 || (float) $lng < -180.0 || (float) $lng > 180.0)) {
            throw new ValidationException(['lat' => ['La ubicación no es válida.']]);
        }

        $resultado = (string) $datos['resultado'];
        $autoriza = filter_var($datos['autoriza_datos'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($autoriza && $resultado !== 'contactado') {
            throw new ValidationException(['autoriza_datos' => ['Solo se guarda la ficha de una persona con la que se habló (resultado "Contactado").']]);
        }

        $sensibles = filter_var($datos['autoriza_sensibles'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $intencion = $datos['intencion_voto'] ?? null;

        // Sin autorizacion NUNCA se guarda intencion de voto (ni se acepta en silencio: se rechaza).
        if (ConsentimientoService::intencionEsSensible($intencion) && !($autoriza && $sensibles)) {
            throw new ValidationException(['intencion_voto' => [ConsentimientoService::MENSAJE_SENSIBLES]]);
        }

        $db = Database::connection();
        $ahora = Dates::nowString();
        $hoy = Dates::today();
        $ficha = null;

        /** @var VisitaPuerta $visita */
        $visita = $db->transaction(function () use ($campanaId, $territorio, $userId, $datos, $resultado, $autoriza, $lat, $lng, $uid, $ahora, $hoy, &$ficha): VisitaPuerta {
            $votanteId = null;
            $fichaCreada = 0;

            if ($autoriza) {
                [$votanteId, $fichaCreada, $ficha] = $this->guardarFicha($campanaId, $territorio, $datos, $ahora);
            }

            $vol = (new EquipoService())->voluntarioDelUsuario($campanaId, $userId);
            $direccion = mb_substr((string) $datos['direccion'], 0, 255);

            try {
                $v = VisitaPuerta::create([
                    'campana_id' => $campanaId,
                    'territorio_id' => (int) $territorio->getKey(),
                    'voluntario_id' => $vol === null ? null : (int) $vol->getKey(),
                    'registrado_por' => $userId,
                    'fecha' => $hoy,
                    'fecha_hora' => $ahora,
                    'direccion' => $direccion,
                    'direccion_clave' => BrigadasSupport::claveDireccion($direccion),
                    'resultado' => $resultado,
                    'votante_id' => $votanteId,
                    'ficha_creada' => $fichaCreada,
                    'observaciones' => $datos['observaciones'] ?? null,
                    'lat' => $lat === null ? null : round((float) $lat, 6),
                    'lng' => $lng === null ? null : round((float) $lng, 6),
                    'cliente_uid' => $uid,
                    'created_at' => $ahora,
                ]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new ValidationException(['cliente_uid' => ['Esa visita ya estaba registrada.']]);
                }

                throw $e;
            }

            // La primera visita arranca el territorio.
            if ((string) $territorio->getAttribute('estado') === 'pendiente') {
                $territorio->update(['estado' => 'en_curso']);
            }

            return $v;
        });

        Auditoria::registrar('brigadas.visita_registrar', 'visita_puerta', (int) $visita->getKey(), [
            'campana_id' => $campanaId,
            'territorio_id' => $territorioId,
            'resultado' => $resultado,
            'ficha' => $ficha,
        ]);

        return ['visita' => $visita, 'duplicada' => false, 'ficha' => $ficha];
    }

    /**
     * Crea o actualiza la ficha del votante con la autorizacion de la persona.
     *
     * @param array<string, mixed> $datos
     * @return array{0: int, 1: int, 2: string} [votante_id, ficha_creada (0/1), 'creada'|'actualizada']
     */
    private function guardarFicha(int $campanaId, TerritorioBrigada $territorio, array $datos, string $ahora): array
    {
        $errores = [];

        foreach (['documento' => 'el documento', 'primer_nombre' => 'el primer nombre', 'primer_apellido' => 'el primer apellido'] as $campo => $texto) {
            if (!isset($datos[$campo]) || (string) $datos[$campo] === '') {
                $errores[$campo] = ["Para guardar la ficha hace falta {$texto}."];
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        $documento = (string) preg_replace('/[\s\.]+/', '', (string) $datos['documento']);
        $comunicaciones = filter_var($datos['autoriza_comunicaciones'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $sensibles = filter_var($datos['autoriza_sensibles'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $intencion = $datos['intencion_voto'] ?? null;

        // Con eliminadas incluidas: la unicidad (campana, documento) tambien las cuenta.
        $existente = Votante::query()->withTrashed()
            ->where('campana_id', '=', $campanaId)->where('documento', '=', $documento)->first();

        if ($existente instanceof Votante && $existente->getAttribute('deleted_at') !== null) {
            throw new ValidationException(['documento' => ['Esa persona está dada de baja en el CRM: consulta con la coordinación antes de volver a registrarla.']]);
        }

        // Entrada del consentimiento. Para una ficha existente NUNCA se envia "false": no marcar la casilla no revoca nada.
        $entrada = ['consentimiento_medio' => 'puerta_a_puerta'];

        if ($comunicaciones) {
            $entrada['acepta_comunicaciones'] = true;
        } elseif (!$existente instanceof Votante) {
            $entrada['acepta_comunicaciones'] = false;
        }

        if ($sensibles) {
            $entrada['consentimiento_sensibles'] = true;
        }

        if (ConsentimientoService::intencionEsSensible($intencion)) {
            $entrada['intencion_voto'] = $intencion;
        }

        $contacto = [];

        foreach (['celular', 'email'] as $c) {
            if (isset($datos[$c]) && $datos[$c] !== '') {
                $contacto[$c] = $datos[$c];
            }
        }

        if ($existente instanceof Votante) {
            $cambios = $this->consentimiento->aplicar($entrada, $existente);

            // La autorizacion del tratamiento (fecha y medio) queda registrada aunque no acepte comunicaciones.
            if ($existente->getAttribute('consentimiento_fecha') === null && !isset($cambios['consentimiento_fecha'])) {
                $cambios['consentimiento_fecha'] = $ahora;
                $cambios['consentimiento_medio'] = 'puerta_a_puerta';
            }

            // Solo se completan datos de contacto que faltaban; la identidad (documento y nombres) no se toca.
            foreach ($contacto + ['direccion' => $datos['direccion'] ?? null, 'barrio' => $territorio->getAttribute('barrio')] as $campo => $valor) {
                $actual = $existente->getAttribute($campo);

                if (($actual === null || $actual === '') && $valor !== null && $valor !== '') {
                    $cambios[$campo] = $valor;
                }
            }

            $existente->update($cambios + [
                'ultima_actualizacion_datos' => $ahora,
                'ultimo_contacto' => $ahora,
                'numero_contactos' => (int) $existente->getAttribute('numero_contactos') + 1,
            ]);

            return [(int) $existente->getKey(), 0, 'actualizada'];
        }

        $cambios = $this->consentimiento->aplicar($entrada, null);

        if (!isset($cambios['consentimiento_fecha'])) {
            $cambios['consentimiento_fecha'] = $ahora;
            $cambios['consentimiento_medio'] = 'puerta_a_puerta';
        }

        $nuevo = Votante::create($cambios + $contacto + [
            'campana_id' => $campanaId,
            'documento' => $documento,
            'tipo_documento' => (string) ($datos['tipo_documento'] ?? 'CC'),
            'primer_nombre' => (string) $datos['primer_nombre'],
            'primer_apellido' => (string) $datos['primer_apellido'],
            'direccion' => $datos['direccion'] ?? null,
            'barrio' => $territorio->getAttribute('barrio'),
            'municipio_id' => $territorio->getAttribute('municipio_id'),
            'estado' => 'activo',
            'numero_contactos' => 1,
            'ultimo_contacto' => $ahora,
            'ultima_actualizacion_datos' => $ahora,
        ]);

        return [(int) $nuevo->getKey(), 1, 'creada'];
    }

    // -----------------------------------------------------------------
    // Consulta
    // -----------------------------------------------------------------

    /**
     * Contador del dia de un usuario en la campana.
     *
     * @return array{total: int, contactado: int, ausente: int, rechazo: int, direccion_invalida: int, volver: int, fecha: string}
     */
    public function contadorDelDia(int $campanaId, int $userId, ?string $fecha = null): array
    {
        $fecha ??= Dates::today();
        $r = ['total' => 0, 'contactado' => 0, 'ausente' => 0, 'rechazo' => 0, 'direccion_invalida' => 0, 'volver' => 0, 'fecha' => $fecha];

        $filas = Database::connection()->select(
            'SELECT `resultado`, COUNT(*) AS n FROM `visitas_puerta` WHERE `campana_id` = ? AND `registrado_por` = ? AND `fecha` = ? GROUP BY `resultado`',
            [$campanaId, $userId, $fecha]
        );

        foreach ($filas as $f) {
            $r[(string) $f['resultado']] = (int) $f['n'];
            $r['total'] += (int) $f['n'];
        }

        return $r;
    }

    /**
     * Ultimas visitas de un territorio (sin datos de la persona visitada: solo direccion, resultado y quien la hizo).
     *
     * @return list<array<string, mixed>>
     */
    public function ultimas(int $campanaId, int $territorioId, int $limite = 20): array
    {
        return Database::connection()->select(
            'SELECT v.`id`, v.`fecha_hora`, v.`direccion`, v.`resultado`, v.`ficha_creada`, v.`observaciones`,'
            . ' CONCAT_WS(\' \', u.`first_name`, u.`last_name`) AS registrada_por'
            . ' FROM `visitas_puerta` v LEFT JOIN `users` u ON u.`id` = v.`registrado_por`'
            . ' WHERE v.`campana_id` = ? AND v.`territorio_id` = ? ORDER BY v.`fecha_hora` DESC, v.`id` DESC LIMIT ' . max(1, min(100, $limite)),
            [$campanaId, $territorioId]
        );
    }

    /**
     * Ultimas visitas que registro el usuario hoy en el territorio (para que vea lo que acaba de hacer).
     *
     * @return list<array<string, mixed>>
     */
    public function ultimasDelUsuario(int $campanaId, int $userId, int $limite = 8): array
    {
        return Database::connection()->select(
            'SELECT v.`id`, v.`territorio_id`, v.`fecha_hora`, v.`direccion`, v.`resultado`'
            . ' FROM `visitas_puerta` v WHERE v.`campana_id` = ? AND v.`registrado_por` = ? AND v.`fecha` = ?'
            . ' ORDER BY v.`fecha_hora` DESC, v.`id` DESC LIMIT ' . max(1, min(50, $limite)),
            [$campanaId, $userId, Dates::today()]
        );
    }

    /**
     * Valida los datos crudos de una peticion con las reglas de la visita.
     *
     * @param array<string, mixed> $entrada
     * @return array<string, mixed>
     */
    public function validar(array $entrada): array
    {
        return Validator::make($entrada, $this->reglas())->validate();
    }
}
