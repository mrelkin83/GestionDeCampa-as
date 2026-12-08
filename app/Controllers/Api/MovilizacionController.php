<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\MovilizacionService;
use App\Support\Descarga;

/**
 * API de la movilizacion del dia D: tablero, lista de votantes, marcas de "ya voto", transporte y CSV.
 * Registra participacion, nunca por quien voto. Todo limitado a la campana (otra campana = 404).
 */
final class MovilizacionController extends Controller
{
    public function __construct(private readonly MovilizacionService $movilizacion = new MovilizacionService())
    {
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        return [
            'municipio_id' => $request->integer('municipio_id'),
            'zona_id' => $request->integer('zona_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'lider_id' => $request->integer('lider_id'),
            'fecha' => $request->string('fecha'),
        ];
    }

    public function resumen(Request $request): Response
    {
        return $this->success($this->movilizacion->resumenCorto($this->resolveCampanaId($request), $this->filtros($request)));
    }

    public function votantes(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        [$porPagina, $pagina] = $this->paginationParams($request, 20);
        $estado = in_array($request->string('estado', 'pendientes'), ['pendientes', 'votaron', 'todos'], true)
            ? $request->string('estado', 'pendientes') : 'pendientes';

        return $this->paginated($this->movilizacion->listar(
            $campanaId,
            $this->filtros($request),
            $estado,
            $request->string('q'),
            $pagina,
            $porPagina
        ));
    }

    public function pendientesCsv(Request $request): Response
    {
        $csv = $this->movilizacion->exportarPendientesCsv(
            $this->resolveCampanaId($request),
            $this->filtros($request),
            (int) $this->user($request)->getKey()
        );

        return Descarga::respuesta($csv, 'pendientes-movilizacion.csv', Descarga::MIME_CSV);
    }

    /** Marca o desmarca "ya voto". Cuerpo: {"ya_voto": true|false}. Idempotente. */
    public function marcar(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, ['ya_voto' => 'required|boolean']);
        $r = $this->movilizacion->marcarVoto(
            $campanaId,
            (int) $id,
            filter_var($datos['ya_voto'], FILTER_VALIDATE_BOOLEAN),
            (int) $this->user($request)->getKey(),
            'api'
        );

        return $r === null ? $this->notFound('Votante no encontrado en esta campana.') : $this->success($r);
    }

    public function transporte(Request $request, string $id): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $datos = $this->validate($request, [
            'necesita_transporte' => 'required|boolean',
            'punto_encuentro_id' => 'nullable|integer',
        ]);
        $r = $this->movilizacion->actualizarTransporte(
            $campanaId,
            (int) $id,
            filter_var($datos['necesita_transporte'], FILTER_VALIDATE_BOOLEAN),
            isset($datos['punto_encuentro_id']) ? (int) $datos['punto_encuentro_id'] : null,
            (int) $this->user($request)->getKey()
        );

        return $r === null ? $this->notFound('Votante no encontrado en esta campana.') : $this->success($r);
    }
}
