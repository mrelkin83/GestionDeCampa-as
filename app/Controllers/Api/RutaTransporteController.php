<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\RutaTransporteService;

/** API de rutas de transporte: CRUD, estado, paradas y viajes. Todo limitado a la campana (otra campana = 404). */
final class RutaTransporteController extends Controller
{
    public function __construct(private readonly RutaTransporteService $rutas = new RutaTransporteService())
    {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 20);

        return $this->paginated($this->rutas->listar($campanaId, [
            'fecha' => $request->string('fecha'),
            'estado' => $request->string('estado'),
            'puesto_id' => $request->integer('puesto_id'),
            'q' => $request->string('q'),
        ], $pagina, $porPagina));
    }

    public function show(Request $request, string $id): Response
    {
        $ruta = $this->rutas->obtener($this->resolveCampanaId($request), (int) $id);

        return $ruta === null ? $this->notFound('Ruta no encontrada en esta campana.') : $this->success($ruta);
    }

    public function store(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->rutas->reglas());
        $r = $this->rutas->crear($campanaId, $datos, (int) $this->user($request)->getKey());

        return $this->created(['ruta' => $r['ruta'], 'advertencias' => $r['advertencias']], 'Ruta creada.');
    }

    public function update(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->rutas->reglas());
        $r = $this->rutas->actualizar($campanaId, (int) $id, $datos, (int) $this->user($request)->getKey());

        return $r === null
            ? $this->notFound('Ruta no encontrada en esta campana.')
            : $this->success(['ruta' => $r['ruta'], 'advertencias' => $r['advertencias']], 'Ruta actualizada.');
    }

    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, ['estado' => 'required|in:' . implode(',', RutaTransporteService::ESTADOS)]);
        $ruta = $this->rutas->cambiarEstado($campanaId, (int) $id, (string) $datos['estado'], (int) $this->user($request)->getKey());

        return $ruta === null ? $this->notFound('Ruta no encontrada en esta campana.') : $this->success($ruta, 'Estado actualizado.');
    }

    public function agregarParada(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, [
            'punto_encuentro_id' => 'required|integer',
            'hora_estimada' => 'nullable|string|max:8',
        ]);
        $parada = $this->rutas->agregarParada($campanaId, (int) $id, (int) $datos['punto_encuentro_id'], $datos['hora_estimada'] ?? null);

        return $parada === null ? $this->notFound('Ruta no encontrada en esta campana.') : $this->created($parada, 'Parada agregada.');
    }

    public function moverParada(Request $request, string $id, string $paradaId): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, ['direccion' => 'required|in:subir,bajar']);

        return $this->rutas->moverParada($campanaId, (int) $id, (int) $paradaId, (string) $datos['direccion'])
            ? $this->success(null, 'Parada movida.')
            : $this->notFound('Parada no encontrada en esta campana.');
    }

    public function quitarParada(Request $request, string $id, string $paradaId): Response
    {
        return $this->rutas->quitarParada($this->resolveCampanaId($request), (int) $id, (int) $paradaId)
            ? $this->success(null, 'Parada quitada.')
            : $this->notFound('Parada no encontrada en esta campana.');
    }

    public function registrarViaje(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, $this->rutas->reglasViaje());
        $viaje = $this->rutas->registrarViaje($campanaId, (int) $id, $datos, (int) $this->user($request)->getKey());

        return $viaje === null ? $this->notFound('Ruta no encontrada en esta campana.') : $this->created($viaje, 'Viaje registrado.');
    }

    public function registrarLlegada(Request $request, string $id, string $viajeId): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, [
            'llegada_at' => 'nullable|string|max:25',
            'pasajeros' => 'nullable|integer|min:0|max:1000',
            'observaciones' => 'nullable|string|max:500',
        ]);
        $viaje = $this->rutas->registrarLlegada($campanaId, (int) $viajeId, $datos, (int) $this->user($request)->getKey());

        return $viaje === null ? $this->notFound('Viaje no encontrado en esta campana.') : $this->success($viaje, 'Llegada registrada.');
    }
}
