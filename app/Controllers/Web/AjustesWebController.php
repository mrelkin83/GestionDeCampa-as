<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;

/**
 * Pantallas de ajustes del sistema. Hoy solo el proveedor de IA que lee el
 * E-14 (permiso ajustes.ia). Los datos los trae el JavaScript de la pagina de
 * /ajustes/ia/datos*, que comparte controlador con /api/internal/ajustes/ia.
 */
final class AjustesWebController extends WebController
{
    public function ia(Request $request): Response
    {
        return $this->vista($request, 'pages/ajustes/ia', ['titulo' => 'Ajustes de IA']);
    }
}
