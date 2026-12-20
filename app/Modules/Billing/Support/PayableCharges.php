<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;

/**
 * @internal W1 (PAY-02): lo que una unidad puede pagar por QR. Un abono cubre siempre los cargos más
 * antiguos (ApplyUnitCredit), así que se elige hasta cuál pagar y entran todos los anteriores, en ese
 * mismo orden. `total` es lo que suma hasta ese cargo.
 */
final class PayableCharges
{
    /**
     * @return list<array{id: int, concept: string, due_date: string, balance: int, total: int}>
     */
    public static function forUnit(int $unitId): array
    {
        $total = 0;
        $rows = [];

        $charges = Charge::query()
            ->where('unit_id', $unitId)
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
            ->orderBy('period')->orderBy('due_date')->orderBy('id')
            ->get();

        foreach ($charges as $charge) {
            $total += $charge->balance();
            $rows[] = [
                'id' => $charge->id,
                'concept' => $charge->concept,
                'due_date' => $charge->due_date->toDateString(),
                'balance' => $charge->balance(),
                'total' => $total,
            ];
        }

        return $rows;
    }
}
