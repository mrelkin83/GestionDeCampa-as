<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\HasMany;

/**
 * Rol del sistema: super_admin, admin_campana, coordinador,
 * operador_call_center, testigo, juridico.
 *
 * Los permisos viven en la columna JSON `permissions` como arreglo de
 * cadenas, y admiten comodin por modulo ("donaciones.*").
 */
final class Role extends Model
{
    protected static string $table = 'roles';

    protected static array $fillable = [
        'name',
        'display_name',
        'description',
        'permissions',
        'is_active',
    ];

    protected static array $casts = [
        'permissions' => 'array',
        'is_active' => 'boolean',
    ];

    protected static bool $softDeletes = true;

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /** @return list<string> */
    public function permissionList(): array
    {
        $permissions = $this->getAttribute('permissions');

        return is_array($permissions) ? array_values(array_filter($permissions, 'is_string')) : [];
    }
}
