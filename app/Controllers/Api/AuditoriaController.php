<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Consulta de la auditoria de acciones sensibles (solo lectura).
 * Ruta protegida con el permiso auditoria.view.
 */
final class AuditoriaController extends Controller
{
    public function index(Request $request): Response
    {
        $datos = $this->validate($request, [
            'accion' => 'nullable|string|max:80',
            'entidad' => 'nullable|string|max:60',
            'entidad_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date',
        ]);

        $donde = [];
        $bindings = [];

        foreach (['accion', 'entidad', 'entidad_id', 'user_id'] as $campo) {
            if (isset($datos[$campo]) && $datos[$campo] !== '') {
                $donde[] = "a.`{$campo}` = ?";
                $bindings[] = $datos[$campo];
            }
        }

        // Rango de fechas inclusivo por dia: [desde 00:00, dia siguiente de hasta).
        if (!empty($datos['desde'])) {
            $donde[] = 'a.`created_at` >= ?';
            $bindings[] = date('Y-m-d', strtotime((string) $datos['desde'])) . ' 00:00:00';
        }

        if (!empty($datos['hasta'])) {
            $donde[] = 'a.`created_at` < ?';
            $bindings[] = date('Y-m-d', strtotime((string) $datos['hasta'] . ' +1 day')) . ' 00:00:00';
        }

        $filtro = $donde === [] ? '' : ' WHERE ' . implode(' AND ', $donde);
        [$porPagina, $pagina] = $this->paginationParams($request, 50);
        $db = Database::connection();

        $total = (int) ($db->selectOne('SELECT COUNT(*) AS n FROM `auditoria` a' . $filtro, $bindings)['n'] ?? 0);
        $filas = $db->select(
            'SELECT a.`id`, a.`user_id`, CONCAT(u.`first_name`, CHAR(32), u.`last_name`) AS usuario, a.`rol`, a.`accion`, a.`entidad`, a.`entidad_id`,'
            . ' a.`datos`, a.`ip`, a.`created_at`'
            . ' FROM `auditoria` a LEFT JOIN `users` u ON u.`id` = a.`user_id`'
            . $filtro . ' ORDER BY a.`id` DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) (($pagina - 1) * $porPagina),
            $bindings
        );

        return $this->success([
            'data' => array_map(static function (array $f): array {
                $f['datos'] = $f['datos'] === null ? null : json_decode((string) $f['datos'], true);

                return $f;
            }, $filas),
            'total' => $total,
            'per_page' => $porPagina,
            'current_page' => $pagina,
            'last_page' => max(1, (int) ceil($total / $porPagina)),
        ]);
    }
}
