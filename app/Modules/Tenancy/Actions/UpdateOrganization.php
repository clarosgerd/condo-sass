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
     * @param  array{name: string, country: string, plan?: string|null, contact_email?: string|null}  $data
     */
    public function handle(Organization $organization, array $data): Organization
    {
        $organization->fill([
            'name' => trim($data['name']),
            'country' => strtoupper($data['country']),
            'plan' => $data['plan'] ?? null,
            'contact_email' => isset($data['contact_email']) ? mb_strtolower(trim($data['contact_email'])) : null,
        ])->save();

        return $organization;
    }
}
