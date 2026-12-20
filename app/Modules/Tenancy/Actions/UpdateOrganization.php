<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;

/**
 * C1: el superadmin corrige los datos de una administradora. El estado se cambia con
 * SuspendOrganization / ActivateOrganization, no aquí.
 */
final class UpdateOrganization
{
    /**
     * @param  array{name: string, country: string, plan_id?: int|null, contact_email?: string|null}  $data
     */
    public function handle(Organization $organization, array $data): Organization
    {
        $organization->fill([
            'name' => trim($data['name']),
            'country' => strtoupper($data['country']),
            'plan_id' => $data['plan_id'] ?? null,
            'contact_email' => isset($data['contact_email']) ? mb_strtolower(trim($data['contact_email'])) : null,
        ]);

        // X6: el plan que pone el superadmin rige ya y reemplaza el cambio que había pedido.
        if ($organization->isDirty('plan_id')) {
            $organization->forceFill(['next_plan_id' => null, 'next_plan_from' => null]);
        }

        $organization->save();

        return $organization;
    }
}
