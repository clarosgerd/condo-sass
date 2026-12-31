<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;

/**
 * D3: los condominios a los que el usuario puede entrar, con sus roles y sus viviendas en cada
 * uno. Lo usa `GET /api/v1/me` para que la app deje elegir el condominio.
 */
final class DescribeMemberships
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return list<array{condominium: array{id: int, name: string, organization: string, country: string, currency: string, timezone: string, unit_label: string, city: string|null}, roles: list<CondominiumRole>, units: list<UnitResident>}>
     */
    public function handle(User $user): array
    {
        $memberships = Membership::query()->usable()
            ->where('memberships.user_id', $user->id)
            ->with('condominium.organization')
            ->get();

        $result = [];

        foreach ($memberships as $membership) {
            $condominium = $membership->condominium;

            $result[] = $this->tenant->run($condominium->id, function () use ($user, $condominium): array {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                $roles = array_values($user->roles()->pluck('name')
                    ->map(fn (string $name) => CondominiumRole::tryFrom($name))
                    ->filter()
                    ->all());
                $user->unsetRelation('roles')->unsetRelation('permissions');

                return [
                    'condominium' => [
                        'id' => $condominium->id,
                        'name' => $condominium->name,
                        'organization' => $condominium->organization->name,
                        'country' => $condominium->country,
                        'currency' => $condominium->currency,
                        'timezone' => $condominium->timezone,
                        'unit_label' => $condominium->unit_label,
                        'city' => $condominium->city,
                    ],
                    'roles' => $roles,
                    'units' => array_values(UnitResident::query()->with('unit')->where('user_id', $user->id)->orderBy('id')->get()->all()),
                ];
            });
        }

        return $result;
    }
}
