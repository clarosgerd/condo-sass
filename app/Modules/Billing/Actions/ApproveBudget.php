<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1 (PRE-02): el directorio aprueba el presupuesto enviado. Si era una reformulación, la versión
 * aprobada anterior queda reemplazada: rige la nueva.
 */
final class ApproveBudget
{
    public function handle(Budget $budget, ?int $approvedBy = null): Budget
    {
        return DB::transaction(function () use ($budget, $approvedBy): Budget {
            $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);

            if ($budget->status !== BudgetStatus::Submitted) {
                throw ValidationException::withMessages(['budget' => __('Solo se aprueba un presupuesto que espera aprobación.')]);
            }

            Budget::query()->where('year', $budget->year)->where('status', BudgetStatus::Approved)
                ->update(['status' => BudgetStatus::Superseded, 'superseded_at' => now()]);
            $budget->forceFill(['status' => BudgetStatus::Approved, 'approved_at' => now(), 'approved_by' => $approvedBy])->save();

            return $budget;
        });
    }
}
