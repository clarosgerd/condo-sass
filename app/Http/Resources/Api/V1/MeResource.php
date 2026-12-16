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
 */
final class MeResource extends JsonResource
{
    /**
     * @param  list<array{condominium: array<string, mixed>, roles: list<CondominiumRole>, units: list<UnitResident>}>  $memberships
     */
    public function __construct(User $user, private readonly array $memberships)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            ...(new UserResource($user))->toArray($request),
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
