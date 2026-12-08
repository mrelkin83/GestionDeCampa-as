<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\TerritorioService;
use App\Services\Brigadas\VisitaService;

/**
 * "Mi brigada": pantalla para el celular de quien sale a la calle. Muestra SOLO los territorios de sus equipos (o todos si
 * tiene brigadas.manage), un boton grande para registrar la visita y el contador del dia. Sin modo offline en esta entrega:
 * si no hay senal, la pantalla avisa y la visita no se pierde del formulario (se puede reintentar).
 *
 * Exige brigadas.registrar. Un territorio ajeno responde 404 (no se revela que existe).
 */
final class MiBrigadaWebController extends BrigadasWebController
{
    public function __construct(
        private readonly TerritorioService $territorios = new TerritorioService(),
        private readonly VisitaService $visitas = new VisitaService()
    ) {
    }

    /** @return array<string, mixed> */
    private function datos(Request $request, int $campanaId): array
    {
        $userId = (int) $this->usuarioId($request);

        return [
            'territorios' => $this->territorios->paraBrigadista($campanaId, $userId, $this->alcanceCompleto($request)),
            'contador' => $this->visitas->contadorDelDia($campanaId, $userId),
            'recientes' => $this->visitas->ultimasDelUsuario($campanaId, $userId),
        ];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/brigadas/mi-brigada', [
            'titulo' => 'Mi brigada',
            'resultados' => BrigadasSupport::RESULTADOS,
            'documentos' => ['CC', 'CE', 'TI', 'PAS'],
        ] + $this->datos($request, $campanaId));
    }

    /** Territorios, contador y visitas de hoy en JSON (para refrescar sin recargar). */
    public function resumen(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Response::success($this->datos($request, $campanaId));
    }

    /** Registra una visita (JSON). */
    public function registrar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        $userId = (int) $this->usuarioId($request);

        try {
            $datos = $this->visitas->validar($request->all());
            $r = $this->visitas->registrar($campanaId, (int) $id, $userId, $datos, $this->alcanceCompleto($request));
        } catch (ValidationException $e) {
            return self::errorJson($e);
        }

        if ($r === null) {
            return Response::error('Ese territorio no existe o no es de tu brigada.', 404);
        }

        return Response::success([
            'visita_id' => (int) $r['visita']->getKey(),
            'duplicada' => $r['duplicada'],
            'ficha' => $r['ficha'],
            'contador' => $this->visitas->contadorDelDia($campanaId, $userId),
        ], $r['duplicada'] ? 'La visita ya estaba registrada.' : 'Visita registrada.', $r['duplicada'] ? 200 : 201);
    }
}
