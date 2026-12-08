<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\HttpException;
use App\Core\Model;
use App\Core\ValidationException;
use App\Models\TestigoAsignacion;
use App\Core\Logger;
use App\Services\E14\CalidadFotoActa;
use App\Services\E14\CalidadFotoEnvio;
use App\Services\E14\LecturaActaService;
use App\Models\User;

/**
 * Incidencias del testigo y reclamaciones ante los jurados de votacion
 * (Fase E; Codigo Electoral, Decreto 2241 de 1986, arts. 122 y 192).
 *
 * La reclamacion se presenta POR ESCRITO a los jurados desde la mesa; aqui
 * solo se registra lo ocurrido (con la foto de la copia recibida) para que
 * coordinacion y los abogados le den seguimiento. Los escrutinios (E-24,
 * E-26, comisiones) no estan en este modulo.
 *
 * Lo usan la API (PWA del testigo y gestion) y la interfaz web, de modo que
 * reglas, permisos y auditoria son unos solos.
 */
final class NovedadService
{
    /** Roles que reportan en cualquier mesa sin asignacion (igual que las actas). */
    public const ROLES_SIN_ASIGNACION = ['coordinador', 'admin_campana', 'super_admin'];

    /** @var array<string, array{0: string, 1: string}> tipo => [etiqueta, gravedad por defecto] */
    public const TIPOS = [
        'mesa_no_instalada' => ['Mesa no instalada', 'alta'],
        'falta_jurados' => ['Faltan jurados de votación', 'alta'],
        'apertura_tardia' => ['Apertura tardía de la mesa', 'media'],
        'cierre_anticipado' => ['Cierre anticipado de la mesa', 'media'],
        'material_incompleto' => ['Material electoral incompleto', 'media'],
        'irregularidad_conteo' => ['Irregularidad en el conteo de votos', 'alta'],
        'propaganda_ilegal' => ['Propaganda electoral ilegal', 'media'],
        'compra_votos' => ['Compra de votos', 'critica'],
        'constrenimiento_votante' => ['Constreñimiento al votante', 'critica'],
        'suplantacion_votante' => ['Suplantación de votante', 'critica'],
        'intimidacion_testigo' => ['Intimidación al testigo', 'critica'],
        'orden_publico' => ['Alteración del orden público', 'critica'],
        'otro' => ['Otra novedad', 'media'],
    ];

    public const GRAVEDADES = ['baja', 'media', 'alta', 'critica'];

    public const ESTADOS_INCIDENCIA = ['abierta', 'en_revision', 'escalada', 'resuelta', 'descartada'];

    /** @var array<string, array{0: string, 1: string}> causal => [etiqueta, explicacion] */
    public const CAUSALES = [
        'sufragantes_exceden_habilitados' => ['Votantes de más', 'Votaron más personas que las inscritas en la mesa.'],
        'error_aritmetico' => ['Las sumas no cuadran', 'Los votos, nulos y no marcados no suman el total de sufragantes.'],
        'recuento_negado' => ['Recuento negado', 'Pediste recontar los votos y los jurados no aceptaron.'],
        'firmas_insuficientes' => ['Faltan firmas', 'El acta no tiene las firmas de los jurados.'],
        'datos_erroneos_acta' => ['Datos erróneos en el acta', 'Mesa, zona, cargo u otros datos del acta están mal diligenciados.'],
        'votos_mal_asignados' => ['Votos mal asignados', 'Hay votos contados a un candidato o partido que no corresponde.'],
        'tachaduras_enmendaduras' => ['Tachaduras o enmendaduras', 'El acta tiene tachones o enmendaduras sin salvar.'],
        'otra' => ['Otra causal', 'Cualquier otro hecho que no esté en la lista; descríbelo bien.'],
    ];

    public const RESPUESTAS = ['pendiente', 'aceptada', 'rechazada', 'no_recibida'];

    public const ESTADOS_RECLAMACION = ['abierta', 'en_revision_juridica', 'escalada', 'cerrada'];

    private const ESTADOS_FINALES_INCIDENCIA = ['resuelta', 'descartada'];

    public function __construct(
        private readonly NovedadImagenService $imagenes = new NovedadImagenService(),
        private readonly CalidadFotoEnvio $calidadFotos = new CalidadFotoEnvio()
    ) {
    }

    // =================================================================
    // Crear (testigo o coordinacion en su nombre)
    // =================================================================

    /**
     * Registra una incidencia. Idempotente por uuid_cliente.
     *
     * @param array<string, mixed> $datos tipo, descripcion, mesa_id|puesto_id, ocurrida_at, latitud, longitud, uuid_cliente
     * @param list<string> $imagenes base64
     * @return array{registro: array<string, mixed>, creada: bool, imagenes_rechazadas: int}
     */
    public function crearIncidencia(Model $usuario, array $datos, array $imagenes, mixed $calidadFotos = null): array
    {
        $uuid = $this->uuidDe($datos);
        $usuarioId = (int) $usuario->getKey();

        if ($uuid !== null && ($previa = $this->previaPorUuid('incidencias_mesa', 'reportado_por', $uuid, $usuarioId)) !== null) {
            return ['registro' => $this->incidencia($previa), 'creada' => false, 'imagenes_rechazadas' => 0];
        }

        $descripcion = trim((string) ($datos['descripcion'] ?? ''));

        if (mb_strlen($descripcion) < 10 || mb_strlen($descripcion) > 2000) {
            throw new ValidationException(['descripcion' => ['La descripción debe tener entre 10 y 2000 caracteres.']]);
        }

        $tipo = (string) ($datos['tipo'] ?? '');

        if (!isset(self::TIPOS[$tipo])) {
            throw new ValidationException(['tipo' => ['El tipo de incidencia no es válido.']]);
        }

        $db = Database::connection();
        $mesaId = isset($datos['mesa_id']) && $datos['mesa_id'] !== '' ? (int) $datos['mesa_id'] : null;
        $puestoId = isset($datos['puesto_id']) && $datos['puesto_id'] !== '' ? (int) $datos['puesto_id'] : null;

        if ($mesaId !== null) {
            $mesa = $db->selectOne('SELECT `id`, `puesto_votacion_id` FROM `mesas` WHERE `id` = ?', [$mesaId]);

            if ($mesa === null) {
                throw new ValidationException(['mesa_id' => ['La mesa no existe.']]);
            }

            if ($puestoId !== null && $puestoId !== (int) $mesa['puesto_votacion_id']) {
                throw new ValidationException(['puesto_id' => ['La mesa no pertenece a ese puesto.']]);
            }

            $puestoId = (int) $mesa['puesto_votacion_id'];

            if (!$this->puedeReportarMesa($usuario, $mesaId)) {
                throw new HttpException('La mesa no está asignada a este testigo', 403);
            }
        } else {
            if ($puestoId === null) {
                throw new ValidationException(['mesa_id' => ['Indica la mesa o el puesto de la incidencia.']]);
            }

            if ($db->selectOne('SELECT 1 AS ok FROM `puestos_votacion` WHERE `id` = ?', [$puestoId]) === null) {
                throw new ValidationException(['puesto_id' => ['El puesto no existe.']]);
            }

            if (!$this->puedeReportarPuesto($usuario, $puestoId)) {
                throw new HttpException('El puesto no está asignado a este testigo', 403);
            }
        }

        [$latitud, $longitud] = $this->coordenadas($datos['latitud'] ?? null, $datos['longitud'] ?? null);
        $ahora = Dates::nowString();
        $imagenes = array_slice(array_values(array_filter($imagenes, 'is_string')), 0, NovedadImagenService::MAX_IMAGENES);
        $rechazadas = 0;
        $guardadas = [];

        try {
            $id = $db->transaction(function () use ($db, $puestoId, $mesaId, $tipo, $descripcion, $datos, $latitud, $longitud, $uuid, $usuarioId, $ahora, $imagenes, &$rechazadas, &$guardadas): int {
                $id = $db->insert(
                    'INSERT INTO `incidencias_mesa` (`puesto_id`, `mesa_id`, `tipo`, `gravedad`, `descripcion`, `ocurrida_at`,'
                    . ' `latitud`, `longitud`, `uuid_cliente`, `reportado_por`, `estado`, `created_at`, `updated_at`)'
                    . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'abierta', ?, ?)",
                    [$puestoId, $mesaId, $tipo, self::TIPOS[$tipo][1], $descripcion, $this->fecha($datos['ocurrida_at'] ?? null),
                        $latitud, $longitud, $uuid, $usuarioId, $ahora, $ahora]
                );

                foreach ($imagenes as $indice => $imagen) {
                    $guardada = $this->imagenes->guardar('incidencia', $id, $imagen, $usuarioId);

                    if ($guardada === null) {
                        ++$rechazadas;
                    } else {
                        $guardadas[$indice] = $guardada;
                    }
                }

                return $id;
            });
        } catch (\PDOException $e) {
            // Dos envios simultaneos del mismo uuid: gana el primero.
            $previa = $uuid !== null && str_contains($e->getMessage(), 'uuid_cliente')
                ? $this->previaPorUuid('incidencias_mesa', 'reportado_por', $uuid, $usuarioId)
                : null;

            if ($previa === null) {
                throw $e;
            }

            return ['registro' => $this->incidencia($previa), 'creada' => false, 'imagenes_rechazadas' => 0];
        }

        Auditoria::registrar('incidencia.crear', 'incidencia', $id, [
            'tipo' => $tipo, 'gravedad' => self::TIPOS[$tipo][1], 'puesto_id' => $puestoId, 'mesa_id' => $mesaId,
            'fotos' => count($imagenes) - $rechazadas, 'uuid_cliente' => $uuid,
        ], $usuario);

        $this->revisarCalidad('incidencia', $id, $imagenes, $guardadas, $calidadFotos, $usuario);

        if ($tipo === 'irregularidad_conteo' && $mesaId !== null) {
            LecturaActaService::reevaluarSeguro($mesaId, null, 'incidencia');
        }

        return ['registro' => $this->incidencia($id), 'creada' => true, 'imagenes_rechazadas' => $rechazadas];
    }

    /**
     * Registra una reclamacion ante los jurados. Idempotente por uuid_cliente.
     *
     * @param array<string, mixed> $datos mesa_id, causal, hechos, peticion, respuesta_jurado, detalle_respuesta,
     *                                    recuento_realizado, election_position_id, precount_record_id, presentada_at, uuid_cliente
     * @param list<string> $imagenes base64
     * @return array{registro: array<string, mixed>, creada: bool, imagenes_rechazadas: int}
     */
    public function crearReclamacion(Model $usuario, array $datos, array $imagenes, mixed $calidadFotos = null): array
    {
        $uuid = $this->uuidDe($datos);
        $usuarioId = (int) $usuario->getKey();

        if ($uuid !== null && ($previa = $this->previaPorUuid('reclamaciones_mesa', 'presentada_por', $uuid, $usuarioId)) !== null) {
            return ['registro' => $this->reclamacion($previa), 'creada' => false, 'imagenes_rechazadas' => 0];
        }

        $errores = [];
        $hechos = trim((string) ($datos['hechos'] ?? ''));
        $peticion = trim((string) ($datos['peticion'] ?? ''));
        $detalle = trim((string) ($datos['detalle_respuesta'] ?? ''));
        $causal = (string) ($datos['causal'] ?? '');
        $respuesta = (string) ($datos['respuesta_jurado'] ?? 'pendiente');

        if (mb_strlen($hechos) < 10 || mb_strlen($hechos) > 4000) {
            $errores['hechos'] = ['Los hechos deben tener entre 10 y 4000 caracteres.'];
        }

        if (!isset(self::CAUSALES[$causal])) {
            $errores['causal'] = ['La causal no es válida.'];
        }

        if (!in_array($respuesta, self::RESPUESTAS, true)) {
            $errores['respuesta_jurado'] = ['La respuesta del jurado no es válida.'];
        }

        if (mb_strlen($peticion) > 1000) {
            $errores['peticion'] = ['La petición no puede superar 1000 caracteres.'];
        }

        if (mb_strlen($detalle) > 1000) {
            $errores['detalle_respuesta'] = ['El detalle no puede superar 1000 caracteres.'];
        }

        $db = Database::connection();
        $mesaId = (int) ($datos['mesa_id'] ?? 0);

        if ($mesaId <= 0 || $db->selectOne('SELECT 1 AS ok FROM `mesas` WHERE `id` = ?', [$mesaId]) === null) {
            $errores['mesa_id'] = ['La mesa no existe.'];
        }

        $cargoId = isset($datos['election_position_id']) && $datos['election_position_id'] !== '' ? (int) $datos['election_position_id'] : null;
        $actaId = isset($datos['precount_record_id']) && $datos['precount_record_id'] !== '' ? (int) $datos['precount_record_id'] : null;

        if ($errores === [] && $actaId !== null) {
            $acta = $db->selectOne('SELECT `polling_table_id`, `election_position_id` FROM `precount_records` WHERE `id` = ?', [$actaId]);

            if ($acta === null || (int) $acta['polling_table_id'] !== $mesaId) {
                $errores['precount_record_id'] = ['El acta no existe o no pertenece a esa mesa.'];
            } elseif ($cargoId !== null && $cargoId !== (int) $acta['election_position_id']) {
                $errores['election_position_id'] = ['El cargo no coincide con el del acta indicada.'];
            } else {
                $cargoId = (int) $acta['election_position_id'];
            }
        }

        if ($errores === [] && $cargoId !== null) {
            if ($db->selectOne('SELECT 1 AS ok FROM `election_positions` WHERE `id` = ?', [$cargoId]) === null) {
                $errores['election_position_id'] = ['El cargo no existe.'];
            } elseif (!(new CargoTerritorioService())->aplicaAMesa($cargoId, $mesaId)) {
                $errores['election_position_id'] = ['Este cargo no aplica al territorio de la mesa.'];
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        if (!$this->puedeReportarMesa($usuario, $mesaId)) {
            throw new HttpException('La mesa no está asignada a este testigo', 403);
        }

        $recuento = $datos['recuento_realizado'] ?? null;
        $recuento = $recuento === null || $recuento === '' ? null : (int) filter_var($recuento, FILTER_VALIDATE_BOOLEAN);
        $ahora = Dates::nowString();
        $imagenes = array_slice(array_values(array_filter($imagenes, 'is_string')), 0, NovedadImagenService::MAX_IMAGENES);
        $rechazadas = 0;
        $guardadas = [];

        try {
            $id = $db->transaction(function () use ($db, $mesaId, $actaId, $cargoId, $causal, $hechos, $peticion, $datos, $respuesta, $detalle, $recuento, $uuid, $usuarioId, $ahora, $imagenes, &$rechazadas, &$guardadas): int {
                $id = $db->insert(
                    'INSERT INTO `reclamaciones_mesa` (`mesa_id`, `precount_record_id`, `election_position_id`, `causal`, `hechos`,'
                    . ' `peticion`, `presentada_at`, `respuesta_jurado`, `detalle_respuesta`, `recuento_realizado`, `uuid_cliente`,'
                    . ' `presentada_por`, `estado`, `created_at`, `updated_at`)'
                    . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'abierta', ?, ?)",
                    [$mesaId, $actaId, $cargoId, $causal, $hechos, $peticion === '' ? null : $peticion,
                        $this->fecha($datos['presentada_at'] ?? null), $respuesta, $detalle === '' ? null : $detalle,
                        $recuento, $uuid, $usuarioId, $ahora, $ahora]
                );

                foreach ($imagenes as $indice => $imagen) {
                    $guardada = $this->imagenes->guardar('reclamacion', $id, $imagen, $usuarioId);

                    if ($guardada === null) {
                        ++$rechazadas;
                    } else {
                        $guardadas[$indice] = $guardada;
                    }
                }

                return $id;
            });
        } catch (\PDOException $e) {
            $previa = $uuid !== null && str_contains($e->getMessage(), 'uuid_cliente')
                ? $this->previaPorUuid('reclamaciones_mesa', 'presentada_por', $uuid, $usuarioId)
                : null;

            if ($previa === null) {
                throw $e;
            }

            return ['registro' => $this->reclamacion($previa), 'creada' => false, 'imagenes_rechazadas' => 0];
        }

        Auditoria::registrar('reclamacion.crear', 'reclamacion', $id, [
            'mesa_id' => $mesaId, 'causal' => $causal, 'acta_id' => $actaId, 'cargo_id' => $cargoId,
            'respuesta_jurado' => $respuesta, 'fotos' => count($imagenes) - $rechazadas, 'uuid_cliente' => $uuid,
        ], $usuario);

        $this->revisarCalidad('reclamacion', $id, $imagenes, $guardadas, $calidadFotos, $usuario);

        LecturaActaService::reevaluarSeguro($mesaId, $cargoId, 'reclamacion');

        return ['registro' => $this->reclamacion($id), 'creada' => true, 'imagenes_rechazadas' => $rechazadas];
    }

    /**
     * Adjunta fotos a una incidencia o reclamacion que el usuario ya registro
     * (las fotos que no pudo tomar al crearla). Solo su autor; maximo
     * NovedadImagenService::MAX_IMAGENES en total. Una foto que ya estaba
     * adjunta (mismo SHA-256) no se duplica, de modo que reenviar es inocuo.
     *
     * @param 'incidencia'|'reclamacion' $entidad
     * @param list<mixed> $imagenes base64 o data URL
     * @return array{adjuntadas: int, repetidas: int, rechazadas: int, excedidas: int, total: int}
     */
    public function adjuntarEvidencias(string $entidad, int $id, Model $usuario, array $imagenes, mixed $calidadFotos = null): array
    {
        [$tabla, $columnaAutor] = $entidad === 'incidencia'
            ? ['incidencias_mesa', 'reportado_por']
            : ['reclamaciones_mesa', 'presentada_por'];
        $db = Database::connection();
        $fila = $db->selectOne("SELECT `{$columnaAutor}` AS autor FROM `{$tabla}` WHERE `id` = ?", [$id]);

        if ($fila === null) {
            throw new HttpException('La novedad no existe', 404);
        }

        $usuarioId = (int) $usuario->getKey();

        // Solo el autor: ni coordinacion ni otro testigo agregan pruebas a lo que reporto otro.
        if ((int) $fila['autor'] !== $usuarioId) {
            throw new HttpException('Solo quien registró la novedad puede adjuntarle fotos', 403);
        }

        $imagenes = array_values(array_filter($imagenes, 'is_string'));

        if ($imagenes === []) {
            throw new ValidationException(['imagenes' => ['Envíe al menos una foto.']]);
        }

        $actuales = (int) ($db->selectOne(
            'SELECT COUNT(*) AS n FROM `novedad_evidencias` WHERE `entidad` = ? AND `entidad_id` = ?',
            [$entidad, $id]
        )['n'] ?? 0);

        if ($actuales >= NovedadImagenService::MAX_IMAGENES) {
            throw new ValidationException(['imagenes' => ['La novedad ya tiene el máximo de ' . NovedadImagenService::MAX_IMAGENES . ' fotos.']]);
        }

        $existentes = array_column($db->select(
            'SELECT `sha256` FROM `novedad_evidencias` WHERE `entidad` = ? AND `entidad_id` = ?',
            [$entidad, $id]
        ), 'sha256');
        $validador = new ActaImagenService();
        $adjuntadas = $repetidas = $rechazadas = $excedidas = 0;
        $guardadas = [];

        foreach ($imagenes as $indice => $imagen) {
            $crudo = $validador->decodificar($imagen);

            if ($crudo !== null && in_array(hash('sha256', $crudo), $existentes, true)) {
                ++$repetidas;

                continue;
            }

            if ($actuales + $adjuntadas >= NovedadImagenService::MAX_IMAGENES) {
                ++$excedidas;

                continue;
            }

            $guardada = $this->imagenes->guardar($entidad, $id, $imagen, $usuarioId);

            if ($guardada === null) {
                ++$rechazadas;

                continue;
            }

            $existentes[] = $guardada['sha256'];
            $guardadas[$indice] = $guardada;
            ++$adjuntadas;
        }

        if ($adjuntadas > 0) {
            Auditoria::registrar($entidad . '.adjuntar', $entidad, $id, [
                'fotos_nuevas' => $adjuntadas, 'total' => $actuales + $adjuntadas,
            ], $usuario);
        }

        $this->revisarCalidad($entidad, $id, $imagenes, $guardadas, $calidadFotos, $usuario);

        return [
            'adjuntadas' => $adjuntadas, 'repetidas' => $repetidas, 'rechazadas' => $rechazadas,
            'excedidas' => $excedidas, 'total' => $actuales + $adjuntadas,
        ];
    }

    // =================================================================
    // Calidad de las fotos (Fase F1 aplicada a las novedades)
    // =================================================================

    /**
     * Evalua en el servidor las fotos recien guardadas, las compara con lo que declaro la PWA
     * (`calidad_fotos[i]`, opcional) y deja el resultado en la auditoria de la novedad
     * (accion '<entidad>.calidad_fotos', visible en el historial y en evidencias()).
     *
     * NUNCA bloquea ni lanza: la evidencia ya esta guardada y una foto mala no se rechaza aqui.
     * Si alguna foto es 'mala' (segun el servidor o la app) o fue enviada por excepcion (forzada),
     * la entrada lleva requiere_revision = true y se escribe un aviso en el log.
     *
     * @param list<string> $imagenes base64 en el orden recibido
     * @param array<int, array<string, mixed>> $guardadas indice de $imagenes => fila de evidencia
     */
    private function revisarCalidad(string $entidad, int $id, array $imagenes, array $guardadas, mixed $calidadFotos, Model $usuario): void
    {
        if ($guardadas === []) {
            return;
        }

        try {
            $validador = new ActaImagenService();
            $paraAnalizar = array_intersect_key($imagenes, $guardadas);
            $analisis = $this->calidadFotos->analizar($paraAnalizar, $calidadFotos, static fn (string $b64): ?string => $validador->decodificar($b64));
            $fotos = [];
            $revisar = false;

            foreach ($guardadas as $indice => $evidencia) {
                $info = $analisis[$indice] ?? ['servidor' => null, 'cliente' => null];
                $mala = ($info['servidor']['nivel'] ?? null) === CalidadFotoActa::NIVEL_MALA
                    || ($info['cliente']['nivel'] ?? null) === 'mala'
                    || ($info['cliente']['forzada'] ?? false) === true;
                $revisar = $revisar || $mala;
                $fotos[] = [
                    'evidencia_id' => (int) $evidencia['id'],
                    'sha256' => $evidencia['sha256'],
                    'servidor' => $info['servidor'],
                    'cliente' => $info['cliente'],
                    'mala' => $mala,
                ];
            }

            Auditoria::registrar($entidad . '.calidad_fotos', $entidad, $id, [
                'fotos' => $fotos,
                'requiere_revision' => $revisar,
            ], $usuario);

            $this->guardarCalidad($entidad, $id, $fotos, $revisar);

            if ($revisar) {
                Logger::warning('Foto de novedad de baja calidad o enviada por excepcion: requiere revision', [
                    'entidad' => $entidad,
                    'id' => $id,
                    'fotos_malas' => count(array_filter($fotos, static fn (array $f): bool => $f['mala'])),
                ]);
            }
        } catch (\Throwable $e) {
            Logger::error('No se pudo evaluar la calidad de las fotos de la novedad', [
                'entidad' => $entidad, 'id' => $id, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Deja la calidad en la columna de cada evidencia y, si hace falta, marca la novedad con
     * requiere_revision_foto = 1 (nunca la baja: una foto buena posterior no borra la alerta).
     *
     * @param list<array<string, mixed>> $fotos
     */
    private function guardarCalidad(string $entidad, int $id, array $fotos, bool $revisar): void
    {
        $db = Database::connection();

        foreach ($fotos as $foto) {
            $db->affectingStatement(
                'UPDATE `novedad_evidencias` SET `calidad_foto` = ? WHERE `id` = ?',
                [json_encode([
                    'servidor' => $foto['servidor'],
                    'cliente' => $foto['cliente'],
                    'mala' => $foto['mala'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $foto['evidencia_id']]
            );
        }

        if ($revisar) {
            $tabla = $entidad === 'incidencia' ? 'incidencias_mesa' : 'reclamaciones_mesa';
            $db->affectingStatement("UPDATE `{$tabla}` SET `requiere_revision_foto` = 1 WHERE `id` = ?", [$id]);
        }
    }

    /**
     * Calidad registrada por evidencia: evidencia_id => {servidor, cliente, mala}. Nunca lanza.
     * Fuente principal: la columna novedad_evidencias.calidad_foto; respaldo para filas anteriores
     * a la columna: la auditoria de la novedad.
     *
     * @return array<int, array<string, mixed>>
     */
    private function calidadRegistrada(string $entidad, int $id): array
    {
        try {
            $filas = Database::connection()->select(
                'SELECT `datos` FROM `auditoria` WHERE `entidad` = ? AND `entidad_id` = ? AND `accion` = ? ORDER BY `id`',
                [$entidad, $id, $entidad . '.calidad_fotos']
            );
            $resultado = [];

            foreach ($filas as $fila) {
                $datos = json_decode((string) $fila['datos'], true);

                foreach (is_array($datos) ? ($datos['fotos'] ?? []) : [] as $foto) {
                    if (is_array($foto) && isset($foto['evidencia_id'])) {
                        $resultado[(int) $foto['evidencia_id']] = [
                            'servidor' => $foto['servidor'] ?? null,
                            'cliente' => $foto['cliente'] ?? null,
                            'mala' => ($foto['mala'] ?? false) === true,
                        ];
                    }
                }
            }

            foreach (Database::connection()->select(
                'SELECT `id`, `calidad_foto` FROM `novedad_evidencias` WHERE `entidad` = ? AND `entidad_id` = ? AND `calidad_foto` IS NOT NULL',
                [$entidad, $id]
            ) as $fila) {
                $datos = json_decode((string) $fila['calidad_foto'], true);

                if (is_array($datos)) {
                    $resultado[(int) $fila['id']] = [
                        'servidor' => $datos['servidor'] ?? null,
                        'cliente' => $datos['cliente'] ?? null,
                        'mala' => ($datos['mala'] ?? false) === true,
                    ];
                }
            }

            return $resultado;
        } catch (\Throwable $e) {
            Logger::error('No se pudo leer la calidad de las fotos de la novedad', ['entidad' => $entidad, 'id' => $id, 'error' => $e->getMessage()]);

            return [];
        }
    }

    // =================================================================
    // Consulta
    // =================================================================

    /** Incidencias y reclamaciones que reporto el propio usuario (pantalla "mis novedades" de la PWA). */
    public function delUsuario(Model $usuario, int $limite = 50): array
    {
        $limite = max(1, min($limite, 200));
        $db = Database::connection();
        $id = (int) $usuario->getKey();

        $incidencias = $db->select(
            $this->selectIncidencias() . ' WHERE i.`reportado_por` = ? ORDER BY i.`created_at` DESC, i.`id` DESC LIMIT ' . $limite,
            [$id]
        );
        $reclamaciones = $db->select(
            $this->selectReclamaciones() . ' WHERE r.`presentada_por` = ? ORDER BY r.`created_at` DESC, r.`id` DESC LIMIT ' . $limite,
            [$id]
        );

        return [
            'incidencias' => array_map(fn (array $f): array => $this->formatearIncidencia($f), $incidencias),
            'reclamaciones' => array_map(fn (array $f): array => $this->formatearReclamacion($f), $reclamaciones),
        ];
    }

    /**
     * @param array<string, mixed> $filtros estado, gravedad, tipo, municipio_id, puesto_id, mesa_id
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listarIncidencias(array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $donde = [];
        $bind = [];

        foreach (['estado' => self::ESTADOS_INCIDENCIA, 'gravedad' => self::GRAVEDADES, 'tipo' => array_keys(self::TIPOS)] as $campo => $validos) {
            $valor = (string) ($filtros[$campo] ?? '');

            if ($valor !== '' && in_array($valor, $validos, true)) {
                $donde[] = "i.`{$campo}` = ?";
                $bind[] = $valor;
            }
        }

        foreach (['municipio_id' => 'p.`municipio_id`', 'puesto_id' => 'i.`puesto_id`', 'mesa_id' => 'i.`mesa_id`'] as $campo => $columna) {
            if ((int) ($filtros[$campo] ?? 0) > 0) {
                $donde[] = $columna . ' = ?';
                $bind[] = (int) $filtros[$campo];
            }
        }

        if (self::filtroActivo($filtros['foto_revisar'] ?? null)) {
            $donde[] = 'i.`requiere_revision_foto` = 1';
        }

        $where = $donde === [] ? '' : ' WHERE ' . implode(' AND ', $donde);
        $orden = " ORDER BY (i.`estado` IN ('resuelta', 'descartada')) ASC, FIELD(i.`gravedad`, 'critica', 'alta', 'media', 'baja'),"
            . ' i.`created_at` DESC, i.`id` DESC';

        return $this->paginar(
            'SELECT COUNT(*) AS n FROM `incidencias_mesa` i INNER JOIN `puestos_votacion` p ON p.`id` = i.`puesto_id`' . $where,
            $this->selectIncidencias() . $where . $orden,
            $bind,
            $pagina,
            $porPagina,
            fn (array $f): array => $this->formatearIncidencia($f)
        );
    }

    /**
     * @param array<string, mixed> $filtros estado, respuesta_jurado, causal, municipio_id, puesto_id, mesa_id, abogado_id
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listarReclamaciones(array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $donde = [];
        $bind = [];

        foreach (['estado' => self::ESTADOS_RECLAMACION, 'respuesta_jurado' => self::RESPUESTAS, 'causal' => array_keys(self::CAUSALES)] as $campo => $validos) {
            $valor = (string) ($filtros[$campo] ?? '');

            if ($valor !== '' && in_array($valor, $validos, true)) {
                $donde[] = "r.`{$campo}` = ?";
                $bind[] = $valor;
            }
        }

        foreach (['municipio_id' => 'p.`municipio_id`', 'puesto_id' => 'p.`id`', 'mesa_id' => 'r.`mesa_id`', 'abogado_id' => 'r.`abogado_id`'] as $campo => $columna) {
            if ((int) ($filtros[$campo] ?? 0) > 0) {
                $donde[] = $columna . ' = ?';
                $bind[] = (int) $filtros[$campo];
            }
        }

        if (self::filtroActivo($filtros['foto_revisar'] ?? null)) {
            $donde[] = 'r.`requiere_revision_foto` = 1';
        }

        $where = $donde === [] ? '' : ' WHERE ' . implode(' AND ', $donde);
        $orden = " ORDER BY (r.`estado` = 'cerrada') ASC, (r.`respuesta_jurado` = 'pendiente') DESC, r.`created_at` DESC, r.`id` DESC";

        return $this->paginar(
            'SELECT COUNT(*) AS n FROM `reclamaciones_mesa` r INNER JOIN `mesas` m ON m.`id` = r.`mesa_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`' . $where,
            $this->selectReclamaciones() . $where . $orden,
            $bind,
            $pagina,
            $porPagina,
            fn (array $f): array => $this->formatearReclamacion($f)
        );
    }

    /** @return array<string, mixed>|null */
    public function incidencia(int $id): ?array
    {
        $fila = Database::connection()->selectOne($this->selectIncidencias() . ' WHERE i.`id` = ?', [$id]);

        return $fila === null ? null : $this->formatearIncidencia($fila);
    }

    /** @return array<string, mixed>|null */
    public function reclamacion(int $id): ?array
    {
        $fila = Database::connection()->selectOne($this->selectReclamaciones() . ' WHERE r.`id` = ?', [$id]);

        return $fila === null ? null : $this->formatearReclamacion($fila);
    }

    /**
     * Detalle completo: el registro, sus fotos y su historial de auditoria.
     *
     * @param callable(int): string $urlFoto URL de cada foto segun la superficie (API o web)
     * @return array<string, mixed>|null
     */
    public function detalleIncidencia(int $id, callable $urlFoto): ?array
    {
        $registro = $this->incidencia($id);

        return $registro === null ? null : $registro + [
            'evidencias' => $this->evidencias('incidencia', $id, $urlFoto),
            'historial' => $this->historial('incidencia', $id),
        ];
    }

    /**
     * @param callable(int): string $urlFoto
     * @return array<string, mixed>|null
     */
    public function detalleReclamacion(int $id, callable $urlFoto): ?array
    {
        $registro = $this->reclamacion($id);

        return $registro === null ? null : $registro + [
            'evidencias' => $this->evidencias('reclamacion', $id, $urlFoto),
            'historial' => $this->historial('reclamacion', $id),
        ];
    }

    /**
     * @param callable(int): string $urlFoto
     * @return list<array<string, mixed>>
     */
    public function evidencias(string $entidad, int $id, callable $urlFoto): array
    {
        $calidad = $this->calidadRegistrada($entidad, $id);

        return array_map(static fn (array $e): array => [
            'id' => (int) $e['id'],
            'mime' => $e['mime'],
            'tamano' => (int) $e['tamano'],
            'sha256' => $e['sha256'],
            'created_at' => $e['created_at'],
            'url' => $urlFoto((int) $e['id']),
            'calidad' => $calidad[(int) $e['id']] ?? null,
        ], Database::connection()->select(
            'SELECT `id`, `mime`, `tamano`, `sha256`, `created_at` FROM `novedad_evidencias`'
            . ' WHERE `entidad` = ? AND `entidad_id` = ? ORDER BY `id`',
            [$entidad, $id]
        ));
    }

    /** @return list<array<string, mixed>> */
    public function historial(string $entidad, int $id): array
    {
        return array_map(static function (array $f): array {
            $datos = $f['datos'] === null ? null : json_decode((string) $f['datos'], true);

            return [
                'accion' => $f['accion'],
                'usuario' => trim((string) $f['usuario']) === '' ? null : trim((string) $f['usuario']),
                'rol' => $f['rol'],
                'datos' => is_array($datos) ? $datos : null,
                'created_at' => $f['created_at'],
            ];
        }, Database::connection()->select(
            "SELECT a.`accion`, a.`rol`, a.`datos`, a.`created_at`, CONCAT(u.`first_name`, ' ', u.`last_name`) AS usuario"
            . ' FROM `auditoria` a LEFT JOIN `users` u ON u.`id` = a.`user_id`'
            . ' WHERE a.`entidad` = ? AND a.`entidad_id` = ? ORDER BY a.`id`',
            [$entidad, $id]
        ));
    }

    /** @return array<string, mixed>|null */
    public function evidencia(int $id): ?array
    {
        return Database::connection()->selectOne('SELECT * FROM `novedad_evidencias` WHERE `id` = ?', [$id]);
    }

    /**
     * Quien puede ver una foto: quien reporto la novedad, o quien tiene el
     * permiso de ver ese tipo de novedad (super_admin siempre).
     *
     * @param array<string, mixed> $evidencia
     */
    public function puedeVerEvidencia(Model $usuario, array $evidencia): bool
    {
        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        $esIncidencia = $evidencia['entidad'] === 'incidencia';
        $permiso = $esIncidencia ? 'diad.incidencias.view' : 'diad.reclamaciones.view';

        if (method_exists($usuario, 'hasPermission') && $usuario->hasPermission($permiso)) {
            return true;
        }

        $dueno = Database::connection()->selectOne(
            $esIncidencia
                ? 'SELECT `reportado_por` AS u FROM `incidencias_mesa` WHERE `id` = ?'
                : 'SELECT `presentada_por` AS u FROM `reclamaciones_mesa` WHERE `id` = ?',
            [(int) $evidencia['entidad_id']]
        );

        return $dueno !== null && (int) $dueno['u'] === (int) $usuario->getKey();
    }

    /**
     * Contadores para el tablero del dia D.
     *
     * @return array{incidencias_abiertas: array<string, int>, incidencias_abiertas_total: int, criticas_sin_atender: int, reclamaciones_abiertas: int, reclamaciones_pendientes_respuesta: int}
     */
    public function resumen(): array
    {
        $db = Database::connection();
        $porGravedad = array_fill_keys(self::GRAVEDADES, 0);

        foreach ($db->select(
            "SELECT `gravedad`, COUNT(*) AS n FROM `incidencias_mesa`"
            . " WHERE `estado` IN ('abierta', 'en_revision', 'escalada') GROUP BY `gravedad`"
        ) as $f) {
            $porGravedad[(string) $f['gravedad']] = (int) $f['n'];
        }

        $criticas = $db->selectOne("SELECT COUNT(*) AS n FROM `incidencias_mesa` WHERE `gravedad` = 'critica' AND `estado` = 'abierta'");
        $abiertas = $db->selectOne("SELECT COUNT(*) AS n FROM `reclamaciones_mesa` WHERE `estado` <> 'cerrada'");
        $pendientes = $db->selectOne(
            "SELECT COUNT(*) AS n FROM `reclamaciones_mesa` WHERE `estado` <> 'cerrada' AND `respuesta_jurado` = 'pendiente'"
        );

        return [
            'incidencias_abiertas' => $porGravedad,
            'incidencias_abiertas_total' => array_sum($porGravedad),
            'criticas_sin_atender' => (int) ($criticas['n'] ?? 0),
            'reclamaciones_abiertas' => (int) ($abiertas['n'] ?? 0),
            'reclamaciones_pendientes_respuesta' => (int) ($pendientes['n'] ?? 0),
        ];
    }

    // =================================================================
    // Gestion (coordinacion y abogados)
    // =================================================================

    /**
     * Cambia estado, gravedad, asignacion o nota de una incidencia.
     *
     * @param array<string, mixed> $datos estado, gravedad, asignada_a, nota
     * @return array<string, mixed>|null la incidencia actualizada, o null si no existe
     */
    public function actualizarIncidencia(int $id, array $datos, Model $usuario): ?array
    {
        $db = Database::connection();
        $actual = $db->selectOne('SELECT * FROM `incidencias_mesa` WHERE `id` = ?', [$id]);

        if ($actual === null) {
            return null;
        }

        $errores = [];
        $nuevo = [];
        $nota = array_key_exists('nota', $datos) ? trim((string) $datos['nota']) : null;

        if (isset($datos['estado']) && $datos['estado'] !== '') {
            if (!in_array((string) $datos['estado'], self::ESTADOS_INCIDENCIA, true)) {
                $errores['estado'] = ['El estado no es válido.'];
            } else {
                $nuevo['estado'] = (string) $datos['estado'];
            }
        }

        if (isset($datos['gravedad']) && $datos['gravedad'] !== '') {
            if (!in_array((string) $datos['gravedad'], self::GRAVEDADES, true)) {
                $errores['gravedad'] = ['La gravedad no es válida.'];
            } else {
                $nuevo['gravedad'] = (string) $datos['gravedad'];
            }
        }

        if (array_key_exists('asignada_a', $datos)) {
            $asignada = $datos['asignada_a'] === null || $datos['asignada_a'] === '' ? null : (int) $datos['asignada_a'];

            if ($asignada !== null && !$this->usuarioCon($asignada, 'diad.incidencias.manage')) {
                $errores['asignada_a'] = ['La persona asignada no existe, está inactiva o no puede atender incidencias.'];
            } else {
                $nuevo['asignada_a'] = $asignada;
            }
        }

        if ($nota !== null && mb_strlen($nota) > 2000) {
            $errores['nota'] = ['La nota no puede superar 2000 caracteres.'];
        }

        $estadoFinal = $nuevo['estado'] ?? (string) $actual['estado'];
        $pasaAFinal = in_array($estadoFinal, self::ESTADOS_FINALES_INCIDENCIA, true) && $estadoFinal !== (string) $actual['estado'];

        if ($pasaAFinal && ($nota === null || mb_strlen($nota) < 10)) {
            $errores['nota'] = ['Para resolver o descartar la incidencia escribe una nota de al menos 10 caracteres.'];
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        if ($nota !== null && $nota !== '' && $nota !== (string) ($actual['nota_resolucion'] ?? '')) {
            $nuevo['nota_resolucion'] = $nota;
        }

        $cambios = $this->diferencias($actual, $nuevo);

        if ($cambios === []) {
            return $this->incidencia($id);
        }

        $ahora = Dates::nowString();
        $sets = [];
        $bind = [];

        foreach ($cambios as $campo => [$antes, $despues]) {
            $sets[] = "`{$campo}` = ?";
            $bind[] = $despues;
        }

        if (isset($cambios['estado'])) {
            if (in_array($estadoFinal, self::ESTADOS_FINALES_INCIDENCIA, true)) {
                array_push($sets, '`resuelta_por` = ?', '`resuelta_at` = ?');
                array_push($bind, (int) $usuario->getKey(), $ahora);
            } else {
                // Reabrir una incidencia cerrada: ya no esta resuelta.
                array_push($sets, '`resuelta_por` = NULL', '`resuelta_at` = NULL');
            }
        }

        $sets[] = '`updated_at` = ?';
        $bind[] = $ahora;
        $bind[] = $id;
        $db->affectingStatement('UPDATE `incidencias_mesa` SET ' . implode(', ', $sets) . ' WHERE `id` = ?', $bind);

        Auditoria::registrar('incidencia.actualizar', 'incidencia', $id, ['cambios' => $this->paraAuditoria($cambios)], $usuario);

        return $this->incidencia($id);
    }

    /**
     * Cambia estado, abogado, nota juridica o la respuesta del jurado de una reclamacion.
     *
     * @param array<string, mixed> $datos estado, abogado_id, nota_juridica, respuesta_jurado, detalle_respuesta, recuento_realizado
     * @return array<string, mixed>|null
     */
    public function actualizarReclamacion(int $id, array $datos, Model $usuario): ?array
    {
        $db = Database::connection();
        $actual = $db->selectOne('SELECT * FROM `reclamaciones_mesa` WHERE `id` = ?', [$id]);

        if ($actual === null) {
            return null;
        }

        $errores = [];
        $nuevo = [];

        if (isset($datos['estado']) && $datos['estado'] !== '') {
            if (!in_array((string) $datos['estado'], self::ESTADOS_RECLAMACION, true)) {
                $errores['estado'] = ['El estado no es válido.'];
            } else {
                $nuevo['estado'] = (string) $datos['estado'];
            }
        }

        if (isset($datos['respuesta_jurado']) && $datos['respuesta_jurado'] !== '') {
            if (!in_array((string) $datos['respuesta_jurado'], self::RESPUESTAS, true)) {
                $errores['respuesta_jurado'] = ['La respuesta del jurado no es válida.'];
            } else {
                $nuevo['respuesta_jurado'] = (string) $datos['respuesta_jurado'];
            }
        }

        if (array_key_exists('abogado_id', $datos)) {
            $abogado = $datos['abogado_id'] === null || $datos['abogado_id'] === '' ? null : (int) $datos['abogado_id'];

            if ($abogado !== null && !$this->usuarioCon($abogado, 'diad.reclamaciones.manage')) {
                $errores['abogado_id'] = ['El abogado no existe, está inactivo o no puede gestionar reclamaciones.'];
            } else {
                $nuevo['abogado_id'] = $abogado;
            }
        }

        foreach (['nota_juridica' => 4000, 'detalle_respuesta' => 1000] as $campo => $maximo) {
            if (!array_key_exists($campo, $datos)) {
                continue;
            }

            $texto = trim((string) $datos[$campo]);

            if (mb_strlen($texto) > $maximo) {
                $errores[$campo] = ["El texto no puede superar {$maximo} caracteres."];
            } else {
                $nuevo[$campo] = $texto === '' ? null : $texto;
            }
        }

        if (array_key_exists('recuento_realizado', $datos)) {
            $valor = $datos['recuento_realizado'];
            $nuevo['recuento_realizado'] = $valor === null || $valor === '' ? null : (int) filter_var($valor, FILTER_VALIDATE_BOOLEAN);
        }

        $estadoFinal = $nuevo['estado'] ?? (string) $actual['estado'];
        $notaFinal = array_key_exists('nota_juridica', $nuevo) ? (string) ($nuevo['nota_juridica'] ?? '') : (string) ($actual['nota_juridica'] ?? '');

        if ($estadoFinal === 'cerrada' && (string) $actual['estado'] !== 'cerrada' && mb_strlen($notaFinal) < 10) {
            $errores['nota_juridica'] = ['Para cerrar la reclamación escribe la nota jurídica (al menos 10 caracteres).'];
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        $cambios = $this->diferencias($actual, $nuevo);

        if ($cambios === []) {
            return $this->reclamacion($id);
        }

        $ahora = Dates::nowString();
        $sets = [];
        $bind = [];

        foreach ($cambios as $campo => [$antes, $despues]) {
            $sets[] = "`{$campo}` = ?";
            $bind[] = $despues;
        }

        if (isset($cambios['estado'])) {
            if ($estadoFinal === 'cerrada') {
                array_push($sets, '`cerrada_por` = ?', '`cerrada_at` = ?');
                array_push($bind, (int) $usuario->getKey(), $ahora);
            } else {
                array_push($sets, '`cerrada_por` = NULL', '`cerrada_at` = NULL');
            }
        }

        $sets[] = '`updated_at` = ?';
        $bind[] = $ahora;
        $bind[] = $id;
        $db->affectingStatement('UPDATE `reclamaciones_mesa` SET ' . implode(', ', $sets) . ' WHERE `id` = ?', $bind);

        Auditoria::registrar('reclamacion.actualizar', 'reclamacion', $id, ['cambios' => $this->paraAuditoria($cambios)], $usuario);

        return $this->reclamacion($id);
    }

    /**
     * Personas activas cuyo rol concede el permiso (para elegir a quien asignar
     * una incidencia o una reclamacion).
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function usuariosCon(string $permiso): array
    {
        $salida = [];

        foreach (Database::connection()->select(
            "SELECT u.`id`, CONCAT(u.`first_name`, ' ', u.`last_name`) AS nombre, r.`permissions`"
            . ' FROM `users` u INNER JOIN `roles` r ON r.`id` = u.`role_id`'
            . ' WHERE u.`is_active` = 1 AND u.`deleted_at` IS NULL ORDER BY u.`first_name`, u.`last_name`'
        ) as $f) {
            $concedidos = json_decode((string) $f['permissions'], true);

            foreach (is_array($concedidos) ? $concedidos : [] as $item) {
                if (!is_string($item)) {
                    continue;
                }

                if ($item === '*' || $item === $permiso
                    || (str_ends_with($item, '.*') && str_starts_with($permiso, substr($item, 0, -1)))) {
                    $salida[] = ['id' => (int) $f['id'], 'nombre' => trim((string) $f['nombre'])];

                    break;
                }
            }
        }

        return $salida;
    }

    // =================================================================
    // Internos
    // =================================================================

    /** Filtro "solo con foto a revisar": acepta 1, '1', true, 'on', 'si'. */
    private static function filtroActivo(mixed $valor): bool
    {
        return in_array(strtolower(trim((string) $valor)), ['1', 'true', 'on', 'si'], true);
    }

    private function selectIncidencias(): string
    {
        return 'SELECT i.*, m.`numero` AS mesa_numero, p.`nombre` AS puesto, p.`codigo` AS puesto_codigo,'
            . ' mu.`id` AS municipio_id, mu.`nombre` AS municipio,'
            . " CONCAT(ur.`first_name`, ' ', ur.`last_name`) AS reportado_por_nombre,"
            . " CONCAT(ua.`first_name`, ' ', ua.`last_name`) AS asignada_a_nombre,"
            . " (SELECT COUNT(*) FROM `novedad_evidencias` e WHERE e.`entidad` = 'incidencia' AND e.`entidad_id` = i.`id`) AS fotos"
            . ' FROM `incidencias_mesa` i'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = i.`puesto_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' LEFT JOIN `mesas` m ON m.`id` = i.`mesa_id`'
            . ' INNER JOIN `users` ur ON ur.`id` = i.`reportado_por`'
            . ' LEFT JOIN `users` ua ON ua.`id` = i.`asignada_a`';
    }

    private function selectReclamaciones(): string
    {
        return 'SELECT r.*, m.`numero` AS mesa_numero, p.`id` AS puesto_id, p.`nombre` AS puesto, p.`codigo` AS puesto_codigo,'
            . ' mu.`id` AS municipio_id, mu.`nombre` AS municipio, c.`nombre` AS cargo,'
            . " CONCAT(up.`first_name`, ' ', up.`last_name`) AS presentada_por_nombre,"
            . " CONCAT(ua.`first_name`, ' ', ua.`last_name`) AS abogado_nombre,"
            . " (SELECT COUNT(*) FROM `novedad_evidencias` e WHERE e.`entidad` = 'reclamacion' AND e.`entidad_id` = r.`id`) AS fotos"
            . ' FROM `reclamaciones_mesa` r'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`mesa_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' LEFT JOIN `election_positions` c ON c.`id` = r.`election_position_id`'
            . ' INNER JOIN `users` up ON up.`id` = r.`presentada_por`'
            . ' LEFT JOIN `users` ua ON ua.`id` = r.`abogado_id`';
    }

    /** @param array<string, mixed> $f */
    private function formatearIncidencia(array $f): array
    {
        return [
            'id' => (int) $f['id'],
            'tipo' => $f['tipo'],
            'tipo_etiqueta' => self::TIPOS[(string) $f['tipo']][0] ?? (string) $f['tipo'],
            'gravedad' => $f['gravedad'],
            'estado' => $f['estado'],
            'descripcion' => $f['descripcion'],
            'puesto_id' => (int) $f['puesto_id'],
            'puesto' => $f['puesto'],
            'puesto_codigo' => $f['puesto_codigo'],
            'municipio_id' => (int) $f['municipio_id'],
            'municipio' => $f['municipio'],
            'mesa_id' => $f['mesa_id'] === null ? null : (int) $f['mesa_id'],
            'mesa_numero' => $f['mesa_numero'],
            'ocurrida_at' => $f['ocurrida_at'],
            'latitud' => $f['latitud'] === null ? null : (float) $f['latitud'],
            'longitud' => $f['longitud'] === null ? null : (float) $f['longitud'],
            'uuid_cliente' => $f['uuid_cliente'],
            'reportado_por' => (int) $f['reportado_por'],
            'reportado_por_nombre' => $f['reportado_por_nombre'],
            'asignada_a' => $f['asignada_a'] === null ? null : (int) $f['asignada_a'],
            'asignada_a_nombre' => $f['asignada_a_nombre'],
            'resuelta_por' => $f['resuelta_por'] === null ? null : (int) $f['resuelta_por'],
            'resuelta_at' => $f['resuelta_at'],
            'nota_resolucion' => $f['nota_resolucion'],
            'fotos' => (int) $f['fotos'],
            'requiere_revision_foto' => (int) ($f['requiere_revision_foto'] ?? 0) === 1,
            'created_at' => $f['created_at'],
            'updated_at' => $f['updated_at'],
        ];
    }

    /** @param array<string, mixed> $f */
    private function formatearReclamacion(array $f): array
    {
        return [
            'id' => (int) $f['id'],
            'mesa_id' => (int) $f['mesa_id'],
            'mesa_numero' => $f['mesa_numero'],
            'puesto_id' => (int) $f['puesto_id'],
            'puesto' => $f['puesto'],
            'puesto_codigo' => $f['puesto_codigo'],
            'municipio_id' => (int) $f['municipio_id'],
            'municipio' => $f['municipio'],
            'precount_record_id' => $f['precount_record_id'] === null ? null : (int) $f['precount_record_id'],
            'election_position_id' => $f['election_position_id'] === null ? null : (int) $f['election_position_id'],
            'cargo' => $f['cargo'],
            'causal' => $f['causal'],
            'causal_etiqueta' => self::CAUSALES[(string) $f['causal']][0] ?? (string) $f['causal'],
            'hechos' => $f['hechos'],
            'peticion' => $f['peticion'],
            'presentada_at' => $f['presentada_at'],
            'respuesta_jurado' => $f['respuesta_jurado'],
            'detalle_respuesta' => $f['detalle_respuesta'],
            'recuento_realizado' => $f['recuento_realizado'] === null ? null : (bool) $f['recuento_realizado'],
            'uuid_cliente' => $f['uuid_cliente'],
            'presentada_por' => (int) $f['presentada_por'],
            'presentada_por_nombre' => $f['presentada_por_nombre'],
            'estado' => $f['estado'],
            'abogado_id' => $f['abogado_id'] === null ? null : (int) $f['abogado_id'],
            'abogado_nombre' => $f['abogado_nombre'],
            'nota_juridica' => $f['nota_juridica'],
            'cerrada_at' => $f['cerrada_at'],
            'cerrada_por' => $f['cerrada_por'] === null ? null : (int) $f['cerrada_por'],
            'fotos' => (int) $f['fotos'],
            'requiere_revision_foto' => (int) ($f['requiere_revision_foto'] ?? 0) === 1,
            'created_at' => $f['created_at'],
            'updated_at' => $f['updated_at'],
        ];
    }

    /**
     * @param list<mixed> $bind
     * @param callable(array<string, mixed>): array<string, mixed> $formato
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function paginar(string $sqlTotal, string $sqlDatos, array $bind, int $pagina, int $porPagina, callable $formato): array
    {
        $db = Database::connection();
        $porPagina = max(1, min($porPagina, 200));
        $total = (int) ($db->selectOne($sqlTotal, $bind)['n'] ?? 0);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = max(1, min($pagina, $ultima));
        $desde = ($pagina - 1) * $porPagina;
        $filas = $db->select($sqlDatos . ' LIMIT ' . $porPagina . ' OFFSET ' . $desde, $bind);

        return [
            'data' => array_map($formato, $filas),
            'meta' => [
                'current_page' => $pagina,
                'last_page' => $ultima,
                'per_page' => $porPagina,
                'total' => $total,
                'from' => $total === 0 ? 0 : $desde + 1,
                'to' => $desde + count($filas),
            ],
        ];
    }

    /**
     * Campos que de verdad cambian: campo => [antes, despues].
     *
     * @param array<string, mixed> $actual
     * @param array<string, mixed> $nuevo
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diferencias(array $actual, array $nuevo): array
    {
        $cambios = [];

        foreach ($nuevo as $campo => $valor) {
            $antes = $actual[$campo] ?? null;

            if ($antes === null && $valor === null) {
                continue;
            }

            if ($antes !== null && $valor !== null && (string) $antes === (string) $valor) {
                continue;
            }

            $cambios[$campo] = [$antes, $valor];
        }

        return $cambios;
    }

    /**
     * Las notas largas no se copian enteras a la auditoria: solo su longitud.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $cambios
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function paraAuditoria(array $cambios): array
    {
        foreach (['nota_resolucion', 'nota_juridica', 'detalle_respuesta'] as $campo) {
            if (isset($cambios[$campo])) {
                $cambios[$campo] = [
                    $cambios[$campo][0] === null ? null : mb_substr((string) $cambios[$campo][0], 0, 200),
                    $cambios[$campo][1] === null ? null : mb_substr((string) $cambios[$campo][1], 0, 200),
                ];
            }
        }

        return $cambios;
    }

    /** El usuario existe, esta activo y su rol incluye el permiso. */
    private function usuarioCon(int $userId, string $permiso): bool
    {
        $usuario = User::find($userId);

        return $usuario !== null
            && (bool) $usuario->getAttribute('is_active')
            && $usuario->hasPermission($permiso);
    }

    private function rolDe(Model $usuario): string
    {
        $rol = $usuario->role;

        return $rol instanceof Model ? (string) $rol->getAttribute('name') : '';
    }

    private function puedeReportarMesa(Model $usuario, int $mesaId): bool
    {
        return in_array($this->rolDe($usuario), self::ROLES_SIN_ASIGNACION, true)
            || TestigoAsignacion::cubreMesa((int) $usuario->getKey(), $mesaId);
    }

    /** Para la incidencia de puesto sin mesa: basta una asignacion activa en ese puesto (mesa o puesto completo). */
    private function puedeReportarPuesto(Model $usuario, int $puestoId): bool
    {
        if (in_array($this->rolDe($usuario), self::ROLES_SIN_ASIGNACION, true)) {
            return true;
        }

        return Database::connection()->selectOne(
            'SELECT 1 AS ok FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu'
            . '   ON cu.`user_id` = a.`user_id` AND cu.`campana_id` = a.`campana_id` AND cu.`is_active` = 1'
            . ' WHERE a.`user_id` = ? AND a.`is_active` = 1 AND a.`puesto_votacion_id` = ? LIMIT 1',
            [(int) $usuario->getKey(), $puestoId]
        ) !== null;
    }

    /**
     * Id de la fila previa con ese uuid si es del mismo usuario; 409 si es de otro.
     */
    private function previaPorUuid(string $tabla, string $columnaDueno, string $uuid, int $usuarioId): ?int
    {
        $fila = Database::connection()->selectOne(
            "SELECT `id`, `{$columnaDueno}` AS dueno FROM `{$tabla}` WHERE `uuid_cliente` = ? LIMIT 1",
            [$uuid]
        );

        if ($fila === null) {
            return null;
        }

        if ((int) $fila['dueno'] !== $usuarioId) {
            throw new HttpException('Este identificador de envio pertenece a otro usuario.', 409);
        }

        return (int) $fila['id'];
    }

    /** @param array<string, mixed> $datos */
    private function uuidDe(array $datos): ?string
    {
        $uuid = $datos['uuid_cliente'] ?? null;

        if ($uuid === null || $uuid === '') {
            return null;
        }

        if (!is_string($uuid) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
            throw new ValidationException(['uuid_cliente' => ['El identificador de envío no es válido.']]);
        }

        return strtolower($uuid);
    }

    /**
     * Fecha del hecho que informa el cliente (puede haber ocurrido horas antes
     * si estaba sin conexion). Si falta, no se entiende o esta en el futuro, se usa la hora del servidor.
     */
    private function fecha(mixed $valor): string
    {
        $ahora = Dates::now();

        if (is_string($valor) && $valor !== '') {
            $fecha = Dates::parse($valor);

            if ($fecha !== null && $fecha->getTimestamp() <= $ahora->getTimestamp() + 600) {
                return Dates::toSql($fecha->setTimezone(Dates::timezone()));
            }
        }

        return Dates::toSql($ahora);
    }

    /**
     * Coordenadas dentro de Colombia; fuera de rango (o a medias) se descartan sin rechazar el reporte.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function coordenadas(mixed $lat, mixed $lon): array
    {
        if (!is_numeric($lat) || !is_numeric($lon)) {
            return [null, null];
        }

        $lat = (float) $lat;
        $lon = (float) $lon;

        if ($lat < -4.3 || $lat > 13.6 || $lon < -82.0 || $lon > -66.0) {
            return [null, null];
        }

        return [round($lat, 7), round($lon, 7)];
    }
}
