<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1 (PRE-02): la administración manda el presupuesto al directorio. Desde ahí no se cambia hasta
 * que lo aprueben u observen. Vacío no se manda.
 */
final class SubmitBudget
{
    public function handle(Budget $budget, ?int $submittedBy = null): Budget
    {
        return DB::transaction(function () use ($budget, $submittedBy): Budget {
            $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);

            if (! $budget->status->isEditable()) {
                throw ValidationException::withMessages(['budget' => __('Solo se manda un presupuesto en borrador u observado.')]);
            }

            if (! $budget->lines()->exists()) {
                throw ValidationException::withMessages(['budget' => __('Cargá al menos una cuenta antes de mandarlo.')]);
            }

            $budget->forceFill(['status' => BudgetStatus::Submitted, 'submitted_at' => now(), 'submitted_by' => $submittedBy])->save();

            return $budget;
        });
    }
}
