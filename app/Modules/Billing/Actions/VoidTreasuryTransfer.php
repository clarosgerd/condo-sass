<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\StatementMatches;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CJ1 (CAJ-03): se anula un traspaso con motivo, mientras su mes esté abierto. Queda en la lista,
 * tachado, y deja de mover los saldos.
 */
final class VoidTreasuryTransfer
{
    public function handle(TreasuryTransfer $transfer, string $reason, ?int $voidedBy = null): TreasuryTransfer
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá por qué se anula.')]);
        }

        return DB::transaction(function () use ($transfer, $reason, $voidedBy): TreasuryTransfer {
            $transfer = TreasuryTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('Ese traspaso ya está anulado.')]);
            }

            MonthlyReports::assertOpen($transfer->transferred_on, 'reason');
            $transfer->forceFill(['voided_at' => now(), 'voided_by' => $voidedBy, 'void_reason' => mb_substr($reason, 0, 255)])->save();
            // CO2: anulado, ya no explica las líneas de los extractos con que estaba cruzado.
            StatementMatches::release('transfer', $transfer->id);

            return $transfer;
        });
    }
}
