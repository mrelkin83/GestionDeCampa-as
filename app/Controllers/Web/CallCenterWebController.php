<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\CallCenter\ColaLlamadasService;
use App\Services\Logistica\PuntoEncuentroService;

/**
 * Pantalla del operador del call center ("Mi cola"). Exige callcenter.operar.
 *
 * El sistema NO marca ni graba llamadas: el operador llama desde su telefono (el numero es un enlace tel:) y registra
 * aqui el resultado. El operador solo ve la llamada que tiene asignada: no hay listados de telefonos ni exportaciones.
 */
final class CallCenterWebController extends LogisticaWebController
{
    public function __construct(private readonly ColaLlamadasService $cola = new ColaLlamadasService())
    {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $userId = (int) $this->usuarioId($request);
        $abierta = $this->cola->abiertaDe($campanaId, $userId);
        $llamada = null;

        if ($abierta !== null) {
            $this->cola->marcarIniciada((int) $abierta['id']);
            $llamada = $this->cola->detalleParaOperador($campanaId, $userId, (int) $abierta['id']);
        }

        $puntos = [];

        if ($llamada !== null) {
            $puntos = array_map(
                static fn (Model $p): array => ['valor' => (string) $p->getKey(), 'texto' => (string) $p->getAttribute('nombre')],
                (new PuntoEncuentroService())->opciones($campanaId)
            );
        }

        return $this->vista($request, 'pages/callcenter/cola', [
            'titulo' => 'Mi cola de llamadas',
            'llamada' => $llamada,
            'resumen' => $this->cola->resumenDelDia($campanaId, $userId),
            'puntos' => $puntos,
            'puedeTransporte' => $this->puede($request, 'movilizacion.marcar'),
        ]);
    }

    /** "Siguiente llamada": asigna UNA persona (o explica por que no hay). */
    public function siguiente(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $cl = $request->integer('campana_llamada_id');
        $r = $this->cola->siguiente($campanaId, (int) $this->usuarioId($request), $cl > 0 ? $cl : null);

        return in_array($r['estado'], ['asignada', 'reanudada'], true)
            ? $this->conExito('/callcenter', $r['mensaje'])
            : $this->conError('/callcenter', $r['mensaje']);
    }

    public function resultado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        try {
            $r = $this->cola->resolver(
                $campanaId,
                (int) $this->usuarioId($request),
                (int) $id,
                $request->all(),
                $this->puede($request, 'movilizacion.marcar')
            );
        } catch (ValidationException $e) {
            $mensajes = [];

            foreach ($e->errors() as $lista) {
                array_push($mensajes, ...$lista);
            }

            return $this->conError('/callcenter', implode(' ', array_unique($mensajes)) ?: 'Revisa los datos de la llamada.');
        }

        return $this->conExito('/callcenter', $r['baja_registrada']
            ? 'Resultado registrado. La persona quedo fuera de todas las colas de llamadas.'
            : 'Resultado registrado.');
    }
}
