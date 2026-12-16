<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\UnitResident;

/**
 * Guarda un residente con sus marcas. Una vivienda tiene a lo sumo un residente principal y un
 * contacto de cobro: marcar uno desmarca al anterior (la base lo exige con índices parciales).
 *
 * @internal
 */
final class ResidentFlags
{
    public function apply(UnitResident $resident, bool $primary, bool $billingContact): void
    {
        $others = UnitResident::query()
            ->where('unit_id', $resident->unit_id)
            ->when($resident->exists, fn ($query) => $query->whereKeyNot($resident->getKey()));

        if ($primary) {
            (clone $others)->where('is_primary', true)->update(['is_primary' => false]);
        }

        if ($billingContact) {
            (clone $others)->where('is_billing_contact', true)->update(['is_billing_contact' => false]);
        }

        $resident->is_primary = $primary;
        $resident->is_billing_contact = $billingContact;
        $resident->save();
    }
}
