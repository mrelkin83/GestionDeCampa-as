<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Models\Candidato;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\MesaCargoStatus;
use App\Models\PrecountMetadata;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PrecountVote;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\ActaEstadoService;
use App\Services\ActaVersionObsoletaException;
use App\Services\ActaImagenService;
use App\Services\AgregadosService;
use App\Services\Auditoria;
use App\Services\Autenticidad\AutenticidadService;
use App\Services\Autenticidad\MetadatosCliente;
use App\Services\CargoTerritorioService;
use App\Services\E14\CalidadFotoEnvio;
use App\Services\E14\LecturaActaService;
use App\Services\ResultadosPreconteoService;

/**
 * Preconteo electoral del dia D.
 *
 * Dos superficies distintas. Las consultas de catalogo, resultados,
 * progreso y alertas son publicas: son datos de transparencia electoral
 * que consumen el tablero y las apps de testigos aun sin sesion. La
 * captura y la validacion de actas van detras de la autenticacion, y
 * validar es ademas accion de coordinacion.
 */
final class PrecountController extends Controller
{
    /** Imagenes de acta que se aceptan por reporte. */
    private const MAX_IMAGENES = 5;
    /** Intentos al insertar un acta ante una colision de version simultanea. */
    private const INTENTOS_VERSION = 3;

    /** Roles que pueden capturar actas de cualquier mesa. */
    private const ROLES_SIN_ASIGNACION = ['coordinador', 'admin_campana', 'super_admin'];

    public function __construct(
        private readonly AgregadosService $agregados = new AgregadosService(),
        private readonly ActaImagenService $imagenes = new ActaImagenService(),
        private readonly ActaEstadoService $estados = new ActaEstadoService(),
        private readonly LecturaActaService $lecturas = new LecturaActaService(),
        private readonly CargoTerritorioService $territorio = new CargoTerritorioService(),
        private readonly AutenticidadService $autenticidad = new AutenticidadService(),
        private readonly CalidadFotoEnvio $calidadFotos = new CalidadFotoEnvio(),
        private readonly ResultadosPreconteoService $resultados = new ResultadosPreconteoService()
    ) {
    }

    // -----------------------------------------------------------------
    // Catalogos (publico)
    // -----------------------------------------------------------------

    public function getElecciones(): Response
    {
        $query = Election::query();
        Election::scopeActivas($query);

        /** @var list<Election> $elecciones */
        $elecciones = $query->orderBy('elections.fecha', 'desc')->get();

        $datos = array_map(static fn (Election $e): array => [
            'id' => (int) $e->getKey(),
            'year' => $e->getAttribute('year'),
            'tipo' => $e->getAttribute('tipo'),
            'fecha' => Dates::iso($e->getAttribute('fecha')),
            'nombre' => $e->getAttribute('nombre'),
        ], $elecciones);

        // Datos de ejemplo solo fuera de produccion. En un sistema de
        // resultados en vivo, devolver una eleccion inventada cuando la
        // base esta vacia es un riesgo real: 'is_example_data' deja que el
        // cliente decida si la muestra o prefiere el estado vacio.
        $esEjemplo = false;

        if ($datos === [] && !$this->enProduccion()) {
            $esEjemplo = true;
            $datos = [[
                'id' => 1,
                'year' => 2027,
                'tipo' => 'territorial',
                'fecha' => '2027-10-24',
                'nombre' => 'Elecciones Territoriales 2027 (ejemplo)',
            ]];
        }

        return Response::json([
            'success' => true,
            'is_example_data' => $esEjemplo,
            'data' => $datos,
        ]);
    }

    public function getCargosByEleccion(Request $request, string $eleccionId): Response
    {
        if (Election::find((int) $eleccionId) === null) {
            return $this->notFound('Eleccion no encontrada');
        }

        /** @var list<ElectionPosition> $cargos */
        $cargos = ElectionPosition::where('election_positions.election_id', '=', (int) $eleccionId)
            ->orderBy('election_positions.nivel')
            ->orderBy('election_positions.nombre')
            ->get();

        // Con ?mesa_id= solo los cargos que aplican a esa mesa (territorio del cargo).
        $mesaFiltro = (int) $request->input('mesa_id', 0);

        if ($mesaFiltro > 0) {
            $aplican = array_column($this->territorio->cargosDeMesa($mesaFiltro, (int) $eleccionId), 'id');
            $cargos = array_values(array_filter(
                $cargos,
                static fn (ElectionPosition $c): bool => in_array((int) $c->getKey(), array_map('intval', $aplican), true)
            ));
        }

        $datos = array_map(static fn (ElectionPosition $c): array => [
            'id' => (int) $c->getKey(),
            'tipo' => $c->getAttribute('tipo'),
            'nombre' => $c->getAttribute('nombre'),
            'nivel' => $c->getAttribute('nivel'),
            'departamento_id' => $c->getAttribute('departamento_id') === null ? null : (int) $c->getAttribute('departamento_id'),
            'municipio_id' => $c->getAttribute('municipio_id') === null ? null : (int) $c->getAttribute('municipio_id'),
            'zona_electoral_id' => $c->getAttribute('zona_electoral_id') === null ? null : (int) $c->getAttribute('zona_electoral_id'),
            'curules' => $c->getAttribute('curules') === null ? null : (int) $c->getAttribute('curules'),
            'tipo_eleccion' => CargoTerritorioService::tipoEleccion((string) $c->getAttribute('tipo'), $c->getAttribute('tipo_eleccion')),
        ], $cargos);

        $esEjemplo = false;

        if ($datos === [] && !$this->enProduccion()) {
            $esEjemplo = true;
            $datos = [
                ['id' => 1, 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia (ejemplo)', 'nivel' => 'municipal'],
                ['id' => 2, 'tipo' => 'concejo', 'nombre' => 'Concejo Municipal (ejemplo)', 'nivel' => 'municipal'],
                ['id' => 3, 'tipo' => 'gobernacion', 'nombre' => 'Gobernacion (ejemplo)', 'nivel' => 'departamental'],
                ['id' => 4, 'tipo' => 'asamblea', 'nombre' => 'Asamblea Departamental (ejemplo)', 'nivel' => 'departamental'],
            ];
        }

        return Response::json([
            'success' => true,
            'is_example_data' => $esEjemplo,
            'data' => $datos,
        ]);
    }

    public function getCandidatosByCargo(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
        ]);

        $query = Candidato::where('candidates.election_position_id', '=', (int) $datos['election_position_id']);
        Candidato::scopeActivos($query);

        // Por lista (la fila de agrupacion de cada lista primero) y luego por orden de inscripcion o numero.
        /** @var list<Candidato> $candidatos */
        $candidatos = $query->orderBy('candidates.lista_id')
            ->orderBy('candidates.tipo')
            ->orderBy('candidates.orden_inscripcion')
            ->orderBy('candidates.numero_tarjeton')
            ->get();

        // Listas del cargo (corporaciones): el formulario del testigo agrupa por ellas. Sin listas, [].
        $listas = array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'numero' => $l['numero'],
            'nombre' => $l['nombre'],
            'tipo' => $l['tipo'],
            'es_coalicion' => (bool) $l['es_coalicion'],
        ], Database::connection()->select(
            'SELECT `id`, `numero`, `nombre`, `tipo`, `es_coalicion` FROM `listas`'
            . ' WHERE `election_position_id` = ? AND `activo` = 1 ORDER BY CAST(`numero` AS UNSIGNED), `numero`, `id`',
            [(int) $datos['election_position_id']]
        ));

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Candidato $c): array => [
                'id' => (int) $c->getKey(),
                'nombre' => $c->getAttribute('nombre'),
                'partido_politico' => $c->getAttribute('partido_politico'),
                'numero_tarjeton' => $c->getAttribute('numero_tarjeton'),
                'foto_url' => $c->getAttribute('foto_url'),
                'lista_id' => $c->getAttribute('lista_id') === null ? null : (int) $c->getAttribute('lista_id'),
                'tipo' => (string) ($c->getAttribute('tipo') ?? 'candidato'),
                'orden_inscripcion' => $c->getAttribute('orden_inscripcion') === null ? null : (int) $c->getAttribute('orden_inscripcion'),
            ], $candidatos),
            'listas' => $listas,
        ]);
    }

    // -----------------------------------------------------------------
    // Resultados, progreso y alertas (publico)
    // -----------------------------------------------------------------

    public function getResultados(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
            'scope_type' => 'required|in:MESA,PUESTO,COMUNA,MUNICIPIO,DEPARTAMENTO',
            'scope_id' => 'required|integer',
            'detalle' => 'nullable|boolean',
            'segundo_acepta' => 'nullable|boolean',
        ]);

        // Ruta publica de sondeo (el respaldo del SSE): el servicio comparte 2 s entre todos los clientes
        // del mismo cargo, ambito y opciones, para que 200 tableros no hagan 200 consultas por intervalo.
        $instantanea = $this->resultados->instantanea(
            (int) $datos['election_position_id'],
            (string) $datos['scope_type'],
            (int) $datos['scope_id'],
            [
                'detalle' => filter_var($datos['detalle'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'segundo_acepta' => filter_var($datos['segundo_acepta'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]
        );

        if ($instantanea === null) {
            return $this->notFound('Cargo no encontrado');
        }

        return $this->success($instantanea);
    }

    public function getProgreso(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
            'municipality_id' => 'nullable|integer',
            'departamento_id' => 'nullable|integer',
        ]);

        $cargoId = (int) $datos['election_position_id'];
        $filtro = $this->subconsultaDelFiltro($datos);

        // Una sola consulta agrupada por estado (antes cuatro COUNT) y el territorio como
        // subconsulta, no como una lista de ids (16.000 en un departamento grande).
        $sql = 'SELECT s.`estado`, COUNT(*) AS n FROM `mesa_cargo_status` s WHERE s.`cargo_id` = ?';
        $bindings = [$cargoId];

        if ($filtro !== null) {
            $sql .= ' AND s.`mesa_id` IN (' . $filtro[0] . ')';
            $bindings = [...$bindings, ...$filtro[1]];
        }

        $porEstado = [];

        foreach (Database::connection()->select($sql . ' GROUP BY s.`estado`', $bindings) as $f) {
            $porEstado[(string) $f['estado']] = (int) $f['n'];
        }

        $total = array_sum($porEstado);
        $reportadas = 0;

        foreach (MesaCargoStatus::REPORTADOS as $estado) {
            $reportadas += $porEstado[$estado] ?? 0;
        }

        // Actas recibidas en la ultima hora: medida honesta de actividad en
        // vivo. El tablero mostraba antes una cifra fija e inventada de
        // "testigos conectados"; no hay forma real de contarlos, porque las
        // apps no mantienen conexion abierta, solo envian la acta.
        $actas = PrecountRecord::where('precount_records.election_position_id', '=', $cargoId)
            ->where('precount_records.created_at', '>=', Dates::toSql(Dates::now()->modify('-1 hour')));

        if ($filtro !== null) {
            $actas->whereRaw('precount_records.polling_table_id IN (' . $filtro[0] . ')', $filtro[1]);
        }

        return $this->success([
            'election_position_id' => $cargoId,
            'total_mesas' => $total,
            'reportadas' => $reportadas,
            'observadas' => $porEstado['OBSERVADA'] ?? 0,
            'validadas' => $porEstado['VALIDADA'] ?? 0,
            'pendientes' => $total - $reportadas,
            'porcentaje_avance' => $total > 0 ? round(($reportadas / $total) * 100, 2) : 0,
            'actas_ultima_hora' => $actas->count(),
        ]);
    }

    /** Alertas automaticas sin resolver de un cargo. */
    public function getAlertas(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
            'municipality_id' => 'nullable|integer',
            'departamento_id' => 'nullable|integer',
        ]);

        $filtro = $this->subconsultaDelFiltro($datos);

        $sql = 'SELECT v.`id`, v.`tipo`, v.`severidad`, v.`mensaje`, v.`created_at`,'
            . ' r.`polling_table_id`, m.`numero` AS mesa_numero'
            . ' FROM `precount_validations` v'
            . ' INNER JOIN `precount_records` r ON r.`id` = v.`precount_record_id`'
            . ' LEFT JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' WHERE v.`resuelta` = 0 AND r.`election_position_id` = ?'
            // Ruta publica: nada derivado de la IA (segundo lector independiente).
            . ' AND ' . PrecountValidation::sqlSinIa();

        $bindings = [(int) $datos['election_position_id']];

        if ($filtro !== null) {
            $sql .= ' AND r.`polling_table_id` IN (' . $filtro[0] . ')';
            $bindings = [...$bindings, ...$filtro[1]];
        }

        // Primero lo critico: es el orden en que un coordinador necesita
        // verlas el dia de la eleccion.
        $sql .= " ORDER BY CASE v.`severidad` WHEN 'CRITICAL' THEN 0 WHEN 'WARNING' THEN 1 ELSE 2 END,"
            . ' v.`created_at` DESC LIMIT 50';

        $filas = Database::connection()->select($sql, $bindings);

        return $this->success(array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'tipo' => $f['tipo'],
            'severidad' => $f['severidad'],
            'mensaje' => $f['mensaje'],
            'mesa_id' => (int) $f['polling_table_id'],
            'mesa_numero' => $f['mesa_numero'],
            'created_at' => Dates::iso(Dates::parse((string) $f['created_at'])),
        ], $filas));
    }

    // -----------------------------------------------------------------
    // Captura y validacion (autenticado)
    // -----------------------------------------------------------------

    public function storeActa(Request $request): Response
    {
        $datos = $this->validate($request, [
            'polling_table_id' => 'required|integer|exists:mesas,id',
            'election_position_id' => 'required|integer|exists:election_positions,id',
            'total_sufragantes' => 'required|integer|min:0',
            'votos_nulos' => 'required|integer|min:0',
            'votos_no_marcados' => 'required|integer|min:0',
            'votos_blanco' => 'nullable|integer|min:0',
            'uuid_cliente' => ['nullable', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i'],
            'resultados' => 'required|array',
            'observaciones' => 'nullable|string|max:1000',
            'imagenes_acta' => 'nullable|array',
            'gps' => 'nullable|array',
            'offline' => 'nullable|boolean',
        ]);

        $resultados = $this->resultadosValidos($datos['resultados'] ?? []);

        if ($resultados === null) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'resultados' => ['Cada resultado necesita candidate_id y votos, con votos mayor o igual a cero.'],
            ]);
        }

        $cargoId = (int) $datos['election_position_id'];

        // El cargo debe aplicar al territorio de la mesa (la Alcaldia de
        // Arauca no se reporta en una mesa de Saravena).
        if (!$this->territorio->aplicaAMesa($cargoId, (int) $datos['polling_table_id'])) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'election_position_id' => ['Este cargo no aplica al territorio de la mesa.'],
            ]);
        }

        $candidatosDelCargo = $this->candidatosDelCargo($cargoId);
        $ajenos = array_diff(array_column($resultados, 'candidate_id'), $candidatosDelCargo);

        // Cada voto tiene que ser de un candidato de ESTE cargo: si no, el
        // acta sumaria votos de una alcaldia al concejo.
        if ($ajenos !== []) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'resultados' => ['Hay candidatos que no pertenecen a este cargo electoral.'],
            ]);
        }

        $imagenes = array_slice(
            array_filter((array) ($datos['imagenes_acta'] ?? []), 'is_string'),
            0,
            self::MAX_IMAGENES,
            true // conserva el indice original: metadatos_imagenes[i] corresponde a imagenes_acta[i]
        );

        // Metadatos de cada foto que declara la PWA (EXIF previo a la compresion, origen,
        // fecha del archivo). Opcionales y solo indicios: lo malformado se descarta, jamas
        // se rechaza el acta por esto.
        $metadatosEntrada = $request->input('metadatos_imagenes');
        $metadatosEntrada = is_array($metadatosEntrada) ? $metadatosEntrada : [];
        $metadatosImagenes = [];

        foreach (array_keys($imagenes) as $indice) {
            $limpio = MetadatosCliente::sanear($metadatosEntrada[$indice] ?? null);

            if ($limpio !== null) {
                $metadatosImagenes[$indice] = $limpio;
            }
        }

        // Calidad de cada foto (Fase F1): evaluacion propia del servidor + lo que declara la PWA
        // (`calidad_fotos[i]`, opcional). Se calcula aqui, antes del candado y la transaccion, porque
        // decodificar la foto cuesta. Nunca rechaza ni rompe el envio: sin resultado, se sigue igual.
        $calidades = [];

        try {
            $calidades = $this->calidadFotos->analizar(
                $imagenes,
                $request->input('calidad_fotos'),
                fn (string $imagen): ?string => $this->imagenes->decodificar($imagen)
            );
        } catch (\Throwable $e) {
            Logger::error('No se pudo evaluar la calidad de las fotos del acta', ['error' => $e->getMessage()]);
        }

        $usuario = $this->user($request);
        $gps = (array) ($datos['gps'] ?? []);

        // Un testigo solo reporta las mesas que tiene asignadas. Coordinacion
        // y administracion pueden capturar en nombre de un testigo.
        if (!in_array($this->rolDelUsuario($usuario), self::ROLES_SIN_ASIGNACION, true)
            && !TestigoAsignacion::cubreMesa((int) $usuario->getKey(), (int) $datos['polling_table_id'])
        ) {
            return $this->forbidden('La mesa no está asignada a este testigo');
        }

        // Idempotencia: un reintento con el mismo uuid_cliente no crea otra version.
        $uuid = isset($datos['uuid_cliente']) ? strtolower((string) $datos['uuid_cliente']) : null;

        if ($uuid !== null) {
            $previa = $this->actaPorUuid($uuid, $usuario);

            if ($previa !== null) {
                return $previa;
            }
        }

        // Serializa los envios de la MISMA mesa y cargo (reenvios simultaneos del testigo, dos
        // dispositivos): en la prueba de carga, 5 envios a la vez de una mesa daban 20 % de 500
        // (colision de version o interbloqueo) y miles de esperas de bloqueo de fila. Con el
        // candado, el segundo espera al primero, ve su acta ya confirmada y responde como reintento.
        $candado = $this->tomarCandadoActa((int) $datos['polling_table_id'], $cargoId);

        try {
        if ($candado && $uuid !== null) {
            $previa = $this->actaPorUuid($uuid, $usuario);

            if ($previa !== null) {
                return $previa;
            }
        }

        $imagenesRechazadas = 0;
        $evidenciasParaLeer = [];
        $intento = 0;

        // Dos envios simultaneos de la misma mesa/cargo pueden calcular la misma
        // version: gana uno (unique_acta_version) y el otro recalcula y reintenta.
        do {
        $reintentar = false;
        ++$intento;

        try {
            $resultado = Database::connection()->transaction(
            function () use ($datos, $resultados, $cargoId, $uuid, $imagenes, $metadatosImagenes, $calidades, $usuario, $gps, $request, &$imagenesRechazadas, &$evidenciasParaLeer): array {
                $mesaId = (int) $datos['polling_table_id'];
                $imagenesRechazadas = 0;
                $evidenciasParaLeer = [];
                $calidadGuardada = [];

                // Cada reporte guarda su propia version: una correccion no
                // borra lo que se dijo antes.
                $version = PrecountRecord::siguienteVersion($mesaId, $cargoId);

                $record = PrecountRecord::create([
                    'polling_table_id' => $mesaId,
                    'election_position_id' => $cargoId,
                    'version' => $version,
                    'total_sufragantes' => $datos['total_sufragantes'],
                    'uuid_cliente' => $uuid,
                    'votos_nulos' => $datos['votos_nulos'],
                    'votos_blanco' => (int) ($datos['votos_blanco'] ?? 0),
                    // Sin votos_blanco en la peticion el 0 no es una cifra del testigo.
                    'blanco_reportado' => isset($datos['votos_blanco']),
                    'votos_no_marcados' => $datos['votos_no_marcados'],
                    'observaciones' => $datos['observaciones'] ?? null,
                    'estado' => PrecountRecord::ESTADO_CARGADA,
                ]);

                foreach ($resultados as $voto) {
                    PrecountVote::create([
                        'precount_record_id' => $record->getKey(),
                        'candidate_id' => $voto['candidate_id'],
                        'votos' => $voto['votos'],
                    ]);
                }

                foreach ($imagenes as $indice => $imagen) {
                    // Una imagen invalida no tumba el reporte, pero se avisa.
                    $evidencia = $this->imagenes->guardar((int) $record->getKey(), $imagen);

                    if ($evidencia === null) {
                        ++$imagenesRechazadas;
                    } elseif ($evidencia->getAttribute('imagen_url') !== 'pendiente') {
                        $evidenciasParaLeer[] = (int) $evidencia->getKey();

                        if (isset($calidades[$indice])) {
                            $this->calidadFotos->registrar($evidencia, $calidades[$indice]);
                            $calidadGuardada[] = $calidades[$indice];
                        }

                        if (isset($metadatosImagenes[$indice])) {
                            $this->autenticidad->registrarMetadatosCliente($record, (int) $evidencia->getKey(), $metadatosImagenes[$indice]);
                        }
                    }
                }

                PrecountMetadata::create([
                    'precount_record_id' => $record->getKey(),
                    'reportado_por_usuario_id' => $usuario->getKey(),
                    'rol' => $this->rolDelUsuario($usuario),
                    'gps_lat' => is_numeric($gps['lat'] ?? null) ? $gps['lat'] : null,
                    'gps_lng' => is_numeric($gps['lng'] ?? null) ? $gps['lng'] : null,
                    'dispositivo' => $request->header('User-Agent'),
                    'offline' => (bool) ($datos['offline'] ?? false),
                    'sincronizado_at' => Dates::nowString(),
                ]);

                $alertas = $this->ejecutarValidaciones($record);
                // Calidad de la foto: FOTO_BAJA_CALIDAD (WARNING) o FOTO_RECHAZADA_FORZADA (CRITICAL).
                array_push($alertas, ...$this->calidadFotos->alertas($record, $calidadGuardada));
                $hayCriticas = false;

                foreach ($alertas as $alerta) {
                    if ($alerta->getAttribute('severidad') === 'CRITICAL') {
                        $hayCriticas = true;
                    }
                }

                // Un acta con alertas criticas no se da por buena: queda
                // observada hasta que un coordinador la revise.
                $estado = $hayCriticas
                    ? PrecountRecord::ESTADO_OBSERVADA
                    : PrecountRecord::ESTADO_REPORTADA;

                $record->update(['estado' => $estado]);

                // Si la mesa ya tiene una version VALIDADA, esta queda
                // registrada con su estado y sus alertas, pero no mueve el
                // estado de la mesa ni los agregados hasta que coordinacion
                // la valide explicitamente.
                $this->estados->registrarVersionNueva($record, $estado);

                return [
                    'record_id' => (int) $record->getKey(),
                    'version' => $version,
                    'estado' => $estado,
                    'alertas' => array_map(
                        static fn (PrecountValidation $a): array => $a->toArray(),
                        $alertas
                    ),
                ];
            }
            );
        } catch (\PDOException $e) {
            if ((PrecountRecord::esColisionDeVersion($e) || self::esInterbloqueo($e)) && $intento < self::INTENTOS_VERSION) {
                $reintentar = true;

                continue;
            }

            // Dos envios simultaneos del mismo uuid: gana el primero y el otro responde como reintento.
            $previa = $uuid !== null && str_contains($e->getMessage(), 'uuid_cliente')
                ? $this->actaPorUuid($uuid, $usuario)
                : null;

            if ($previa === null) {
                throw $e;
            }

            return $previa;
        }
        } while ($reintentar);
        } finally {
            if ($candado) {
                $this->soltarCandadoActa((int) $datos['polling_table_id'], $cargoId);
            }
        }

        Auditoria::registrar('acta.crear', 'precount_record', (int) $resultado['record_id'], [
            'mesa_id' => (int) $datos['polling_table_id'],
            'cargo_id' => $cargoId,
            'version' => $resultado['version'],
            'estado' => $resultado['estado'],
            'offline' => (bool) ($datos['offline'] ?? false),
            'uuid_cliente' => $uuid,
        ]);

        $resultado['imagenes_rechazadas'] = $imagenesRechazadas;

        // La IA lee las fotos en segundo plano y solo despues del commit: el
        // envio del testigo nunca espera a la IA ni falla por ella.
        try {
            $this->lecturas->encolar($evidenciasParaLeer);
        } catch (\Throwable $e) {
            Logger::error('No se pudo encolar la lectura de las actas', ['error' => $e->getMessage()]);
        }

        // Autenticidad del E-14 (QR, huella de la foto, EXIF, lugar y cotejo con la
        // publicacion): tambien en segundo plano y sin poder tumbar el envio.
        try {
            $this->autenticidad->encolar((int) $resultado['record_id'], $evidenciasParaLeer);
        } catch (\Throwable $e) {
            Logger::error('No se pudo encolar la autenticidad del acta', ['error' => $e->getMessage()]);
        }

        return $this->created($resultado, 'Acta registrada exitosamente');
    }

    /** Candado de aplicacion (GET_LOCK) por mesa y cargo. False si no se obtuvo en 10 s: se sigue sin el. */
    private function tomarCandadoActa(int $mesaId, int $cargoId): bool
    {
        try {
            $fila = Database::connection()->selectOne('SELECT GET_LOCK(?, 10) AS ok', ["acta:{$mesaId}:{$cargoId}"]);

            return (int) ($fila['ok'] ?? 0) === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    private function soltarCandadoActa(int $mesaId, int $cargoId): void
    {
        try {
            Database::connection()->selectOne('SELECT RELEASE_LOCK(?) AS ok', ["acta:{$mesaId}:{$cargoId}"]);
        } catch (\Throwable) {
            // El candado se libera solo al cerrar la conexion.
        }
    }

    /** True si la excepcion es un interbloqueo de InnoDB (error 1213): la transaccion se puede repetir. */
    private static function esInterbloqueo(\PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1213 || str_contains($e->getMessage(), 'Deadlock found');
    }

    /**
     * Respuesta para un reintento: 200 con duplicada=true si el acta del uuid
     * es de este usuario, 409 si es de otro, o null si el uuid no existe.
     */
    private function actaPorUuid(string $uuid, \App\Core\Model $usuario): ?Response
    {
        $record = PrecountRecord::where('precount_records.uuid_cliente', '=', $uuid)->first();

        if ($record === null) {
            return null;
        }

        $dueno = Database::connection()->selectOne(
            'SELECT `reportado_por_usuario_id` FROM `precount_metadata` WHERE `precount_record_id` = ? LIMIT 1',
            [(int) $record->getKey()]
        );

        if ($dueno === null || (int) $dueno['reportado_por_usuario_id'] !== (int) $usuario->getKey()) {
            return $this->error('Este identificador de envio pertenece a otro usuario.', 409);
        }

        return $this->success([
            'record_id' => (int) $record->getKey(),
            'version' => (int) $record->getAttribute('version'),
            'estado' => $record->getAttribute('estado'),
            'alertas' => [],
            'imagenes_rechazadas' => 0,
            'duplicada' => true,
        ], 'Acta ya registrada');
    }

    public function resolverAlerta(Request $request, string $id): Response
    {
        $alerta = PrecountValidation::find((int) $id);

        if ($alerta === null) {
            return $this->notFound('Alerta no encontrada');
        }

        $datos = $this->validate($request, [
            'nota' => 'required|string|min:10|max:1000',
        ]);

        if ((bool) $alerta->getAttribute('resuelta')) {
            return $this->error('La alerta ya estaba resuelta.', 409);
        }

        $usuario = $this->user($request);
        $alerta->update([
            'resuelta' => true,
            'resuelta_at' => Dates::nowString(),
            'resuelta_por' => (int) $usuario->getKey(),
            'nota_resolucion' => trim((string) $datos['nota']),
        ]);

        Auditoria::registrar('alerta.resolver', 'precount_validation', (int) $alerta->getKey(), [
            'tipo' => $alerta->getAttribute('tipo'),
            'severidad' => $alerta->getAttribute('severidad'),
            'acta_id' => (int) $alerta->getAttribute('precount_record_id'),
            'nota' => trim((string) $datos['nota']),
        ]);

        return $this->success([
            'id' => (int) $alerta->getKey(),
            'resuelta' => true,
        ], 'Alerta resuelta');
    }

    public function validarActa(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->notFound('Acta no encontrada');
        }

        $datos = $this->validate($request, [
            'accion' => 'required|in:VALIDAR,OBSERVAR',
            'comentario' => 'nullable|string|max:1000',
        ]);

        try {
            $estado = $this->estados->resolver(
                $record,
                (string) $datos['accion'],
                isset($datos['comentario']) ? (string) $datos['comentario'] : null
            );
        } catch (ActaVersionObsoletaException $e) {
            return $this->error($e->getMessage(), 409);
        }

        $validar = $estado === PrecountRecord::ESTADO_VALIDADA;

        return $this->success([
            'record_id' => (int) $record->getKey(),
            'estado' => $estado,
        ], 'Acta ' . ($validar ? 'validada' : 'marcada como observada'));
    }

    /**
     * Lectura de IA a demanda de un acta (supervisor): ignora la politica de lectura
     * (todas | alertas | muestra), pero respeta el interruptor y el presupuesto de IA.
     * El trabajo corre en segundo plano; el resultado aparece en la revision del acta.
     */
    public function leerConIa(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->notFound('Acta no encontrada');
        }

        try {
            $encoladas = $this->lecturas->forzar($record);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 409);
        }

        Auditoria::registrar('acta.leer_ia', 'precount_record', (int) $record->getKey(), [
            'mesa_id' => (int) $record->getAttribute('polling_table_id'),
            'cargo_id' => (int) $record->getAttribute('election_position_id'),
            'fotos_encoladas' => $encoladas,
        ]);

        return $this->success([
            'record_id' => (int) $record->getKey(),
            'fotos_encoladas' => $encoladas,
        ], $encoladas > 0 ? 'Lectura con IA encolada.' : 'No hay fotos pendientes de leer con IA.');
    }

    public function listarActas(Request $request): Response
    {
        $datos = $this->validate($request, [
            'estado' => 'nullable|in:CARGADA,REPORTADA,OBSERVADA,VALIDADA,REEMPLAZADA',
            'municipality_id' => 'nullable|integer',
            'election_position_id' => 'nullable|integer',
        ]);

        $query = PrecountRecord::with(
            'votes',
            'metadata',
            'validations',
            'pollingTable.puestoVotacion.municipio'
        );

        // Quien no valida solo ve las actas que el mismo reporto: ni GPS, ni
        // dispositivo, ni usuario de otros testigos.
        if (!$this->puedeVerIa($request)) {
            $query->whereRaw(
                'EXISTS (SELECT 1 FROM `precount_metadata` pm WHERE pm.`precount_record_id` = `precount_records`.`id`'
                . ' AND pm.`reportado_por_usuario_id` = ?)',
                [(int) $this->user($request)->getKey()]
            );
        }

        if (isset($datos['estado'])) {
            PrecountRecord::scopeByEstado($query, (string) $datos['estado']);
        }

        if (isset($datos['election_position_id'])) {
            PrecountRecord::scopeByCargo($query, (int) $datos['election_position_id']);
        }

        if (isset($datos['municipality_id'])) {
            // Subconsulta, no lista de ids: un municipio grande tiene miles de mesas.
            [$sub, $subBind] = $this->agregados->subconsultaMesas('MUNICIPIO', (int) $datos['municipality_id']);
            $query->whereRaw('precount_records.polling_table_id IN (' . $sub . ')', $subBind);
        }

        [$perPage, $page] = $this->paginationParams($request, 50);
        $resultado = $query
            ->orderBy('precount_records.created_at', 'desc')
            ->orderBy('precount_records.id', 'desc')
            ->paginate($perPage, $page);

        // Sin permiso de validar no se muestra nada derivado de la IA: ni sus
        // alertas ni sus lecturas (el segundo lector debe seguir independiente).
        $veIa = $this->puedeVerIa($request);

        return $this->success([
            'data' => array_map(function (PrecountRecord $r) use ($veIa): array {
                $fila = $r->toArray();

                if (!$veIa && isset($fila['validations']) && is_array($fila['validations'])) {
                    $fila['validations'] = array_values(array_filter(
                        $fila['validations'],
                        static fn (array $v): bool => !in_array($v['tipo'] ?? '', PrecountValidation::TIPOS_RESERVADOS, true)
                    ));
                }

                // Defensa: ninguna de estas claves debe llegar a quien no valida.
                if (!$veIa) {
                    unset($fila['lecturas_ia'], $fila['ocr_text'], $fila['evidence']);
                }

                return $fila;
            }, $resultado['data']),
            'total' => $resultado['meta']['total'],
            'per_page' => $resultado['meta']['per_page'],
            'current_page' => $resultado['meta']['current_page'],
            'last_page' => $resultado['meta']['last_page'],
        ]);
    }

    // -----------------------------------------------------------------
    // Validaciones automaticas
    // -----------------------------------------------------------------

    /**
     * Comprueba la coherencia aritmetica del acta y deja constancia de lo
     * que no cuadra.
     *
     * @return list<PrecountValidation>
     */
    private function ejecutarValidaciones(PrecountRecord $record): array
    {
        $alertas = [];
        $sufragantes = (int) $record->getAttribute('total_sufragantes');
        $votosCandidatos = $record->getVotosCandidatosAttribute();
        $totalVotos = $record->getTotalVotosAttribute();

        if ($totalVotos !== $sufragantes) {
            $alertas[] = PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'SUMA_INVALIDA',
                'severidad' => 'CRITICAL',
                'mensaje' => "Suma de votos ({$totalVotos}) no coincide con sufragantes ({$sufragantes})",
            ]);
        }

        if ($votosCandidatos > $sufragantes) {
            $alertas[] = PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'VOTOS_SUPERAN_SUFRAGANTES',
                'severidad' => 'CRITICAL',
                'mensaje' => 'Votos por candidatos superan total de sufragantes',
            ]);
        }

        $yaValidada = PrecountRecord::where('precount_records.polling_table_id', '=', $record->getAttribute('polling_table_id'))
            ->where('precount_records.election_position_id', '=', $record->getAttribute('election_position_id'))
            ->where('precount_records.id', '!=', $record->getKey())
            ->where('precount_records.estado', '=', PrecountRecord::ESTADO_VALIDADA)
            ->exists();

        if ($yaValidada) {
            $alertas[] = PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'MESA_DUPLICADA',
                'severidad' => 'WARNING',
                'mensaje' => 'Esta mesa ya tiene un acta validada (version anterior)',
            ]);
        }

        return $alertas;
    }

    // -----------------------------------------------------------------
    // Interno
    // -----------------------------------------------------------------

    /**
     * Normaliza los resultados del acta. Devuelve null si alguno viene mal.
     *
     * @param mixed $resultados
     * @return list<array{candidate_id: int, votos: int}>|null
     */
    private function resultadosValidos(mixed $resultados): ?array
    {
        if (!is_array($resultados) || $resultados === []) {
            return null;
        }

        $limpios = [];

        foreach ($resultados as $fila) {
            if (!is_array($fila)) {
                return null;
            }

            $candidato = $fila['candidate_id'] ?? null;
            $votos = $fila['votos'] ?? null;

            if (!is_numeric($candidato) || !is_numeric($votos) || (int) $votos < 0) {
                return null;
            }

            $limpios[] = ['candidate_id' => (int) $candidato, 'votos' => (int) $votos];
        }

        return $limpios;
    }

    /** @return list<int> */
    private function candidatosDelCargo(int $cargoId): array
    {
        return array_map(
            static fn ($id): int => (int) $id,
            Candidato::where('candidates.election_position_id', '=', $cargoId)->pluck('candidates.id')
        );
    }

    /**
     * Subconsulta de ids de mesa que acota la consulta segun municipio o departamento,
     * o null si no hay filtro territorial.
     *
     * @param array<string, mixed> $datos
     * @return array{0: string, 1: list<int>}|null
     */
    private function subconsultaDelFiltro(array $datos): ?array
    {
        if (isset($datos['municipality_id'])) {
            return $this->agregados->subconsultaMesas('MUNICIPIO', (int) $datos['municipality_id']);
        }

        if (isset($datos['departamento_id'])) {
            return $this->agregados->subconsultaMesas('DEPARTAMENTO', (int) $datos['departamento_id']);
        }

        return null;
    }

    private function rolDelUsuario(\App\Core\Model $usuario): string
    {
        $rol = $usuario->role;

        return $rol instanceof \App\Core\Model
            ? (string) $rol->getAttribute('name')
            : 'testigo';
    }

    /** Solo quien valida actas (o super_admin) puede ver lo que leyo la IA. */
    private function puedeVerIa(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario instanceof User
            && ($usuario->hasRole('super_admin') || $usuario->hasPermission('diad.actas.validate'));
    }

    private function enProduccion(): bool
    {
        return Config::get('app.env') === 'production';
    }
}
