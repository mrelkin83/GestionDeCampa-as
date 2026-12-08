<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Services\Admin\CampanaAdminService;
use App\Services\Auditoria;

/**
 * /ajustes/campana: ver y editar los datos de la campana ACTIVA (permiso campana.edit, el mismo de la API).
 *
 * Una instalacion es de una campana (docs/DISENO-MAESTRO.md): no hay alta ni cambio de campana aqui. Si el
 * usuario tiene varias, el selector de la barra superior decide cual se edita. El logo no se sube: no existe
 * un servicio de subida seguro de logos, y se prefiere no abrir uno aqui.
 */
final class CampanaAjustesWebController extends WebController
{
    public function ver(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));

        if ($campana === null) {
            return $this->vista($request, 'pages/ajustes/campana', ['titulo' => 'Campana', 'editable' => null]);
        }

        $municipios = Database::connection()->select('SELECT `id`, `nombre`, `departamento_id` FROM `municipios` ORDER BY `nombre`');

        return $this->vista($request, 'pages/ajustes/campana', [
            'titulo' => 'Campana',
            'editable' => $campana,
            'contacto' => CampanaAdminService::contactoDe($campana),
            'cargos' => CargoElectoral::query()->orderBy('nombre')->get(),
            'departamentos' => Departamento::query()->orderBy('nombre')->get(),
            'municipios' => $municipios,
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));

        if ($campana === null) {
            return $this->conError('/ajustes/campana', 'No tienes una campana activa.');
        }

        $servicio = new CampanaAdminService();
        $validador = Validator::make($request->all(), CampanaAdminService::reglas());

        if ($validador->fails()) {
            Session::recordarFormulario($request->except(['_token']), $validador->errors());

            return $this->redirigir('/ajustes/campana');
        }

        $datos = $validador->validated();
        $errores = $servicio->validarRelaciones($datos);

        if ($errores !== []) {
            Session::recordarFormulario($request->except(['_token']), $errores);

            return $this->redirigir('/ajustes/campana');
        }

        $cambios = $servicio->actualizar($campana, $datos);

        if ($cambios !== []) {
            Auditoria::registrar('campana.editada', 'campana', (int) $campana->getKey(), ['cambios' => $cambios]);
        }

        return $this->conExito('/ajustes/campana', $cambios === [] ? 'No hubo cambios.' : 'Datos de la campana actualizados.');
    }
}
