<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1 (PRE-02): el directorio devuelve el presupuesto con un motivo. Vuelve a la administración, que
 * lo corrige y lo manda de nuevo. Si era una reformulación, mientras tanto sigue rigiendo el aprobado.
 */
final class ObserveBudget
{
    public function handle(Budget $budget, string $reason, ?int $observedBy = null): Budget
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá qué hay que revisar.')]);
        }

        return DB::transaction(function () use ($budget, $reason, $observedBy): Budget {
            $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);

            if ($budget->status !== BudgetStatus::Submitted) {
                throw ValidationException::withMessages(['reason' => __('Solo se observa un presupuesto que espera aprobación.')]);
            }

            $budget->forceFill(['status' => BudgetStatus::Observed, 'observation' => $reason, 'observed_at' => now(), 'observed_by' => $observedBy])->save();

            return $budget;
        });
    }
}
