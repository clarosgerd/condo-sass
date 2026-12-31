<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Authorization;

use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Helper de autorización por rol (B6): ¿el usuario tiene este permiso en el condominio activo?
 *
 * - Sin condominio activo, niega.
 * - Si se pasa un modelo con condominium_id, niega si es de otro condominio (defensa extra al scope).
 * - spatie guarda los roles cargados en el modelo User: si el mismo objeto se consulta en otro
 *   condominio (jobs o comandos que recorren varios), los vuelve a cargar.
 */
final class TenantAuthorization
{
    /** @var WeakMap<User, int> */
    private WeakMap $loadedFor;

    public function __construct(private readonly TenantContext $tenant)
    {
        $this->loadedFor = new WeakMap;
    }

    public function allows(User $user, Permission $permission, ?Model $model = null): bool
    {
        $condominiumId = $this->tenant->id();

        if ($condominiumId === null || ! $this->belongsToActive($model, $condominiumId)) {
            return false;
        }

        $this->freshRolesFor($user, $condominiumId);

        return $user->checkPermissionTo($permission->value);
    }

    /**
     * Permisos del usuario en el condominio activo (para la interfaz). Vacío sin condominio activo.
     *
     * @return list<string>
     */
    public function permissionsOf(User $user): array
    {
        $condominiumId = $this->tenant->id();

        if ($condominiumId === null) {
            return [];
        }

        $this->freshRolesFor($user, $condominiumId);

        /** @var list<string> */
        return $user->getAllPermissions()->pluck('name')->sort()->values()->all();
    }

    /**
     * Roles del usuario en el condominio activo (GU1: qué guía ve). Vacío sin condominio activo.
     *
     * @return list<CondominiumRole>
     */
    public function rolesOf(User $user): array
    {
        $condominiumId = $this->tenant->id();

        if ($condominiumId === null) {
            return [];
        }

        $this->freshRolesFor($user, $condominiumId);

        return array_values(array_filter(array_map(
            fn (string $name) => CondominiumRole::tryFrom($name),
            $user->getRoleNames()->all(),
        )));
    }

    private function belongsToActive(?Model $model, int $condominiumId): bool
    {
        if ($model === null || ! array_key_exists('condominium_id', $model->getAttributes())) {
            return true;
        }

        return (int) $model->getAttribute('condominium_id') === $condominiumId;
    }

    private function freshRolesFor(User $user, int $condominiumId): void
    {
        if (($this->loadedFor[$user] ?? null) !== $condominiumId) {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $this->loadedFor[$user] = $condominiumId;
        }
    }
}
