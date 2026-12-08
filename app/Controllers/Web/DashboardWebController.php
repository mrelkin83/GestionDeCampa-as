<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Support\CacheCorta;
use App\Core\Request;
use App\Core\Response;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\PrecountValidation;
use App\Services\AgregadosService;
use App\Services\AnalyticsService;
use App\Services\Anomalias\AnomaliasConsultaService;
use App\Services\CoberturaService;
use App\Services\E14\LecturaActaService;
use App\Services\NovedadService;
use App\Services\TerritorioTableroService;

/**
 * Tablero general y tablero del dia D.
 *
 * El tablero general resume los cuatro modulos con los mismos indicadores
 * que mostraba el de React. El del dia D sigue los resultados del
 * preconteo en vivo: aqui se renderiza el estado inicial en el servidor y
 * el flujo de eventos (SSE) lo va actualizando sin recargar.
 */
final class DashboardWebController extends WebController
{
    public function __construct(
        private readonly AnalyticsService $analytics = new AnalyticsService(),
        private readonly AgregadosService $agregados = new AgregadosService(),
        private readonly LecturaActaService $lecturas = new LecturaActaService(),
        private readonly CoberturaService $cobertura = new CoberturaService(),
        private readonly AnomaliasConsultaService $consultaAnomalias = new AnomaliasConsultaService(),
        private readonly TerritorioTableroService $territorio = new TerritorioTableroService()
    ) {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->vista($request, 'pages/dashboard/index', [
                'titulo' => 'Tablero',
                'resumen' => null,
            ]);
        }

        return $this->vista($request, 'pages/dashboard/index', [
            'titulo' => 'Tablero',
            'resumen' => $this->analytics->general($campanaId, []),
            'proximosEventos' => Database::connection()->select(
                'SELECT `id`, `nombre`, `tipo`, `fecha_inicio`, `total_confirmados`, `meta_asistentes`'
                . ' FROM `eventos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `fecha_inicio` > NOW()'
                . ' ORDER BY `fecha_inicio` LIMIT 5',
                [$campanaId]
            ),
            'ultimasDonaciones' => Database::connection()->select(
                'SELECT d.`id`, d.`monto`, d.`valor_estimado_especie`, d.`tipo`, d.`estado`, d.`fecha_donacion`,'
                . ' do.`nombres`, do.`apellidos`, do.`razon_social`'
                . ' FROM `donaciones` d INNER JOIN `donantes` do ON do.`id` = d.`donante_id`'
                . ' WHERE d.`campana_id` = ? AND d.`deleted_at` IS NULL'
                . ' ORDER BY d.`fecha_donacion` DESC, d.`id` DESC LIMIT 5',
                [$campanaId]
            ),
        ]);
    }

    /**
     * Tablero del dia D.
     *
     * El cargo y el ambito territorial llegan por la consulta; sin ellos
     * se toman el primer cargo de la eleccion activa y el departamento de
     * la campana, que es lo que un coordinador quiere ver al entrar.
     */
    public function diaD(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));

        $cargos = $this->cargosDisponibles();
        $cargoId = $request->integer('election_position_id', 0);

        if ($cargoId === 0 && $cargos !== []) {
            $cargoId = (int) $cargos[0]['id'];
        }

        $ambito = $request->string('scope_type', '');
        $ambitoId = $request->integer('scope_id', 0);

        // Sin ambito en la consulta se abre en la circunscripcion del cargo (el municipio del concejo, la comuna
        // de la JAL, el departamento de la asamblea); si el cargo no tiene territorio, el departamento de la campana.
        if (!in_array($ambito, AgregadosService::AMBITOS, true) || $ambitoId <= 0) {
            $porOmision = $cargoId > 0
                ? $this->territorio->ambitoPorOmision($cargoId, $campana?->getAttribute('departamento_id') === null ? null : (int) $campana->getAttribute('departamento_id'))
                : null;
            [$ambito, $ambitoId] = $porOmision ?? ['DEPARTAMENTO', 0];
        }

        $info = null;
        $alertas = [];
        $puedeRevisar = $this->puedeRevisarActas($request->user());
        $cadena = $ambitoId > 0 ? $this->territorio->cadena($ambito, $ambitoId) : [];

        if ($cargoId > 0 && $ambitoId > 0) {
            $info = $this->agregados->infoAmbito($ambito, $ambitoId, $cargoId);
            $alertas = Database::connection()->select(
                'SELECT v.`severidad`, v.`tipo`, v.`mensaje`, v.`precount_record_id` AS acta_id, m.`numero` AS mesa'
                . ' FROM `precount_validations` v'
                . ' INNER JOIN `precount_records` r ON r.`id` = v.`precount_record_id`'
                . ' LEFT JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
                . ' WHERE v.`resuelta` = 0 AND r.`election_position_id` = ?'
                // Sin permiso de validar no se ve nada derivado de la IA.
                . ($puedeRevisar ? '' : ' AND ' . PrecountValidation::sqlSinIa())
                . " ORDER BY CASE v.`severidad` WHEN 'CRITICAL' THEN 0 WHEN 'WARNING' THEN 1 ELSE 2 END,"
                . ' v.`created_at` DESC, v.`id` DESC LIMIT 10',
                [$cargoId]
            );
        }

        return $this->vista($request, 'pages/dashboard/dia-d', [
            'titulo' => 'Dia D',
            'testigos' => $this->panelTestigos($request, $campana?->getAttribute('departamento_id')),
            'novedades' => $this->panelNovedades($request->user()),
            'anomalias' => $this->consultaAnomalias->resumen() + ['conciliacion' => $this->consultaAnomalias->resumenConciliacion()],
            'cargos' => $cargos,
            'cargoId' => $cargoId,
            'ambito' => $ambito,
            'ambitoId' => $ambitoId,
            'info' => $info,
            'cadena' => $cadena,
            'alertas' => $alertas,
            'ambitos' => AgregadosService::AMBITOS,
            'puedeRevisar' => $puedeRevisar,
            'iaPresupuestoSuperado' => $this->lecturas->habilitada() && $this->lecturas->presupuestoSuperado(),
            // Fase D4: alerta si el proveedor primario esta abierto o la cola de IA se acumula.
            'iaSalud' => (new \App\Services\SaludIaService())->resumen(),
        ]);
    }

    /**
     * Cobertura de testigos y llegadas para el tablero (Fase C). Solo para
     * quien tiene testigos.view; se limita al departamento de la campana si lo
     * tiene. Cobertura: una consulta agregada; llegadas: solo los puestos con
     * pendientes (faltan o fuera de rango), los 10 mas urgentes.
     *
     * @return array<string, mixed>|null
     */
    private function panelTestigos(Request $request, mixed $departamentoId): ?array
    {
        $usuario = $request->user();
        $campanaId = $this->campanaId($request);

        if ($usuario === null || $campanaId === null
            || ($this->nombreDelRol($usuario) !== 'super_admin' && !$usuario->hasPermission('testigos.view'))) {
            return null;
        }

        $filtros = $departamentoId === null ? [] : ['departamento_id' => (int) $departamentoId];

        // A escala nacional (campana sin departamento: 13.000 puestos y 120.000 asignaciones)
        // cobertura y llegadas cuestan 1-2 s cada una; los contadores se comparten 30 s entre
        // quienes abren el tablero. Con un departamento tardan ~150 ms y se cachean igual.
        return CacheCorta::recordar(
            'dashboard.testigos:' . $campanaId . ':' . ($departamentoId ?? 'todos'),
            30,
            function () use ($campanaId, $filtros): array {
                $cobertura = $this->cobertura->cobertura($campanaId, $filtros + ['nivel' => 'departamento']);
                $llegadas = $this->cobertura->llegadas($campanaId, $filtros);

                // La consulta ya ordena por fuera de rango y por faltantes: basta quedarse con los 10 primeros pendientes.
                $pendientes = array_values(array_filter(
                    $llegadas['puestos'],
                    static fn (array $p): bool => $p['faltan'] > 0 || $p['fuera_de_rango'] > 0
                ));

                return [
                    'cobertura' => $cobertura['totales'],
                    'llegadas_totales' => $llegadas['totales'],
                    'llegadas_pendientes' => array_slice($pendientes, 0, 10),
                    'radio_m' => $llegadas['radio_m'],
                ];
            }
        );
    }

    /** Quien valida actas es quien puede abrir la pantalla de revision. */
    private function puedeRevisarActas(?\App\Core\Model $usuario): bool
    {
        return $usuario !== null
            && ($this->nombreDelRol($usuario) === 'super_admin' || $usuario->hasPermission('diad.actas.validate'));
    }

    /**
     * Contadores de incidencias y reclamaciones para la tarjeta del tablero (Fase E).
     * Cada bloque solo se llena si el usuario tiene el permiso .view correspondiente.
     *
     * @return array<string, mixed>|null null si no puede ver ninguno de los dos
     */
    private function panelNovedades(?\App\Core\Model $usuario): ?array
    {
        if ($usuario === null) {
            return null;
        }

        $verIncidencias = $usuario->hasPermission('diad.incidencias.view');
        $verReclamaciones = $usuario->hasPermission('diad.reclamaciones.view');

        if (!$verIncidencias && !$verReclamaciones) {
            return null;
        }

        return ['incidencias' => $verIncidencias, 'reclamaciones' => $verReclamaciones] + (new NovedadService())->resumen();
    }

    /**
     * Cargos de las elecciones activas, para el selector del tablero.
     *
     * @return list<array<string, mixed>>
     */
    private function cargosDisponibles(): array
    {
        return Database::connection()->select(
            'SELECT p.`id`, p.`nombre`, p.`nivel`, p.`tipo`, p.`election_id`, e.`nombre` AS eleccion'
            . ' FROM `election_positions` p'
            . ' INNER JOIN `elections` e ON e.`id` = p.`election_id`'
            . ' WHERE e.`activa` = 1'
            . ' ORDER BY e.`fecha` DESC, p.`nivel`, p.`nombre`'
        );
    }
}
