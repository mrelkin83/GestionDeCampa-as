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

    /**
     * Decide si una lista de permisos concede $permiso. Es la regla de autorizacion del sistema:
     * '*' concede todo; 'modulo.*' concede 'modulo.loquesea'; el resto, por igualdad. Un comodin al
     * principio ('*.view') no concede nada (ver el seeder).
     *
     * @param list<string> $concedidos
     */
    public static function concede(array $concedidos, string $permiso): bool
    {
        if (in_array('*', $concedidos, true)) {
            return true;
        }

        foreach ($concedidos as $item) {
            if ($item === $permiso) {
                return true;
            }

            if (str_ends_with($item, '.*') && str_starts_with($permiso, substr($item, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * True si quien tiene $propios puede entregar a otro TODO lo que concede $ajenos (sin escalamiento).
     * Un permiso con comodin ('logistica.*') solo lo cubre quien tiene ese mismo comodin o '*'. Los
     * patrones con comodin inicial ('*.view') son inertes en esta plataforma y no cuentan.
     *
     * @param list<string> $propios
     * @param list<string> $ajenos
     */
    public static function cubre(array $propios, array $ajenos): bool
    {
        if (in_array('*', $propios, true)) {
            return true;
        }

        foreach ($ajenos as $permiso) {
            if ($permiso === '*') {
                return false;
            }

            if (str_starts_with($permiso, '*.')) {
                continue;
            }

            if (!self::concede($propios, $permiso)) {
                return false;
            }
        }

        return true;
    }
}
