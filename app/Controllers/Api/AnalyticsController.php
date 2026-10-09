<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AnalyticsService;
use Closure;

/**
 * Analitica de campana. Las cinco vistas comparten validacion, control de
 * acceso y forma de respuesta, asi que solo cambian en que calculo piden
 * al servicio.
 */
final class AnalyticsController extends Controller
{
    /** Filtros que el cliente puede enviar. */
    private const FILTROS = [
        'fecha_inicio',
        'fecha_fin',
        'departamento_id',
        'municipio_id',
        'segmento_id',
        'categoria_gasto_id',
        'tipo_evento',
        'canal_comunicacion',
    ];

    public function __construct(
        private readonly AnalyticsService $analytics = new AnalyticsService()
    ) {
    }

    public function general(Request $request): Response
    {
        return $this->responder($request, fn (int $id, array $f): array => $this->analytics->general($id, $f));
    }

    public function votantes(Request $request): Response
    {
        return $this->responder($request, fn (int $id, array $f): array => $this->analytics->votantes($id, $f));
    }

    public function financiero(Request $request): Response
    {
        return $this->responder($request, fn (int $id, array $f): array => $this->analytics->financiero($id, $f));
    }

    public function comunicacion(Request $request): Response
    {
        return $this->responder($request, fn (int $id, array $f): array => $this->analytics->comunicacion($id, $f));
    }

    public function eventos(Request $request): Response
    {
        return $this->responder($request, fn (int $id, array $f): array => $this->analytics->eventos($id, $f));
    }

    private function responder(Request $request, Closure $calcular): Response
    {
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
            'departamento_id' => 'nullable|integer',
            'municipio_id' => 'nullable|integer',
            'segmento_id' => 'nullable|integer',
            'categoria_gasto_id' => 'nullable|integer',
            'tipo_evento' => 'nullable|string|max:50',
            'canal_comunicacion' => 'nullable|string|max:50',
        ]);

        $campanaId = (int) $datos['campana_id'];
        $usuario = $this->user($request);

        $esSuperAdmin = method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin');
        $tieneAcceso = method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);

        if (!$esSuperAdmin && !$tieneAcceso) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $filtros = [];

        foreach (self::FILTROS as $filtro) {
            if (isset($datos[$filtro])) {
                $filtros[$filtro] = $datos[$filtro];
            }
        }

        return $this->success($calcular($campanaId, $filtros));
    }
}
