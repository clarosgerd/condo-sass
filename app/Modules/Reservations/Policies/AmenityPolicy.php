<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Policies;

use App\Models\User;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * RS1: las áreas las administra quien tiene reservations.manage. El directorio las mira. La foto la ven
 * también quienes reservan (RS4).
 */
final class AmenityPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ReservationsManage) || $this->allows($user, Permission::ReservationsView);
    }

    public function view(User $user, Amenity $amenity): bool
    {
        return $this->allows($user, Permission::ReservationsManage, $amenity)
            || $this->allows($user, Permission::ReservationsView, $amenity)
            || $this->allows($user, Permission::ReservationsRequest, $amenity);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ReservationsManage);
    }

    public function update(User $user, Amenity $amenity): bool
    {
        return $this->allows($user, Permission::ReservationsManage, $amenity);
    }
}
