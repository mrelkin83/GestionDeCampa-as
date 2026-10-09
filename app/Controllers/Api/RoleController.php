<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Role;

/**
 * Catalogo de roles. Alimenta el selector del formulario de creacion de
 * usuarios, por eso la ruta exige super_admin.
 */
final class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $roles = Role::query()
            ->where('is_active', '=', true)
            ->orderBy('id')
            ->get();

        return $this->success(array_map(
            static fn (Role $role): array => [
                'id' => $role->getKey(),
                'name' => $role->getAttribute('name'),
                'display_name' => $role->getAttribute('display_name'),
                'description' => $role->getAttribute('description'),
            ],
            $roles
        ));
    }
}
