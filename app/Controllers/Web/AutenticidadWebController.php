<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Services\Autenticidad\AutenticidadConsultaService;

/**
 * Autenticidad del E-14 (Fase G5): resumen y lista de actas con el resultado
 * de los chequeos anti-fraude. Solo para quien valida actas.
 */
final class AutenticidadWebController extends WebController
{
    public function __construct(private readonly AutenticidadConsultaService $consulta = new AutenticidadConsultaService())
    {
    }

    public function index(Request $request): Response
    {
        $crudo = $request->input('filtro', '');
        $filtro = is_string($crudo) ? $crudo : '';

        return $this->vista($request, 'pages/dashboard/autenticidad', [
            'titulo' => 'Autenticidad del E-14',
            'resumen' => $this->consulta->resumen(),
            'resultado' => $this->consulta->listar($filtro, $request->integer('page', 1)),
            'filtro' => array_key_exists($filtro, AutenticidadConsultaService::FILTROS) ? $filtro : '',
            'filtros' => AutenticidadConsultaService::FILTROS,
            'ruta' => '/dia-d/autenticidad',
        ]);
    }
}
