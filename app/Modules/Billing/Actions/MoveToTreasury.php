<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\StatementMatches;
use App\Modules\Billing\Support\Treasuries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CJ1 (CAJ-01): la administración cambia la caja de un abono, egreso o reintegro mal asignado (lo
 * ya cargado quedó en la propuesta). Solo mientras su mes esté abierto; un egreso anulado no se mueve.
 */
final class MoveToTreasury
{
    public function handle(Payment|Expense|Refund $movement, int $treasuryId): Payment|Expense|Refund
    {
        $treasury = Treasuries::resolve($treasuryId, 'cash');
        $date = match (true) {
            $movement instanceof Payment => $movement->paid_on,
            $movement instanceof Expense => $movement->spent_on,
            $movement instanceof Refund => $movement->refunded_on,
        };

        if ($movement instanceof Expense && $movement->voided_at !== null) {
            throw ValidationException::withMessages(['treasury_id' => __('Un egreso anulado no se cambia de caja.')]);
        }

        if (MonthlyReports::for(CarbonImmutable::parse($date->toDateString()))?->status->isLocked() === true) {
            throw ValidationException::withMessages(['treasury_id' => __('La rendición de :month ya está cerrada: no se cambia la caja.', ['month' => $date->translatedFormat('F \d\e Y')])]);
        }

        return DB::transaction(function () use ($movement, $treasury): Payment|Expense|Refund {
            // CO2: en otra caja, ya no explica la línea del extracto de la anterior.
            if ($movement->treasury_id !== $treasury->id) {
                StatementMatches::release(match (true) {
                    $movement instanceof Payment => 'payment',
                    $movement instanceof Expense => 'expense',
                    default => 'refund',
                }, $movement->id, 'treasury_id');
            }

            $movement->forceFill(['treasury_id' => $treasury->id])->save();

            return $movement;
        });
    }
}
