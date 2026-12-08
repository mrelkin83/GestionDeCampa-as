<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\CostoLogisticoService;

/**
 * Base de la API de los costos de logistica (combustible, reembolsos, refrigerios).
 *
 * Leer = logistica.view; crear y editar = logistica.manage; aprobar o rechazar = logistica.aprobar (lo aplican las
 * rutas). Aprobar crea un gasto, asi que exige ademas gastos.edit. Todo se limita a la campana: otra campana es 404.
 */
abstract class CostoLogisticoApiController extends Controller
{
    abstract protected function servicio(): CostoLogisticoService;

    /** Columna del estado del costo ('estado' o 'costo_estado'). */
    protected function columnaEstado(): string
    {
        return 'estado';
    }

    /** @return list<string> filtros que acepta el listado */
    protected function camposFiltro(): array
    {
        return ['estado', 'desde', 'hasta', 'vehiculo_id', 'ruta_id', 'q'];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 20);
        $filtros = [];

        foreach ($this->camposFiltro() as $campo) {
            $filtros[$campo] = $request->string($campo);
        }

        $r = $this->servicio()->listar($campanaId, $filtros, $pagina, $porPagina);

        return Response::json(['success' => true, 'data' => $r['data'], 'meta' => $r['meta'], 'totales' => $r['totales'] ?? null]);
    }

    public function show(Request $request, string $id): Response
    {
        $registro = $this->servicio()->obtener($this->resolveCampanaId($request), (int) $id);

        return $registro === null ? $this->notFound('No encontrado en esta campana.') : $this->success($registro);
    }

    public function store(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->servicio()->reglas());
        $registro = $this->servicio()->crear($campanaId, $datos, (int) $this->user($request)->getKey());

        return $this->created($this->servicio()->obtener($campanaId, (int) $registro->getKey()), 'Registrado.');
    }

    public function update(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->servicio()->reglas());
        $registro = $this->servicio()->actualizar($campanaId, (int) $id, $datos, (int) $this->user($request)->getKey());

        return $registro === null ? $this->notFound('No encontrado en esta campana.') : $this->success($registro, 'Actualizado.');
    }

    /** Aprueba y crea el gasto pendiente enlazado (idempotente: una segunda llamada devuelve el mismo gasto). */
    public function aprobar(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $usuario = $this->user($request);

        if (!$usuario->hasRole('super_admin') && !$usuario->hasPermission('gastos.edit')) {
            return $this->forbidden('Aprobar crea un gasto de campana: ademas de aprobar logistica necesitas el permiso gastos.edit.');
        }

        $r = $this->servicio()->aprobar($campanaId, (int) $id, (int) $usuario->getKey());

        if ($r === null) {
            return $this->notFound('No encontrado en esta campana.');
        }

        return $this->success(
            $this->servicio()->obtener($campanaId, (int) $id),
            $r['creado'] ? 'Aprobado. Se creo un gasto pendiente en Gastos.' : 'Ya estaba aprobado: el gasto enlazado ya existia.'
        );
    }

    public function rechazar(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, ['motivo' => 'required|string|max:500']);
        $fila = $this->servicio()->rechazar($campanaId, (int) $id, (string) $datos['motivo'], (int) $this->user($request)->getKey());

        return $fila === null
            ? $this->notFound('No encontrado en esta campana.')
            : $this->success($this->servicio()->obtener($campanaId, (int) $id), 'Rechazado. No se creo ningun gasto.');
    }
}
