<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Donacion;
use App\Models\Donante;
use App\Models\Gasto;
use App\Models\TopeLegal;
use App\Services\Finanzas\ControlTopesService;

/**
 * Finanzas de campana: donantes, donaciones y gastos.
 *
 * Las acciones que mueven el cumplimiento ante el CNE -confirmar,
 * aprobar, pagar, reportar- quedan restringidas a la direccion de
 * campana, igual que en la API. Los topes legales se recalculan por el
 * mismo camino, de modo que las cifras no dependen de por donde se entre.
 */
final class FinanzasWebController extends WebController
{
    private const CATEGORIAS_GASTO = [
        'publicidad', 'eventos', 'logistica', 'personal',
        'materiales', 'transporte', 'servicios_profesionales', 'otro',
    ];

    // -----------------------------------------------------------------
    // Donantes
    // -----------------------------------------------------------------

    public function donantes(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $resultado = ['data' => [], 'meta' => []];

        if ($campanaId !== null) {
            $query = Donante::query();
            Donante::scopeCampana($query, $campanaId);

            $resultado = $query
                ->orderBy('donantes.total_donado', 'desc')
                ->paginate(20, max(1, $request->integer('page', 1)));
        }

        return $this->vista($request, 'pages/finanzas/donantes', [
            'titulo' => 'Donantes',
            'resultado' => $resultado,
        ]);
    }

    public function guardarDonante(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/donantes', 'No tienes una campana activa.');
        }

        $esJuridica = $request->string('tipo') === 'persona_juridica';

        $reglas = [
            'tipo' => 'required|in:persona_natural,persona_juridica',
            'email' => 'nullable|email|max:150',
            'telefono' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:255',
        ];

        if ($esJuridica) {
            $reglas['nit'] = 'required|string|max:20';
            $reglas['razon_social'] = 'required|string|max:200';
            $reglas['representante_legal'] = 'nullable|string|max:200';
        } else {
            $reglas['documento'] = 'required|string|max:20';
            $reglas['tipo_documento'] = 'required|in:CC,CE,PA,TI';
            $reglas['nombres'] = 'required|string|max:100';
            $reglas['apellidos'] = 'required|string|max:100';
        }

        $datos = $this->validar($request, $reglas);

        if ($datos === null) {
            return $this->redirigir('/donantes');
        }

        // Un donante no se repite dentro de la campana.
        $duplicado = Donante::query();
        Donante::scopeCampana($duplicado, $campanaId);
        $duplicado->where(
            $esJuridica ? 'donantes.nit' : 'donantes.documento',
            '=',
            $esJuridica ? $datos['nit'] : $datos['documento']
        );

        if ($duplicado->exists()) {
            return $this->conError('/donantes', 'Ya existe un donante con ese documento o NIT en la campana.');
        }

        Donante::create($datos + ['campana_id' => $campanaId, 'es_valido' => true]);

        return $this->conExito('/donantes', 'Donante registrado.');
    }

    // -----------------------------------------------------------------
    // Donaciones
    // -----------------------------------------------------------------

    public function donaciones(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $resultado = ['data' => [], 'meta' => []];
        $donantes = [];
        $tope = null;
        $consumo = null;

        if ($campanaId !== null) {
            $query = Donacion::with('donante');
            Donacion::scopeCampana($query, $campanaId);

            if ($request->filled('estado')) {
                $query->where('donaciones.estado', '=', $request->string('estado'));
            }

            $resultado = $query
                ->orderBy('donaciones.fecha_donacion', 'desc')
                ->orderBy('donaciones.id', 'desc')
                ->paginate(20, max(1, $request->integer('page', 1)));

            $donantes = $this->opcionesDonante($campanaId);
            $tope = TopeLegal::deCampana($campanaId);
            $consumo = (new ControlTopesService())->consumoDonaciones($campanaId);
        }

        return $this->vista($request, 'pages/finanzas/donaciones', [
            'titulo' => 'Donaciones',
            'resultado' => $resultado,
            'donantes' => $donantes,
            'tope' => $tope,
            'consumo' => $consumo,
            'filtros' => ['estado' => $request->string('estado')],
            'puedeDirigir' => $this->esDireccion($request->user()),
        ]);
    }

    public function guardarDonacion(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/donaciones', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'donante_id' => 'required|integer|exists:donantes,id',
            'monto' => 'required|numeric|min:0',
            'tipo' => 'required|in:efectivo,transferencia,cheque,especie,servicio',
            'fecha_donacion' => 'required|date',
            'concepto' => 'nullable|string|max:255',
            'descripcion_especie' => 'required_if:tipo,especie,servicio|nullable|string|max:500',
            'valor_estimado_especie' => 'required_if:tipo,especie,servicio|nullable|numeric|min:0',
        ]);

        if ($datos === null) {
            return $this->redirigir('/donaciones');
        }

        $donante = Donante::find((int) $datos['donante_id']);

        if ($donante === null || (int) $donante->getAttribute('campana_id') !== $campanaId) {
            return $this->conError('/donaciones', 'Ese donante no pertenece a la campana.');
        }

        $tope = TopeLegal::deCampana($campanaId);
        $limite = $tope === null ? 0.0 : (float) $tope->getAttribute('tope_donaciones_individuales');

        $importe = in_array($datos['tipo'], ['especie', 'servicio'], true)
            ? (float) ($datos['valor_estimado_especie'] ?? 0)
            : (float) $datos['monto'];

        $control = new ControlTopesService();
        $evaluacion = $control->evaluarDonacion($campanaId, (int) $donante->getKey(), (string) $datos['tipo'], $importe);
        $excede = $evaluacion['supera'];
        $motivo = trim($request->string('motivo_exceso'));

        // Superar un limite no se bloquea por defecto (decision de la campana), pero exige confirmar y dar un motivo.
        $decision = $control->decidirExceso(
            $excede,
            $request->boolean('confirmar_exceso'),
            $motivo,
            implode(' ', array_map(static fn (array $e): string => (string) $e['mensaje'], $evaluacion['excesos']))
        );

        if ($decision['decision'] === 'bloquear' || $decision['decision'] === 'confirmar') {
            if ($decision['decision'] === 'bloquear') {
                ControlTopesService::auditarExceso('finanzas.donacion_bloqueada', 'donacion', null, $motivo, [
                    'campana_id' => $campanaId, 'donante_id' => (int) $donante->getKey(), 'importe' => $importe,
                ]);
            }

            Session::recordarFormulario($request->except(['_token', 'password']), []);

            return $this->conError('/donaciones', $decision['mensaje']);
        }

        $observacion = null;

        if ($excede) {
            $observacion = 'Supera el limite (' . implode(' | ', array_map(static fn (array $e): string => (string) $e['mensaje'], $evaluacion['excesos']))
                . ') Motivo confirmado: ' . mb_substr($motivo, 0, 300);
        }

        $donacion = Donacion::create($this->soloCamposDeDonacion($datos) + [
            'campana_id' => $campanaId,
            'registrado_por_id' => $request->user()?->getKey(),
            'moneda' => 'COP',
            'fecha_registro' => Dates::today(),
            'estado' => 'pendiente',
            'excede_tope_individual' => $excede,
            'requiere_validacion' => $excede,
            'observaciones_validacion' => $observacion,
        ]);

        if ($excede) {
            ControlTopesService::auditarExceso('finanzas.donacion_excede_limite', 'donacion', (int) $donacion->getKey(), $motivo, [
                'campana_id' => $campanaId,
                'donante_id' => (int) $donante->getKey(),
                'importe' => $importe,
                'excesos' => $evaluacion['excesos'],
            ]);
        }

        return $excede
            ? $this->conError('/donaciones', 'Donacion registrada, pero supera un limite: queda para validacion y el motivo quedo en la auditoria.')
            : $this->conExito('/donaciones', 'Donacion registrada.');
    }

    /**
     * Quita del formulario los campos de control (confirmacion y motivo): no son columnas de la donacion.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function soloCamposDeDonacion(array $datos): array
    {
        unset($datos['confirmar_exceso'], $datos['motivo_exceso']);

        return $datos;
    }

    /** Confirma o rechaza una donacion. Solo direccion de campana. */
    public function resolverDonacion(Request $request, string $id): Response
    {
        if (!$this->esDireccion($request->user())) {
            return $this->conError('/donaciones', 'Solo la direccion de campana puede confirmar o rechazar.');
        }

        $donacion = Donacion::find((int) $id);

        if ($donacion === null || !$this->puedeVer($request, $donacion)) {
            return $this->conError('/donaciones', 'Esa donacion no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'accion' => 'required|in:confirmar,rechazar',
            'numero_comprobante' => 'nullable|string|max:100',
            'motivo' => 'nullable|string|max:500',
        ]);

        if ($datos === null) {
            return $this->redirigir('/donaciones');
        }

        if ($datos['accion'] === 'rechazar') {
            $donacion->update(['estado' => 'rechazada', 'notas' => $datos['motivo'] ?? null]);

            return $this->conExito('/donaciones', 'Donacion rechazada.');
        }

        if (($datos['numero_comprobante'] ?? '') === '') {
            return $this->conError('/donaciones', 'Para confirmar hace falta el numero de comprobante.');
        }

        if ((string) $donacion->getAttribute('estado') === 'confirmada') {
            return $this->conError('/donaciones', 'Esa donacion ya estaba confirmada.');
        }

        $donacion->update([
            'estado' => 'confirmada',
            'numero_comprobante' => $datos['numero_comprobante'],
        ]);

        $this->recalcularTopeDonaciones((int) $donacion->getAttribute('campana_id'));

        return $this->conExito('/donaciones', 'Donacion confirmada.');
    }

    // -----------------------------------------------------------------
    // Gastos
    // -----------------------------------------------------------------

    public function gastos(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $resultado = ['data' => [], 'meta' => []];
        $tope = null;
        $consumo = null;

        if ($campanaId !== null) {
            $query = Gasto::with('responsable', 'aprobadoPor');
            Gasto::scopeCampana($query, $campanaId);

            if ($request->filled('estado')) {
                $query->where('gastos.estado', '=', $request->string('estado'));
            }

            $resultado = $query
                ->orderBy('gastos.fecha_gasto', 'desc')
                ->orderBy('gastos.id', 'desc')
                ->paginate(20, max(1, $request->integer('page', 1)));

            $tope = TopeLegal::deCampana($campanaId);
            $consumo = (new ControlTopesService())->evaluarAprobacion($campanaId);
        }

        return $this->vista($request, 'pages/finanzas/gastos', [
            'titulo' => 'Gastos',
            'resultado' => $resultado,
            'categorias' => self::CATEGORIAS_GASTO,
            'tope' => $tope,
            'consumo' => $consumo,
            'filtros' => ['estado' => $request->string('estado')],
            'puedeDirigir' => $this->esDireccion($request->user()),
        ]);
    }

    public function guardarGasto(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/gastos', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'categoria' => 'required|in:' . implode(',', self::CATEGORIAS_GASTO),
            'descripcion' => 'required|string|max:500',
            'monto' => 'required|numeric|min:0',
            'fecha_gasto' => 'required|date',
            'proveedor' => 'nullable|string|max:200',
            'nit_proveedor' => 'nullable|string|max:20',
            'numero_factura' => 'nullable|string|max:100',
            'metodo_pago' => 'nullable|in:efectivo,transferencia,cheque,tarjeta',
        ]);

        if ($datos === null) {
            return $this->redirigir('/gastos');
        }

        // Control de topes: ejecutado + comprometido + este gasto contra el tope de gastos de la campana.
        $control = new ControlTopesService();
        $evaluacion = $control->evaluarGasto($campanaId, (float) $datos['monto']);
        $excede = (bool) $evaluacion['supera'];
        $motivo = trim($request->string('motivo_exceso'));

        $bloqueo = $this->frenarPorExceso($control, $request, $excede, $motivo, 'El gasto superaria el tope de gastos ('
            . $evaluacion['porcentaje'] . ' % del tope), con lo que quedaria en ' . money($evaluacion['total'])
            . ' frente a ' . money($evaluacion['tope']) . '.', '/gastos', 'finanzas.gasto_bloqueado', [
                'campana_id' => $campanaId, 'monto' => (float) $datos['monto'], 'porcentaje' => $evaluacion['porcentaje'],
            ]);

        if ($bloqueo !== null) {
            return $bloqueo;
        }

        $gasto = Gasto::create($datos + [
            'campana_id' => $campanaId,
            'responsable_id' => $request->user()?->getKey(),
            'moneda' => 'COP',
            'fecha_registro' => Dates::today(),
            'estado' => 'pendiente',
            'requiere_validacion' => $excede,
            'observaciones_validacion' => $excede
                ? 'Supera el tope legal de gastos. Motivo confirmado: ' . mb_substr($motivo, 0, 300)
                : null,
        ]);

        if ($excede) {
            ControlTopesService::auditarExceso('finanzas.gasto_excede_tope', 'gasto', (int) $gasto->getKey(), $motivo, [
                'campana_id' => $campanaId,
                'monto' => (float) $datos['monto'],
                'total_despues' => $evaluacion['total'],
                'tope' => $evaluacion['tope'],
                'porcentaje' => $evaluacion['porcentaje'],
            ]);

            return $this->conError('/gastos', 'Gasto registrado, pero supera el tope legal: queda para validacion y el motivo quedo en la auditoria.');
        }

        // Aviso del nivel que se acaba de alcanzar (80 %, 90 %, tope alcanzado).
        $aviso = $this->avisoDeNivel($evaluacion);

        if ($aviso !== null) {
            Session::flash('aviso', $aviso);
        }

        return $this->conExito('/gastos', 'Gasto registrado.');
    }

    /**
     * Si la operacion supera un tope, decide si se frena (bloqueo duro o falta confirmacion con motivo). Devuelve
     * la respuesta a enviar o null si puede continuar. El formulario se conserva para que la persona solo marque
     * la confirmacion y escriba el motivo.
     *
     * @param array<string, mixed> $contextoAuditoria
     */
    private function frenarPorExceso(
        ControlTopesService $control,
        Request $request,
        bool $supera,
        string $motivo,
        string $queSupera,
        string $destino,
        string $accionBloqueo,
        array $contextoAuditoria
    ): ?Response {
        $decision = $control->decidirExceso($supera, $request->boolean('confirmar_exceso'), $motivo, $queSupera);

        if ($decision['decision'] === 'permitir' || $decision['decision'] === 'confirmado') {
            return null;
        }

        if ($decision['decision'] === 'bloquear') {
            ControlTopesService::auditarExceso($accionBloqueo, 'gasto', null, $motivo, $contextoAuditoria);
        }

        Session::recordarFormulario($request->except(['_token', 'password']), []);

        return $this->conError($destino, $decision['mensaje']);
    }

    /** Texto de aviso para 80 %, 90 % o tope alcanzado; null si no hay nada que avisar. @param array<string, mixed> $evaluacion */
    private function avisoDeNivel(array $evaluacion): ?string
    {
        if (!($evaluacion['configurado'] ?? false)) {
            return null;
        }

        return match ($evaluacion['nivel'] ?? '') {
            ControlTopesService::NIVEL_AVISO => 'Atencion: el gasto ya va en ' . $evaluacion['porcentaje'] . ' % del tope.',
            ControlTopesService::NIVEL_CRITICO => 'Alerta: el gasto ya va en ' . $evaluacion['porcentaje'] . ' % del tope (mas del 90 %).',
            ControlTopesService::NIVEL_TOPE => 'Tope alcanzado: el gasto llego al 100 % del tope.',
            default => null,
        };
    }

    /** Aprueba, rechaza o marca como pagado un gasto. Solo direccion. */
    public function resolverGasto(Request $request, string $id): Response
    {
        if (!$this->esDireccion($request->user())) {
            return $this->conError('/gastos', 'Solo la direccion de campana puede resolver gastos.');
        }

        $gasto = Gasto::find((int) $id);

        if ($gasto === null || !$this->puedeVer($request, $gasto)) {
            return $this->conError('/gastos', 'Ese gasto no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'accion' => 'required|in:aprobar,rechazar,pagar',
            'motivo' => 'nullable|string|max:500',
        ]);

        if ($datos === null) {
            return $this->redirigir('/gastos');
        }

        $estado = (string) $gasto->getAttribute('estado');

        if ($datos['accion'] === 'aprobar') {
            if ($estado === 'aprobado') {
                return $this->conError('/gastos', 'Ese gasto ya estaba aprobado.');
            }

            // Un pendiente ya cuenta como comprometido: aprobarlo no cambia el total. Uno rechazado vuelve a sumar.
            $campanaGasto = (int) $gasto->getAttribute('campana_id');
            $control = new ControlTopesService();
            $evaluacion = $estado === 'pendiente'
                ? $control->evaluarAprobacion($campanaGasto)
                : $control->evaluarGasto($campanaGasto, (float) $gasto->getAttribute('monto'));
            $motivo = trim($request->string('motivo_exceso'));

            $bloqueo = $this->frenarPorExceso($control, $request, (bool) $evaluacion['supera'], $motivo, 'Aprobar este gasto deja el gasto de la campana en '
                . $evaluacion['porcentaje'] . ' % del tope (' . money($evaluacion['total']) . ' frente a ' . money($evaluacion['tope']) . ').', '/gastos', 'finanzas.aprobacion_bloqueada', [
                    'gasto_id' => (int) $gasto->getKey(), 'porcentaje' => $evaluacion['porcentaje'],
                ]);

            if ($bloqueo !== null) {
                return $bloqueo;
            }

            $gasto->update([
                'estado' => 'aprobado',
                'aprobado_por_id' => $request->user()?->getKey(),
                'fecha_aprobacion' => Dates::today(),
            ]);

            if ($evaluacion['supera']) {
                ControlTopesService::auditarExceso('finanzas.gasto_aprobado_sobre_tope', 'gasto', (int) $gasto->getKey(), $motivo, [
                    'total' => $evaluacion['total'], 'tope' => $evaluacion['tope'], 'porcentaje' => $evaluacion['porcentaje'],
                ]);
            }

            $control->sincronizarGastos($campanaGasto);

            $aviso = $this->avisoDeNivel($evaluacion);

            if ($aviso !== null) {
                Session::flash('aviso', $aviso);
            }

            return $this->conExito('/gastos', 'Gasto aprobado.');
        }

        if ($datos['accion'] === 'pagar') {
            if ($estado !== 'aprobado') {
                return $this->conError('/gastos', 'Solo se marcan como pagados los gastos aprobados.');
            }

            $gasto->update(['estado' => 'pagado']);
            (new ControlTopesService())->sincronizarGastos((int) $gasto->getAttribute('campana_id'));

            return $this->conExito('/gastos', 'Gasto marcado como pagado.');
        }

        $gasto->update(['estado' => 'rechazado', 'notas_aprobacion' => $datos['motivo'] ?? null]);
        (new ControlTopesService())->sincronizarGastos((int) $gasto->getAttribute('campana_id'));

        return $this->conExito('/gastos', 'Gasto rechazado.');
    }

    // -----------------------------------------------------------------
    // Calculos compartidos con la API
    // -----------------------------------------------------------------

    private function recalcularTopeDonaciones(int $campanaId): void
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

    /** @return list<array{valor: string, texto: string}> */
    private function opcionesDonante(int $campanaId): array
    {
        $query = Donante::query();
        Donante::scopeCampana($query, $campanaId);

        /** @var list<Donante> $donantes */
        $donantes = $query->orderBy('donantes.total_donado', 'desc')->limit(500)->get();

        return array_map(static fn (Donante $d): array => [
            'valor' => (string) $d->getKey(),
            'texto' => (string) $d->getAttribute('nombre_completo'),
        ], $donantes);
    }
}
