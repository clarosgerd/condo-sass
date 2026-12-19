<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;

/**
 * TEN-01: suspende una administradora. Sus usuarios dejan de entrar a sus condominios (lo aplica el
 * middleware del condominio activo, tarea B3). Suspender una ya suspendida no cambia nada.
 */
final class SuspendOrganization
{
    public function handle(Organization $organization): Organization
    {
        if ($organization->status !== OrganizationStatus::Suspended) {
            $organization->status = OrganizationStatus::Suspended;
            $organization->save();
        }

        return $organization;
    }
}
