<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\StatementMatches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * EG1 (EGR-03): anula un egreso. No se borra: queda a la vista como anulado, con fecha, quién y
 * motivo, y deja de contar en los totales. El comprobante se conserva.
 */
final class VoidExpense
{
    public function handle(Expense $expense, string $reason, ?int $voidedBy = null): Expense
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Indicá por qué se anula el egreso.')]);
        }

        return DB::transaction(function () use ($expense, $reason, $voidedBy): Expense {
            // Bloquea el egreso: dos anulaciones a la vez no pisan el motivo.
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($expense->isVoid()) {
                throw ValidationException::withMessages(['reason' => __('El egreso ya está anulado.')]);
            }

            // RE4: con la rendición del mes cerrada, sus números no cambian.
            MonthlyReports::assertOpen($expense->spent_on, 'reason');

            $expense->update([
                'voided_at' => CarbonImmutable::now(),
                'voided_by' => $voidedBy,
                'void_reason' => $reason,
            ]);
            // CO2: anulado, ya no explica la línea del extracto con que estaba cruzado.
            StatementMatches::release('expense', $expense->id);

            return $expense;
        });
    }
}
