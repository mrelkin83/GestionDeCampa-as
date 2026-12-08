<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;

/**
 * Usuario del sistema.
 *
 * Conserva el modelo de autorizacion anterior en sus tres niveles:
 * rol global (role_id), permisos granulares del rol (JSON con comodines) y
 * acceso por campana a traves de la pivote campana_user.
 */
final class User extends Model
{
    protected static string $table = 'users';

    protected static array $fillable = [
        'email',
        'password',
        'first_name',
        'last_name',
        'phone',
        'document_type',
        'document_number',
        'role_id',
        'avatar_url',
        'is_active',
        'email_verified_at',
        'last_login_at',
        'last_login_ip',
    ];

    /** La contrasena y el token de sesion nunca salen en una respuesta. */
    protected static array $hidden = [
        'password',
        'remember_token',
    ];

    protected static array $appends = [
        'full_name',
    ];

    protected static array $casts = [
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    protected static bool $softDeletes = true;

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function campanas(): BelongsToMany
    {
        return $this->belongsToMany(Campana::class, 'campana_user', 'user_id', 'campana_id');
    }

    // -----------------------------------------------------------------
    // Atributos calculados
    // -----------------------------------------------------------------

    public function getFullNameAttribute(): string
    {
        return trim(
            (string) $this->getAttribute('first_name') . ' ' . (string) $this->getAttribute('last_name')
        );
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    public function hasRole(string $roleName): bool
    {
        $role = $this->role;

        return $role instanceof Role && $role->getAttribute('name') === $roleName;
    }

    /**
     * Comprueba un permiso granular.
     *
     * Admite '*' (todo) y comodin por modulo ('donaciones.*'), que es como
     * estan declarados los permisos de admin_campana en la base de datos.
     */
    public function hasPermission(string $permission): bool
    {
        $role = $this->role;

        if (!$role instanceof Role) {
            return false;
        }

        $granted = $role->permissionList();

        if (in_array('*', $granted, true)) {
            return true;
        }

        foreach ($granted as $item) {
            if ($item === $permission) {
                return true;
            }

            // 'donaciones.*' concede 'donaciones.confirmar'.
            if (str_ends_with($item, '.*') && str_starts_with($permission, substr($item, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * True si el usuario es solo un testigo: ningun permiso fuera de los de
     * la aplicacion del dia D (diad.actas.create / diad.actas.view). Un
     * usuario asi no entra al panel administrativo; se le lleva a /testigos.
     */
    public function esSoloTestigo(): bool
    {
        $role = $this->role;

        if (!$role instanceof Role) {
            return false;
        }

        if ($role->getAttribute('name') === 'testigo') {
            return true;
        }

        $permisos = $role->permissionList();

        if ($permisos === []) {
            return false;
        }

        return array_diff($permisos, ['diad.actas.create', 'diad.actas.view']) === [];
    }

    /**
     * Acceso a una campana concreta. Es la barrera multi-campana: solo un
     * vinculo ACTIVO en campana_user concede acceso, y super_admin pasa
     * siempre.
     */
    public function hasAccessToCampana(int $campanaId): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }

        return $this->campanas()
            ->wherePivot('is_active', true)
            ->where('campanas.id', '=', $campanaId)
            ->exists();
    }

    /**
     * IDs de las campanas activas del usuario.
     *
     * @return list<int>
     */
    public function campanaIds(): array
    {
        $ids = $this->campanas()
            ->wherePivot('is_active', true)
            ->pluck('campanas.id');

        return array_values(array_map('intval', $ids));
    }
}
