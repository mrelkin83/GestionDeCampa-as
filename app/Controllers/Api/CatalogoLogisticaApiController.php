<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\CatalogoLogisticaService;

/**
 * Base de la API de los catalogos de logistica (vehiculos, conductores, puntos de encuentro).
 *
 * Todo se limita a la campana resuelta (campana_id o la primera del usuario); un id de otra campana es 404.
 * DELETE no borra: da de baja logica (estado inactivo) porque hay rutas que apuntan al registro.
 */
abstract class CatalogoLogisticaApiController extends Controller
{
    abstract protected function servicio(): CatalogoLogisticaService;

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 20);

        return $this->paginated($this->servicio()->listar($campanaId, [
            'estado' => $request->string('estado'),
            'q' => $request->string('q'),
        ], $pagina, $porPagina));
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

        return $this->created($registro, 'Creado.');
    }

    public function update(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->servicio()->reglas());
        $registro = $this->servicio()->actualizar($campanaId, (int) $id, $datos);

        return $registro === null ? $this->notFound('No encontrado en esta campana.') : $this->success($registro, 'Actualizado.');
    }

    /** Baja logica. */
    public function destroy(Request $request, string $id): Response
    {
        $registro = $this->servicio()->cambiarEstado($this->resolveCampanaId($request), (int) $id, 'inactivo');

        return $registro === null ? $this->notFound('No encontrado en esta campana.') : $this->success($registro, 'Dado de baja.');
    }

    public function activar(Request $request, string $id): Response
    {
        $registro = $this->servicio()->cambiarEstado($this->resolveCampanaId($request), (int) $id, 'activo');

        return $registro === null ? $this->notFound('No encontrado en esta campana.') : $this->success($registro, 'Activado.');
    }
}
