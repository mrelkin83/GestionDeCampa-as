<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\Formato;
use App\Services\Logistica\MovilizacionService;
use App\Services\Logistica\PuntoEncuentroService;
use App\Services\Logistica\RefrigerioService;

/**
 * Refrigerios y alimentacion del EQUIPO de la campana el dia D (testigos, conductores, coordinadores, voluntarios).
 * NO son para votantes: criterio de prudencia, pendiente de revision juridica. Aprobar el costo crea el gasto enlazado.
 */
final class RefrigerioWebController extends CostoLogisticoWebController
{
    protected function servicio(): CostoLogisticoService
    {
        return new RefrigerioService();
    }

    protected function base(): string
    {
        return '/logistica/refrigerios';
    }

    protected function carpeta(): string
    {
        return 'refrigerios';
    }

    protected function columnaEstado(): string
    {
        return 'costo_estado';
    }

    protected function textos(): array
    {
        return [
            'singular' => 'Entrega de refrigerios',
            'plural' => 'Refrigerios del equipo',
            'descripcion' => 'Alimentacion del dia D para el equipo de la campana: testigos, conductores, coordinadores y voluntarios. Se planea por puesto, se marca como entregada y su costo pasa a Gastos al aprobarlo.',
            'nuevo' => 'Planear entrega',
            'vacio' => 'Todavia no hay entregas de refrigerios con esos filtros.',
        ];
    }

    protected function aviso(): ?string
    {
        return 'Los refrigerios son solo para el EQUIPO de la campana (testigos, conductores, coordinadores y voluntarios), nunca para votantes. '
            . 'Es un criterio de prudencia que esta pendiente de revision juridica.';
    }

    protected function columnas(): array
    {
        return [
            ['titulo' => 'Fecha'], ['titulo' => 'Puesto / punto'], ['titulo' => 'Para'], ['titulo' => 'Planeadas', 'clase' => 'text-right'],
            ['titulo' => 'Entregadas', 'clase' => 'text-right'], ['titulo' => 'Proveedor y costo'], ['titulo' => 'Estado'],
        ];
    }

    protected function fila(array $f): array
    {
        $lugar = trim((string) ($f['puesto_nombre'] ?? '')) ?: '—';
        $costo = $f['costo'] > 0 ? Formato::dinero($f['costo']) : 'Sin costo registrado';

        return [
            Formato::fecha((string) $f['fecha']) . ($f['hora_entrega'] !== null ? ' ' . substr((string) $f['hora_entrega'], 0, 5) : ''),
            ['html' => '<span class="font-medium text-gray-900">' . e($lugar) . '</span>'
                . ($f['punto_nombre'] !== null ? '<br><span class="text-xs text-gray-500">' . e($f['punto_nombre']) . '</span>' : '')],
            RefrigerioService::ETIQUETAS_DESTINATARIOS[(string) $f['destinatarios']] ?? (string) $f['destinatarios'],
            (string) $f['cantidad_planeada'],
            $f['cantidad_entregada'] === null ? '—' : (string) $f['cantidad_entregada'],
            ['html' => e((string) ($f['proveedor'] ?? '—')) . '<br><span class="text-xs text-gray-500">' . e($costo) . '</span>'],
            ['html' => self::insignia(Formato::legible((string) $f['estado']), match ((string) $f['estado']) {
                'entregada' => 'exito', 'cancelada' => 'error', 'despachada' => 'info', default => 'neutro',
            }) . '<br>' . self::insigniaCosto((string) $f['costo_estado'])],
        ];
    }

    protected function camposFiltro(int $campanaId): array
    {
        $estados = array_map(static fn (string $e): array => ['valor' => $e, 'texto' => Formato::legible($e)], RefrigerioService::ESTADOS_ENTREGA);
        $destinos = [];

        foreach (RefrigerioService::ETIQUETAS_DESTINATARIOS as $valor => $texto) {
            $destinos[] = ['valor' => $valor, 'texto' => $texto];
        }

        return [
            ['nombre' => 'estado', 'etiqueta' => 'Entrega', 'tipo' => 'select', 'opciones' => $estados],
            ['nombre' => 'costo_estado', 'etiqueta' => 'Costo', 'tipo' => 'select', 'opciones' => self::opcionesEstadoCosto()],
            ['nombre' => 'destinatarios', 'etiqueta' => 'Para', 'tipo' => 'select', 'opciones' => $destinos],
            ['nombre' => 'puesto_id', 'etiqueta' => 'Puesto', 'tipo' => 'select', 'opciones' => $this->puestos($campanaId)],
            ['nombre' => 'desde', 'etiqueta' => 'Desde', 'tipo' => 'date'],
            ['nombre' => 'hasta', 'etiqueta' => 'Hasta', 'tipo' => 'date'],
        ];
    }

    protected function totalesTexto(array $resultado): array
    {
        $t = $resultado['totales'];

        return [
            $t['planeado'] . ' planeados',
            $t['entregado'] . ' entregados',
            'Costo (entregados, sin rechazados): ' . Formato::dinero($t['costo']),
        ];
    }

    protected function datosFormulario(int $campanaId, ?array $registro): array
    {
        $destinos = [];

        foreach (RefrigerioService::ETIQUETAS_DESTINATARIOS as $valor => $texto) {
            $destinos[] = ['valor' => $valor, 'texto' => $texto];
        }

        return [
            'destinos' => $destinos,
            'puestos' => $this->puestos($campanaId, $registro === null || $registro['puesto_votacion_id'] === null ? null : (int) $registro['puesto_votacion_id']),
            'puntos' => self::opciones(
                (new PuntoEncuentroService())->opciones($campanaId, $registro === null || $registro['punto_encuentro_id'] === null ? null : (int) $registro['punto_encuentro_id']),
                static fn (\App\Core\Model $p): string => (string) $p->getAttribute('nombre')
            ),
        ];
    }

    /** @return list<array{valor: string, texto: string}> */
    private function puestos(int $campanaId, ?int $incluirId = null): array
    {
        $puestos = (new MovilizacionService())->catalogoFiltros($campanaId)['puestos'];

        if ($puestos === []) {
            $puestos = \App\Core\Database::connection()->select('SELECT `id`, `nombre` FROM `puestos_votacion` ORDER BY `nombre` LIMIT 500');
        }

        // Los puestos con testigos o rutas tambien cuentan, aunque no tengan votantes.
        $conteo = \App\Core\Database::connection()->select(
            'SELECT DISTINCT p.id, p.nombre FROM `puestos_votacion` p
             WHERE p.id IN (SELECT puesto_votacion_id FROM `testigo_asignaciones` WHERE campana_id = ? AND is_active = 1)
                OR p.id IN (SELECT puesto_votacion_id FROM `rutas_transporte` WHERE campana_id = ?)
                OR p.id IN (SELECT puesto_votacion_id FROM `entregas_refrigerio` WHERE campana_id = ? AND puesto_votacion_id IS NOT NULL)
             LIMIT 500',
            [$campanaId, $campanaId, $campanaId]
        );

        $porId = [];

        foreach (array_merge($puestos, $conteo) as $p) {
            $porId[(int) $p['id']] = ['valor' => (string) $p['id'], 'texto' => (string) $p['nombre']];
        }

        if ($incluirId !== null && !isset($porId[$incluirId])) {
            $p = \App\Core\Database::connection()->selectOne('SELECT `id`, `nombre` FROM `puestos_votacion` WHERE `id` = ?', [$incluirId]);

            if ($p !== null) {
                $porId[$incluirId] = ['valor' => (string) $p['id'], 'texto' => (string) $p['nombre']];
            }
        }

        $lista = array_values($porId);
        usort($lista, static fn (array $a, array $b): int => strcasecmp($a['texto'], $b['texto']));

        return $lista;
    }

    protected function extraLista(Request $request, int $campanaId): string
    {
        $fecha = $request->string('fecha_plan');
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1 ? $fecha : Dates::today();

        return View::render('pages/logistica/refrigerios/sugerencias', [
            'fecha' => $fecha,
            'sugerencias' => (new RefrigerioService())->sugerencias($campanaId, $fecha),
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
            'base' => $this->base(),
        ]);
    }

    protected function accionesExtra(array $f, bool $puedeGestionar): string
    {
        $estado = (string) $f['estado'];

        if (!$puedeGestionar || (string) $f['costo_estado'] !== 'registrada' || $estado === 'entregada') {
            return '';
        }

        $id = (int) $f['id'];
        $csrf = Session::token();
        $url = e($this->base() . '/' . $id . '/estado');
        $boton = static fn (string $nuevo, string $texto, string $clase): string => '<form method="post" action="' . $url . '">'
            . '<input type="hidden" name="_token" value="' . e(Session::token()) . '"><input type="hidden" name="estado" value="' . $nuevo . '">'
            . '<button type="submit" class="text-sm font-medium ' . $clase . ' hover:underline">' . $texto . '</button></form>';

        $html = '<div class="mt-1 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-2">';

        if ($estado === 'cancelada') {
            return $html . $boton('planeada', 'Reabrir', 'text-primary-700') . '</div>';
        }

        if ($estado === 'planeada') {
            $html .= $boton('despachada', 'Marcar despachada', 'text-primary-700');
        }

        $html .= '<details class="text-sm"><summary class="cursor-pointer font-medium text-green-700">Marcar entregada</summary>'
            . '<form method="post" action="' . $url . '" class="mt-2 flex flex-wrap items-end gap-2">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '"><input type="hidden" name="estado" value="entregada">'
            . '<label class="text-xs text-gray-500">Entregados<input type="number" name="cantidad_entregada" min="0" max="100000" value="' . (int) $f['cantidad_planeada']
            . '" class="mt-1 block w-24 rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>'
            . '<label class="text-xs text-gray-500">Hora<input type="time" name="hora_entrega" class="mt-1 block rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>'
            . '<button type="submit" class="rounded-lg bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700">Guardar</button></form></details>';
        $html .= $boton('cancelada', 'Cancelar', 'text-red-600');

        return $html . '</div>';
    }

    /** Cambia el estado de la entrega (despachada, entregada, cancelada). */
    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, [
            'estado' => 'required|in:' . implode(',', RefrigerioService::ESTADOS_ENTREGA),
            'cantidad_entregada' => 'nullable|integer|min:0|max:100000',
            'hora_entrega' => 'nullable|regex:/^\d{2}:\d{2}(:\d{2})?$/',
        ]);

        if ($datos === null) {
            return $this->conError($this->base(), 'Revisa la cantidad y la hora de la entrega.');
        }

        return $this->intentar($request, $this->base(), function () use ($campanaId, $id, $datos, $request): Response {
            $fila = (new RefrigerioService())->cambiarEstado($campanaId, (int) $id, (string) $datos['estado'], $datos, $this->usuarioId($request));

            return $fila === null ? $this->noEncontrado() : $this->conExito($this->base(), 'Estado de la entrega actualizado.');
        });
    }
}
