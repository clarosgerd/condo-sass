<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\SubscriptionNotices;
use Illuminate\Validation\ValidationException;

/**
 * TEN-01: reactiva una administradora suspendida. Activar una ya activa no cambia nada.
 *
 * X4: a una que se registró sola le da el alta y le avisa a quien responde por ella. Una solicitud
 * rechazada no se activa.
 */
final class ActivateOrganization
{
    public function __construct(private readonly SubscriptionNotices $notices) {}

    public function handle(Organization $organization): Organization
    {
        if ($organization->status === OrganizationStatus::Rejected) {
            throw ValidationException::withMessages(['status' => __('Una solicitud rechazada no se puede activar.')]);
        }

        if ($organization->status !== OrganizationStatus::Active) {
            $wasPending = $organization->status === OrganizationStatus::Pending;
            $organization->status = OrganizationStatus::Active;
            $organization->save();

            if ($wasPending) {
                $this->notices->approved($organization);
            }
        }

        return $organization;
    }
}
