<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\UnitResident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D3: el usuario y sus condominios (con roles y viviendas), para que la app elija en cuál entrar
 * y mande su id en `X-Condominium-Id`.
 *
 * @mixin User
 */
final class MeResource extends JsonResource
{
    /**
     * @param  list<array{condominium: array{id: int, name: string, organization: string, country: string, currency: string, timezone: string, unit_label: string, city: string|null}, roles: list<CondominiumRole>, units: list<UnitResident>}>  $memberships
     */
    public function __construct(User $user, private readonly array $memberships)
    {
        parent::__construct($user);
    }

    /**
     * @return array{
     *     id: int, name: string, email: string, email_verified: bool,
     *     memberships: list<array{
     *         condominium: array{id: int, name: string, organization: string, country: string, currency: string, timezone: string, unit_label: string, city: string|null},
     *         roles: list<array{value: string, label: string}>,
     *         units: list<array{id: int, code: string, relation: string, relation_label: string, is_primary: bool, is_billing_contact: bool}>,
     *     }>,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            ...(new UserResource($user))->toArray($request),
            // Para Scramble (D6): no deduce tipos a través de array_map.
            /** @var list<array{condominium: array{id: int, name: string, organization: string, country: string, currency: string, timezone: string, unit_label: string, city: string|null}, roles: list<array{value: string, label: string}>, units: list<array{id: int, code: string, relation: string, relation_label: string, is_primary: bool, is_billing_contact: bool}>}> */
            'memberships' => array_map(fn (array $membership) => [
                'condominium' => $membership['condominium'],
                'roles' => array_map(fn (CondominiumRole $role) => ['value' => $role->value, 'label' => $role->label()], $membership['roles']),
                'units' => array_map(fn (UnitResident $resident) => [
                    'id' => $resident->unit->id,
                    'code' => $resident->unit->code,
                    'relation' => $resident->relation->value,
                    'relation_label' => $resident->relation->label(),
                    'is_primary' => $resident->is_primary,
                    'is_billing_contact' => $resident->is_billing_contact,
                ], $membership['units']),
            ], $this->memberships),
        ];
    }
}
