<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Policies;

use App\Models\User;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use App\Shared\Tenancy\TenantContext;

/**
 * RS2: la administración reserva y cancela; el directorio mira. RS4: el residente con vivienda vigente
 * pide para ella y cancela lo que pidió; la administración aprueba o rechaza los pedidos.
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

    /** "Mis reservas": pedir para una vivienda propia y ver las de sus viviendas. */
    public function request(User $user): bool
    {
        return app(TenantContext::class)->has() && $this->allows($user, Permission::ReservationsRequest)
            && app(ListResidentUnits::class)->handle($user->id) !== [];
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $this->allows($user, Permission::ReservationsManage, $reservation);
    }

    /** La que pidió él, mientras siga viviendo ahí. */
    public function cancelOwn(User $user, Reservation $reservation): bool
    {
        return ! $reservation->by_administration && $reservation->requested_by === $user->id
            && $this->allows($user, Permission::ReservationsRequest, $reservation)
            && app(ListResidentUnits::class)->includes($user->id, $reservation->unit_id);
    }

    public function decide(User $user, Reservation $reservation): bool
    {
        return $this->allows($user, Permission::ReservationsManage, $reservation);
    }
}
