<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Pantalla de consulta de la auditoria (solo lectura: la tabla es de solo
 * insercion). Los datos los pide assets/js/auditoria.js a /auditoria/datos,
 * que comparte controlador con /api/internal/auditoria; aqui solo se
 * sirve el esqueleto y las listas de los filtros.
 */
final class AuditoriaWebController extends WebController
{
    public function index(Request $request): Response
    {
        $db = Database::connection();

        $acciones = array_column($db->select('SELECT DISTINCT `accion` FROM `auditoria` ORDER BY `accion`'), 'accion');
        $entidades = array_column($db->select('SELECT DISTINCT `entidad` FROM `auditoria` ORDER BY `entidad`'), 'entidad');
        $usuarios = $db->select(
            'SELECT u.`id`, CONCAT(u.`first_name`, CHAR(32), u.`last_name`) AS nombre'
            . ' FROM `users` u WHERE u.`id` IN (SELECT DISTINCT `user_id` FROM `auditoria` WHERE `user_id` IS NOT NULL)'
            . ' ORDER BY u.`first_name`, u.`last_name`'
        );

        return $this->vista($request, 'pages/auditoria/index', [
            'titulo' => 'Auditoria',
            'acciones' => $acciones,
            'entidades' => $entidades,
            'usuarios' => $usuarios,
        ]);
    }
}
