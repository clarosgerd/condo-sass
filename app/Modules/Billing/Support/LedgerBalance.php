<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\LedgerEntry;

/**
 * @internal F1: saldo de una vivienda según el libro, en centavos: débitos menos créditos. Positivo
 * si debe, negativo si tiene saldo a favor. Los contra-asientos se compensan solos con su original.
 */
final class LedgerBalance
{
    public static function forUnit(int $unitId, ?int $accountId = null): int
    {
        $sum = LedgerEntry::query()
            ->where('unit_id', $unitId)
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE -amount END), 0) AS balance")
            ->value('balance');

        return (int) $sum;
    }
}
