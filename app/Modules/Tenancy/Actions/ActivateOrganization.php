<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;

/**
 * TEN-01: reactiva una administradora suspendida. Activar una ya activa no cambia nada.
 */
final class ActivateOrganization
{
    public function handle(Organization $organization): Organization
    {
        if ($organization->status !== OrganizationStatus::Active) {
            $organization->status = OrganizationStatus::Active;
            $organization->save();
        }

        return $organization;
    }
}
