<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;

/**
 * @internal G1: lo que una vivienda tiene a favor: lo abonado que todavía no cubrió ningún cargo.
 */
final class UnitCredit
{
    public static function forUnit(int $unitId): int
    {
        $paid = (int) Payment::query()->where('unit_id', $unitId)->sum('amount');
        $allocated = (int) PaymentAllocation::query()
            ->whereIn('payment_id', Payment::query()->where('unit_id', $unitId)->select('id'))
            ->sum('amount');

        return $paid - $allocated;
    }
}
