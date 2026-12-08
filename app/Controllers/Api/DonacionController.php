<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Models\Donacion;
use App\Models\Donante;
use App\Models\TopeLegal;
use App\Services\Finanzas\ControlTopesService;

/**
 * Donaciones de una campana.
 *
 * Una donacion nace 'pendiente' y no cuenta para nada hasta que se
 * confirma: es en confirmar() donde se recalculan el acumulado y las
 * alertas del tope legal, no al registrarla. Las donaciones en especie y
 * en servicio llevan el importe en valor_estimado_especie, de modo que
 * todas las sumas usan el COALESCE de ambas columnas.
 */
final class DonacionController extends Controller
{
    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'fecha_donacion',
        'fecha_registro',
        'monto',
        'estado',
        'tipo',
        'created_at',
    ];

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $query = Donacion::with('donante.municipio', 'registradoPor');
        Donacion::scopeCampana($query, $campanaId);

        if ($request->filled('tipo')) {
            $query->where('donaciones.tipo', '=', $request->string('tipo'));
        }

        if ($request->filled('estado')) {
            $query->where('donaciones.estado', '=', $request->string('estado'));
        }

        if ($request->has('pendientes_reporte')) {
            Donacion::scopePendientesReporte($query);
        }

        if ($request->filled('desde')) {
            $query->where('donaciones.fecha_donacion', '>=', $request->string('desde'));
        }

        if ($request->filled('hasta')) {
            $query->where('donaciones.fecha_donacion', '<=', $request->string('hasta'));
        }

        $sortBy = $request->string('sort_by', 'fecha_donacion');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'fecha_donacion';
        $sortOrder = strtolower($request->string('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        [$perPage, $page] = $this->paginationParams($request, 20);
        $resultado = $query->orderBy('donaciones.' . $sortBy, $sortOrder)->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Donacion $d): array => $d->toArray(), $resultado['data']),
            'pagination' => [
                'total' => $resultado['meta']['total'],
                'per_page' => $resultado['meta']['per_page'],
                'current_page' => $resultado['meta']['current_page'],
                'last_page' => $resultado['meta']['last_page'],
            ],
        ]);
    }

    public function store(Request $request): Response
    {
        $this->autorizar($request, 'donaciones.create');

        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'donante_id' => 'required|integer|exists:donantes,id',
            'monto' => 'required|numeric|min:0',
            'moneda' => 'required|in:COP,USD',
            'tipo' => 'required|in:efectivo,transferencia,cheque,especie,servicio',
            'fecha_donacion' => 'required|date',
            'concepto' => 'nullable|string|max:255',
            'numero_comprobante' => 'nullable|string|max:100',
            'descripcion_especie' => 'required_if:tipo,especie,servicio|nullable|string|max:500',
            'valor_estimado_especie' => 'required_if:tipo,especie,servicio|nullable|numeric|min:0',
            'confirmar_exceso' => 'nullable|boolean',
            'motivo_exceso' => 'nullable|string|max:500',
        ]);

        $confirmarExceso = filter_var($datos['confirmar_exceso'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $motivoExceso = trim((string) ($datos['motivo_exceso'] ?? ''));
        unset($datos['confirmar_exceso'], $datos['motivo_exceso']);

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $donanteId = (int) $datos['donante_id'];
        $donante = Donante::find($donanteId);

        // 'exists:donantes,id' solo comprueba que el donante exista en
        // alguna campana, no en ESTA: sin esto se podria registrar una
        // donacion en la campana A citando un donante de la B, mezclando
        // historiales y topes legales de campanas distintas.
        if ($donante === null || (int) $donante->getAttribute('campana_id') !== $campanaId) {
            return $this->error('El donante no pertenece a esta campana', 422, [
                'donante_id' => ['El donante no pertenece a esta campana.'],
            ]);
        }

        $tope = TopeLegal::deCampana($campanaId);

        $esEnEspecie = in_array($datos['tipo'], ['especie', 'servicio'], true);
        $importe = $esEnEspecie
            ? (float) ($datos['valor_estimado_especie'] ?? 0)
            : (float) $datos['monto'];

        // Mismo calculo que la web: acumulado confirmado del donante + esta donacion, y limite en efectivo.
        $evaluacion = (new ControlTopesService())->evaluarDonacion($campanaId, $donanteId, (string) $datos['tipo'], $importe);
        $excedeTope = $evaluacion['supera'];

        if ($excedeTope && ControlTopesService::bloqueoDuro()) {
            ControlTopesService::auditarExceso('finanzas.donacion_bloqueada', 'donacion', null, $motivoExceso, [
                'campana_id' => $campanaId, 'donante_id' => $donanteId, 'importe' => $importe, 'canal' => 'api',
            ]);

            return $this->error('La donacion supera un limite y la campana tiene activado el bloqueo duro de topes.', 422);
        }

        $donacion = Database::connection()->transaction(
            function () use ($datos, $donante, $excedeTope, $tope, $request): Donacion {
                // Solo los campos validados: con el cuerpo completo se
                // podria crear una donacion ya marcada como reportada al
                // CNE sin pasar por reportarCNE(), que exige que este
                // confirmada -una via de falsificar cumplimiento legal.
                $donacion = Donacion::create($datos + [
                    'registrado_por_id' => $this->user($request)->getKey(),
                    'fecha_registro' => Dates::today(),
                    'estado' => 'pendiente',
                    'excede_tope_individual' => $excedeTope,
                    'requiere_validacion' => $excedeTope,
                    'observaciones_validacion' => $excedeTope
                        ? 'La donacion excede el tope individual de '
                            . money($tope?->getAttribute('tope_donaciones_individuales') ?? 0)
                        : null,
                ]);

                $this->recalcularDonante($donante, (string) $datos['fecha_donacion']);

                return $donacion;
            }
        );

        if ($excedeTope) {
            ControlTopesService::auditarExceso('finanzas.donacion_excede_limite', 'donacion', (int) $donacion->getKey(), $motivoExceso, [
                'campana_id' => $campanaId,
                'donante_id' => $donanteId,
                'importe' => $importe,
                'excesos' => $evaluacion['excesos'],
                'confirmado' => $confirmarExceso,
                'canal' => 'api',
            ]);
        }

        $donacion->load('donante.municipio', 'registradoPor');

        return Response::json([
            'success' => true,
            'message' => $excedeTope
                ? 'Donacion registrada pero requiere validacion por exceder tope individual'
                : 'Donacion registrada exitosamente',
            'data' => $donacion->toArray(),
            'warnings' => $excedeTope ? ['excede_tope_individual' => true] : [],
        ], 201);
    }

    public function show(Request $request, string $id): Response
    {
        $donacion = Donacion::with('donante.municipio.departamento', 'registradoPor', 'campana')
            ->find((int) $id);

        if ($donacion === null) {
            return $this->notFound('Donacion no encontrada');
        }

        if (!$this->puedeAccederADonacion($request, $donacion)) {
            return $this->forbidden('No tiene acceso a esta donacion');
        }

        return $this->success($donacion->toArray());
    }

    public function confirmar(Request $request, string $id): Response
    {
        $this->autorizar($request, 'donaciones.edit');

        $donacion = Donacion::find((int) $id);

        if ($donacion === null) {
            return $this->notFound('Donacion no encontrada');
        }

        if (!$this->puedeAccederADonacion($request, $donacion)) {
            return $this->forbidden('No tiene acceso a esta donacion');
        }

        if ($donacion->getAttribute('estado') === 'confirmada') {
            return $this->error('La donacion ya esta confirmada', 409);
        }

        $datos = $this->validate($request, [
            'numero_comprobante' => 'required|string|max:100',
            'recibo_url' => 'nullable|url|max:500',
        ]);

        $campanaId = (int) $donacion->getAttribute('campana_id');

        Database::connection()->transaction(function () use ($donacion, $datos, $campanaId): void {
            $donacion->update([
                'estado' => 'confirmada',
                'numero_comprobante' => $datos['numero_comprobante'],
                'recibo_url' => $datos['recibo_url'] ?? null,
            ]);

            // Es aqui, y no al registrarla, donde la donacion empieza a
            // contar para el tope legal: las alertas solo miran las
            // confirmadas.
            //
            // Los acumulados del donante NO se tocan aqui, igual que antes
            // de la migracion: solo se rehacen al registrar una donacion
            // nueva. Queda anotado en el plan como comportamiento
            // conservado, porque corregirlo cambiaria cifras ya publicadas.
            $this->actualizarAlertasDonaciones($campanaId);
        });

        $donacion->load('donante', 'registradoPor');

        return $this->success($donacion->toArray(), 'Donacion confirmada exitosamente');
    }

    public function rechazar(Request $request, string $id): Response
    {
        $this->autorizar($request, 'donaciones.edit');

        $donacion = Donacion::find((int) $id);

        if ($donacion === null) {
            return $this->notFound('Donacion no encontrada');
        }

        if (!$this->puedeAccederADonacion($request, $donacion)) {
            return $this->forbidden('No tiene acceso a esta donacion');
        }

        $datos = $this->validate($request, [
            'motivo' => 'required|string|max:500',
        ]);

        $donacion->update([
            'estado' => 'rechazada',
            'notas' => $datos['motivo'],
        ]);

        return $this->success($donacion->toArray(), 'Donacion rechazada');
    }

    public function reportarCNE(Request $request, string $id): Response
    {
        $this->autorizar($request, 'donaciones.edit');

        $donacion = Donacion::find((int) $id);

        if ($donacion === null) {
            return $this->notFound('Donacion no encontrada');
        }

        if (!$this->puedeAccederADonacion($request, $donacion)) {
            return $this->forbidden('No tiene acceso a esta donacion');
        }

        if ($donacion->getAttribute('estado') !== 'confirmada') {
            return $this->error('Solo se pueden reportar donaciones confirmadas', 400);
        }

        $datos = $this->validate($request, [
            'numero_reporte_cne' => 'required|string|max:100',
        ]);

        $donacion->update([
            'reportada_cne' => true,
            'fecha_reporte_cne' => Dates::today(),
            'numero_reporte_cne' => $datos['numero_reporte_cne'],
        ]);

        return $this->success($donacion->toArray(), 'Donacion marcada como reportada al CNE');
    }

    public function estadisticas(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $tope = TopeLegal::deCampana($campanaId);

        $confirmadas = static function (int $campanaId) {
            $query = Donacion::query();
            Donacion::scopeCampana($query, $campanaId);

            return Donacion::scopeConfirmadas($query);
        };

        $totalRecaudado = $confirmadas($campanaId)->sum(Donacion::importeComputable());
        $numero = $confirmadas($campanaId)->count();
        $efectivo = $confirmadas($campanaId)->where('donaciones.tipo', '=', 'efectivo')->sum('donaciones.monto');
        $especie = $confirmadas($campanaId)
            ->whereIn('donaciones.tipo', ['especie', 'servicio'])
            ->sum('donaciones.valor_estimado_especie');

        $pendientesReporteQuery = Donacion::query();
        Donacion::scopeCampana($pendientesReporteQuery, $campanaId);
        $pendientesReporte = Donacion::scopePendientesReporte($pendientesReporteQuery)->count();

        $reportadasQuery = Donacion::query();
        Donacion::scopeCampana($reportadasQuery, $campanaId);
        $reportadas = $reportadasQuery->where('donaciones.reportada_cne', '=', true)->count();

        $topesLegales = null;

        if ($tope !== null) {
            $limite = (float) $tope->getAttribute('tope_donaciones_individuales');

            $topesLegales = [
                'limite_total' => $tope->getAttribute('tope_donaciones_individuales'),
                'recaudado' => $totalRecaudado,
                'disponible' => round($limite - $totalRecaudado, 2),
                // Un tope en cero haria dividir por cero; el original no lo
                // comprobaba y la peticion terminaba en un error 500.
                'porcentaje_usado' => $limite > 0 ? round(($totalRecaudado / $limite) * 100, 2) : 0,
                'alerta_80' => $tope->getAttribute('alerta_80_porciento'),
                'alerta_90' => $tope->getAttribute('alerta_90_porciento'),
                'limite_excedido' => $tope->getAttribute('alerta_excedido'),
            ];
        }

        return $this->success([
            'resumen' => [
                'total_recaudado' => $totalRecaudado,
                'numero_donaciones' => $numero,
                'promedio_donacion' => $numero > 0 ? round($totalRecaudado / $numero, 2) : 0,
                'efectivo' => $efectivo,
                'especie' => $especie,
            ],
            'topes_legales' => $topesLegales,
            'cumplimiento' => [
                'pendientes_reporte_cne' => $pendientesReporte,
                'reportadas_cne' => $reportadas,
            ],
            'por_tipo' => $this->resumenPorTipo($campanaId),
        ]);
    }

    // -----------------------------------------------------------------
    // Calculos
    // -----------------------------------------------------------------

    /** Suma confirmada de un donante dentro de una campana. */
    private function totalConfirmadoDelDonante(int $donanteId, int $campanaId): float
    {
        $query = Donacion::query();
        Donacion::scopeCampana($query, $campanaId);
        Donacion::scopeConfirmadas($query);

        return $query
            ->where('donaciones.donante_id', '=', $donanteId)
            ->sum(Donacion::importeComputable());
    }

    /**
     * Rehace los acumulados del donante a partir de sus donaciones
     * confirmadas. $fechaDonacion, si viene, mueve las fechas de primera y
     * ultima donacion con la fecha que se acaba de registrar.
     */
    private function recalcularDonante(Donante $donante, ?string $fechaDonacion): void
    {
        $confirmadas = $donante->donaciones();
        Donacion::scopeConfirmadas($confirmadas);

        $cambios = [
            'numero_donaciones' => $confirmadas->count(),
            'total_donado' => $donante->donaciones()
                ->where('donaciones.estado', '=', 'confirmada')
                ->sum(Donacion::importeComputable()),
        ];

        if ($fechaDonacion !== null) {
            if ($donante->getAttribute('fecha_primera_donacion') === null) {
                $cambios['fecha_primera_donacion'] = $fechaDonacion;
            }

            $cambios['fecha_ultima_donacion'] = $fechaDonacion;
        }

        $donante->update($cambios);
    }

    /** Recalcula el acumulado de donaciones y las tres alertas del tope. */
    private function actualizarAlertasDonaciones(int $campanaId): void
    {
        $tope = TopeLegal::deCampana($campanaId);

        if ($tope === null) {
            return;
        }

        $query = Donacion::query();
        Donacion::scopeCampana($query, $campanaId);
        $total = Donacion::scopeConfirmadas($query)->sum(Donacion::importeComputable());

        $limite = (float) $tope->getAttribute('tope_donaciones_individuales');
        $porcentaje = $limite > 0 ? ($total / $limite) * 100 : 0.0;

        $tope->update([
            'total_donaciones_actual' => $total,
            'porcentaje_tope_donaciones' => round($porcentaje, 2),
            'alerta_80_porciento' => $porcentaje >= 80,
            'alerta_90_porciento' => $porcentaje >= 90,
            'alerta_excedido' => $limite > 0 && $total > $limite,
            'ultima_actualizacion' => Dates::nowString(),
        ]);
    }

    /**
     * Donaciones confirmadas agrupadas por tipo. Va en SQL directo porque
     * es un resumen, no una lista de modelos.
     *
     * @return list<array{tipo: string, cantidad: int, total: float}>
     */
    private function resumenPorTipo(int $campanaId): array
    {
        $filas = Database::connection()->select(
            'SELECT `tipo`, COUNT(*) AS `cantidad`,'
            . ' SUM(COALESCE(`valor_estimado_especie`, `monto`)) AS `total`'
            . ' FROM `donaciones`'
            . ' WHERE `campana_id` = ? AND `estado` = ? AND `deleted_at` IS NULL'
            . ' GROUP BY `tipo`',
            [$campanaId, 'confirmada']
        );

        return array_map(static fn (array $f): array => [
            'tipo' => (string) $f['tipo'],
            'cantidad' => (int) $f['cantidad'],
            'total' => (float) $f['total'],
        ], $filas);
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    /**
     * Resuelve y autoriza la campana del listado y de las estadisticas.
     * Devuelve el id, o la respuesta de error que corresponda.
     */
    private function campanaDeLaPeticion(Request $request): int|Response
    {
        $campanaId = $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        return $campanaId;
    }

    private function puedeAccederACampana(Request $request, int $campanaId): bool
    {
        $usuario = $this->user($request);

        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);
    }

    private function puedeAccederADonacion(Request $request, Model $donacion): bool
    {
        return $this->puedeAccederACampana($request, (int) $donacion->getAttribute('campana_id'));
    }
}
