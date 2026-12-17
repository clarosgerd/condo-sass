<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Exceptions\LedgerEntryNotReversible;
use App\Modules\Billing\Models\LedgerEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * F1: anula un asiento con un contra-asiento: misma vivienda, cuenta, monto y origen, en el sentido
 * contrario, con reversal_of apuntando al original. El original no se toca.
 *
 * Un asiento se anula una sola vez (reversal_of es único: si dos pedidos llegan a la vez, el segundo
 * falla igual) y un contra-asiento no se anula: para rehacer la operación se asienta de nuevo.
 */
final class ReverseLedgerEntry
{
    public function handle(LedgerEntry $entry, ?string $description = null, ?CarbonImmutable $occurredAt = null): LedgerEntry
    {
        if ($entry->reversal_of !== null) {
            throw LedgerEntryNotReversible::isReversal();
        }

        try {
            return DB::transaction(function () use ($entry, $description, $occurredAt): LedgerEntry {
                if ($entry->reversal()->exists()) {
                    throw LedgerEntryNotReversible::alreadyReversed();
                }

                return LedgerEntry::query()->create([
                    'unit_id' => $entry->unit_id,
                    'account_id' => $entry->account_id,
                    'direction' => $entry->direction->opposite(),
                    'amount' => $entry->amount,
                    'source_type' => $entry->source_type,
                    'source_id' => $entry->source_id,
                    'reversal_of' => $entry->id,
                    'description' => $description,
                    'occurred_at' => $occurredAt ?? CarbonImmutable::now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw LedgerEntryNotReversible::alreadyReversed();
        }
    }
}
