<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Models\Gasto;
use App\Models\TopeLegal;
use App\Services\Finanzas\ControlTopesService;

/**
 * Gastos de campana.
 *
 * El ciclo de vida es pendiente -> aprobado -> pagado o reportado_cne, y
 * un gasto aprobado ya no admite edicion. Solo los aprobados cuentan para
 * el tope legal de gastos, de modo que las alertas se recalculan al
 * aprobar, no al registrar.
 */
final class GastoController extends Controller
{
    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'fecha_gasto',
        'fecha_registro',
        'monto',
        'categoria',
        'estado',
        'created_at',
    ];

    /** Catalogo de categorias, el mismo que admite la tabla. */
    private const CATEGORIAS = 'publicidad,eventos,logistica,personal,materiales,transporte,servicios_profesionales,otro';

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $query = Gasto::with('responsable', 'aprobadoPor');
        Gasto::scopeCampana($query, $campanaId);

        if ($request->filled('categoria')) {
            Gasto::scopePorCategoria($query, $request->string('categoria'));
        }

        if ($request->filled('estado')) {
            $query->where('gastos.estado', '=', $request->string('estado'));
        }

        if ($request->has('pendientes_aprobacion')) {
            Gasto::scopePendientesAprobacion($query);
        }

        if ($request->has('pendientes_reporte')) {
            Gasto::scopePendientesReporte($query);
        }

        if ($request->filled('desde')) {
            $query->where('gastos.fecha_gasto', '>=', $request->string('desde'));
        }

        if ($request->filled('hasta')) {
            $query->where('gastos.fecha_gasto', '<=', $request->string('hasta'));
        }

        $sortBy = $request->string('sort_by', 'fecha_gasto');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'fecha_gasto';
        $sortOrder = strtolower($request->string('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        [$perPage, $page] = $this->paginationParams($request, 20);
        $resultado = $query->orderBy('gastos.' . $sortBy, $sortOrder)->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Gasto $g): array => $g->toArray(), $resultado['data']),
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
        $this->autorizar($request, 'gastos.create');

        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'categoria' => 'required|in:' . self::CATEGORIAS,
            'subcategoria' => 'nullable|string|max:100',
            'descripcion' => 'required|string|max:500',
            'monto' => 'required|numeric|min:0',
            'moneda' => 'required|in:COP,USD',
            'fecha_gasto' => 'required|date',
            'proveedor' => 'nullable|string|max:200',
            'nit_proveedor' => 'nullable|string|max:20',
            'numero_factura' => 'nullable|string|max:100',
            'metodo_pago' => 'nullable|in:efectivo,transferencia,cheque,tarjeta',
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

        // Si el gasto haria pasar del tope legal, se registra igual pero
        // marcado para validacion: es el flujo de cumplimiento ante el CNE.
        // Mismo calculo que la web (ControlTopesService): ejecutado + comprometido + este gasto.
        $control = new ControlTopesService();
        $evaluacion = $control->evaluarGasto($campanaId, (float) $datos['monto']);
        $requiereValidacion = (bool) $evaluacion['supera'];

        // Con el bloqueo duro activo (decision de la campana) superar el tope se rechaza.
        if ($requiereValidacion && ControlTopesService::bloqueoDuro()) {
            ControlTopesService::auditarExceso('finanzas.gasto_bloqueado', 'gasto', null, $motivoExceso, [
                'campana_id' => $campanaId, 'monto' => (float) $datos['monto'], 'porcentaje' => $evaluacion['porcentaje'], 'canal' => 'api',
            ]);

            return $this->error('El gasto supera el tope legal y la campana tiene activado el bloqueo duro de topes.', 422);
        }

        // Solo los campos validados: con el cuerpo completo se podria
        // crear un gasto ya aprobado o ya reportado al CNE sin pasar por
        // aprobar() ni reportarCNE().
        $gasto = Gasto::create($datos + [
            'responsable_id' => $this->user($request)->getKey(),
            'fecha_registro' => Dates::today(),
            'estado' => 'pendiente',
            'requiere_validacion' => $requiereValidacion,
            'observaciones_validacion' => $requiereValidacion
                ? 'El gasto excederia el tope legal de gastos'
                : null,
        ]);

        if ($requiereValidacion) {
            ControlTopesService::auditarExceso('finanzas.gasto_excede_tope', 'gasto', (int) $gasto->getKey(), $motivoExceso, [
                'campana_id' => $campanaId,
                'monto' => (float) $datos['monto'],
                'porcentaje' => $evaluacion['porcentaje'],
                'confirmado' => $confirmarExceso,
                'canal' => 'api',
            ]);
        }

        $gasto->load('responsable', 'aprobadoPor');

        return Response::json([
            'success' => true,
            'message' => $requiereValidacion
                ? 'Gasto registrado pero requiere validacion por exceder tope legal'
                : 'Gasto registrado exitosamente',
            'data' => $gasto->toArray(),
            'warnings' => ($requiereValidacion ? ['excede_tope_legal' => true] : [])
                + ($evaluacion['configurado'] ? ['nivel_tope' => $evaluacion['nivel'], 'porcentaje_tope' => $evaluacion['porcentaje']] : ['tope_no_configurado' => true]),
        ], 201);
    }

    public function show(Request $request, string $id): Response
    {
        $gasto = Gasto::with('responsable', 'aprobadoPor', 'campana')->find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        return $this->success($gasto->toArray());
    }

    public function update(Request $request, string $id): Response
    {
        $this->autorizar($request, 'gastos.edit');

        $gasto = Gasto::find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        if ($gasto->getAttribute('estado') === 'aprobado') {
            return $this->error('No se puede editar un gasto ya aprobado', 409);
        }

        // Lista corta a proposito: este endpoint no cambia el estado, ni la
        // campana, ni el responsable, ni los datos de aprobacion o de
        // reporte al CNE.
        $datos = $this->validate($request, [
            'categoria' => 'sometimes|in:' . self::CATEGORIAS,
            'subcategoria' => 'nullable|string|max:100',
            'descripcion' => 'sometimes|string|max:500',
            'monto' => 'sometimes|numeric|min:0',
            'moneda' => 'sometimes|in:COP,USD',
            'fecha_gasto' => 'sometimes|date',
            'proveedor' => 'nullable|string|max:200',
            'nit_proveedor' => 'nullable|string|max:20',
            'numero_factura' => 'nullable|string|max:100',
            'metodo_pago' => 'nullable|in:efectivo,transferencia,cheque,tarjeta',
            'cuenta_bancaria' => 'nullable|string|max:50',
        ]);

        $gasto->update($datos);
        $gasto->load('responsable', 'aprobadoPor');

        return $this->success($gasto->toArray(), 'Gasto actualizado exitosamente');
    }

    public function aprobar(Request $request, string $id): Response
    {
        $this->autorizar($request, 'gastos.edit');

        $gasto = Gasto::find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        if ($gasto->getAttribute('estado') === 'aprobado') {
            return $this->error('El gasto ya esta aprobado', 409);
        }

        $campanaId = (int) $gasto->getAttribute('campana_id');
        $aprobadorId = $this->user($request)->getKey();

        Database::connection()->transaction(function () use ($gasto, $aprobadorId, $campanaId): void {
            $gasto->update([
                'estado' => 'aprobado',
                'aprobado_por_id' => $aprobadorId,
                'fecha_aprobacion' => Dates::today(),
            ]);

            // Desde este momento el gasto cuenta para el tope legal.
            $this->actualizarAlertasGastos($campanaId);
        });

        $gasto->load('responsable', 'aprobadoPor');

        return $this->success($gasto->toArray(), 'Gasto aprobado exitosamente');
    }

    public function rechazar(Request $request, string $id): Response
    {
        $this->autorizar($request, 'gastos.edit');

        $gasto = Gasto::find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        $datos = $this->validate($request, [
            'motivo' => 'required|string|max:500',
        ]);

        $gasto->update([
            'estado' => 'rechazado',
            'notas_aprobacion' => $datos['motivo'],
        ]);

        return $this->success($gasto->toArray(), 'Gasto rechazado');
    }

    /**
     * Marca como pagado un gasto aprobado.
     *
     * Es el unico camino hacia el estado 'pagado': update() bloquea
     * cualquier edicion una vez aprobado el gasto.
     */
    public function pagar(Request $request, string $id): Response
    {
        $this->autorizar($request, 'gastos.edit');

        $gasto = Gasto::find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        if ($gasto->getAttribute('estado') !== 'aprobado') {
            return $this->error('Solo se pueden marcar como pagados los gastos aprobados', 409);
        }

        $datos = $this->validate($request, [
            'numero_comprobante' => 'nullable|string|max:100',
        ]);

        $cambios = ['estado' => 'pagado'];

        // El comprobante es opcional: si no viene, no se borra el que ya
        // tuviera el gasto.
        if (($datos['numero_comprobante'] ?? null) !== null) {
            $cambios['numero_comprobante'] = $datos['numero_comprobante'];
        }

        $gasto->update($cambios);

        return $this->success($gasto->toArray(), 'Gasto marcado como pagado');
    }

    public function reportarCNE(Request $request, string $id): Response
    {
        $this->autorizar($request, 'gastos.edit');

        $gasto = Gasto::find((int) $id);

        if ($gasto === null) {
            return $this->notFound('Gasto no encontrado');
        }

        if (!$this->puedeAccederAGasto($request, $gasto)) {
            return $this->forbidden('No tiene acceso a este gasto');
        }

        if ($gasto->getAttribute('estado') !== 'aprobado') {
            return $this->error('Solo se pueden reportar gastos aprobados', 400);
        }

        $datos = $this->validate($request, [
            'numero_reporte_cne' => 'required|string|max:100',
        ]);

        $gasto->update([
            'reportado_cne' => true,
            'fecha_reporte_cne' => Dates::today(),
            'numero_reporte_cne' => $datos['numero_reporte_cne'],
        ]);

        return $this->success($gasto->toArray(), 'Gasto marcado como reportado al CNE');
    }

    public function estadisticas(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $tope = TopeLegal::deCampana($campanaId);

        $totalGastado = $this->totalAprobado($campanaId);

        $aprobadosQuery = Gasto::query();
        Gasto::scopeCampana($aprobadosQuery, $campanaId);
        $numeroGastos = Gasto::scopeAprobados($aprobadosQuery)->count();

        $pendientesQuery = Gasto::query();
        Gasto::scopeCampana($pendientesQuery, $campanaId);
        $pendientesAprobacion = Gasto::scopePendientesAprobacion($pendientesQuery)->count();

        $pendientesReporteQuery = Gasto::query();
        Gasto::scopeCampana($pendientesReporteQuery, $campanaId);
        $pendientesReporte = Gasto::scopePendientesReporte($pendientesReporteQuery)->count();

        $reportadosQuery = Gasto::query();
        Gasto::scopeCampana($reportadosQuery, $campanaId);
        $reportados = $reportadosQuery->where('gastos.reportado_cne', '=', true)->count();

        $topesLegales = null;

        if ($tope !== null) {
            $limite = (float) $tope->getAttribute('tope_gastos');

            $topesLegales = [
                'limite_total' => $tope->getAttribute('tope_gastos'),
                'gastado' => $totalGastado,
                'disponible' => round($limite - $totalGastado, 2),
                // Un tope en cero haria dividir por cero; el original no lo
                // comprobaba y la peticion terminaba en un error 500.
                'porcentaje_usado' => $limite > 0 ? round(($totalGastado / $limite) * 100, 2) : 0,
                'alerta_80' => $tope->getAttribute('alerta_80_porciento'),
                'alerta_90' => $tope->getAttribute('alerta_90_porciento'),
                'limite_excedido' => $tope->getAttribute('alerta_excedido'),
            ];
        }

        return $this->success([
            'resumen' => [
                'total_gastado' => $totalGastado,
                'numero_gastos' => $numeroGastos,
                'promedio_gasto' => $numeroGastos > 0 ? round($totalGastado / $numeroGastos, 2) : 0,
                'pendientes_aprobacion' => $pendientesAprobacion,
            ],
            'topes_legales' => $topesLegales,
            'cumplimiento' => [
                'pendientes_reporte_cne' => $pendientesReporte,
                'reportados_cne' => $reportados,
            ],
            'por_categoria' => $this->resumenPorCategoria($campanaId),
            'por_mes' => $this->resumenPorMes($campanaId),
        ]);
    }

    // -----------------------------------------------------------------
    // Calculos
    // -----------------------------------------------------------------

    /** Gastos ejecutados de la campana (aprobados + pagados): el calculo unico del servicio de topes. */
    private function totalAprobado(int $campanaId): float
    {
        return (float) (new ControlTopesService())->consumoGastos($campanaId)['ejecutado'];
    }

    /** Recalcula el acumulado de gastos y las tres alertas del tope (mismo calculo que la web). */
    private function actualizarAlertasGastos(int $campanaId): void
    {
        (new ControlTopesService())->sincronizarGastos($campanaId);
    }

    /**
     * Gastos aprobados por categoria. Va en SQL directo porque es un
     * resumen, no una lista de modelos.
     *
     * @return list<array{categoria: string, cantidad: int, total: float}>
     */
    private function resumenPorCategoria(int $campanaId): array
    {
        $filas = Database::connection()->select(
            'SELECT `categoria`, COUNT(*) AS `cantidad`, SUM(`monto`) AS `total`'
            . ' FROM `gastos`'
            . ' WHERE `campana_id` = ? AND `estado` = ? AND `deleted_at` IS NULL'
            . ' GROUP BY `categoria`',
            [$campanaId, 'aprobado']
        );

        return array_map(static fn (array $f): array => [
            'categoria' => (string) $f['categoria'],
            'cantidad' => (int) $f['cantidad'],
            'total' => (float) $f['total'],
        ], $filas);
    }

    /**
     * Gastos aprobados por mes.
     *
     * El original agrupaba con DATE_TRUNC('month', ...), que es de
     * PostgreSQL; en MySQL el equivalente es truncar la fecha al primer
     * dia del mes con DATE_FORMAT.
     *
     * @return list<array{mes: string, total: float}>
     */
    private function resumenPorMes(int $campanaId): array
    {
        $filas = Database::connection()->select(
            "SELECT DATE_FORMAT(`fecha_gasto`, '%Y-%m-01') AS `mes`, SUM(`monto`) AS `total`"
            . ' FROM `gastos`'
            . ' WHERE `campana_id` = ? AND `estado` = ? AND `deleted_at` IS NULL'
            . ' GROUP BY `mes`'
            . ' ORDER BY `mes`',
            [$campanaId, 'aprobado']
        );

        return array_map(static fn (array $f): array => [
            'mes' => (string) $f['mes'],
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

    private function puedeAccederAGasto(Request $request, Model $gasto): bool
    {
        return $this->puedeAccederACampana($request, (int) $gasto->getAttribute('campana_id'));
    }
}
