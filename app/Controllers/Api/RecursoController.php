<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\RecursoService;

/** API del inventario de recursos y su bitacora de movimientos. Todo limitado a la campana (otra campana = 404). */
final class RecursoController extends Controller
{
    public function __construct(private readonly RecursoService $recursos = new RecursoService())
    {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 20);

        return $this->paginated($this->recursos->listar($campanaId, [
            'q' => $request->string('q'),
            'tipo' => $request->string('tipo'),
            'estado' => $request->string('estado'),
            'consumible' => $request->string('consumible'),
        ], $pagina, $porPagina));
    }

    public function show(Request $request, string $id): Response
    {
        $recurso = $this->recursos->obtener($this->resolveCampanaId($request), (int) $id);

        return $recurso === null ? $this->notFound('Recurso no encontrado en esta campana.') : $this->success($recurso);
    }

    public function pendientes(Request $request): Response
    {
        return $this->success($this->recursos->pendientes($this->resolveCampanaId($request)));
    }

    public function store(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->recursos->reglas());
        $recurso = $this->recursos->crear($campanaId, $datos, (int) $this->user($request)->getKey());

        return $this->created($this->recursos->obtener($campanaId, (int) $recurso->getKey()), 'Recurso registrado.');
    }

    public function update(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->recursos->reglas());
        $recurso = $this->recursos->actualizar($campanaId, (int) $id, $datos, (int) $this->user($request)->getKey());

        return $recurso === null ? $this->notFound('Recurso no encontrado en esta campana.') : $this->success($recurso, 'Recurso actualizado.');
    }

    /** Prestar, devolver, entregar, ajustar, reportar dano o perdida, dar de baja. 422 si el movimiento no es posible. */
    public function movimiento(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->recursos->reglasMovimiento());
        $r = $this->recursos->registrarMovimiento($campanaId, (int) $id, $datos, (int) $this->user($request)->getKey());

        return $r === null ? $this->notFound('Recurso no encontrado en esta campana.') : $this->created($r, 'Movimiento registrado.');
    }
}
