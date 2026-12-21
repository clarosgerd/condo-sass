<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Policies;

use App\Models\User;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * RS2: la administración reserva y cancela; el directorio mira. Los pedidos de los residentes llegan en
 * RS4.
 */
final class ReservationPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ReservationsManage) || $this->allows($user, Permission::ReservationsView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ReservationsManage);
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $this->allows($user, Permission::ReservationsManage, $reservation);
    }
}
