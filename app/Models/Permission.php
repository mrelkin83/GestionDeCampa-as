<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsToMany;

/**
 * Permiso del catalogo.
 *
 * La comprobacion de permisos no pasa por aqui: vive en la columna JSON
 * `roles.permissions`, que es la que lee User::hasPermission(). Esta tabla
 * y su pivote quedan como catalogo para poblar formularios y auditar que
 * permisos existen.
 */
final class Permission extends Model
{
    protected static string $table = 'permissions';

    protected static array $fillable = ['module', 'action', 'name', 'description'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permission', 'permission_id', 'role_id');
    }
}
