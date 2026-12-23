<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1 (PRE-02): para cambiar un presupuesto aprobado se abre una versión nueva en borrador, con las
 * mismas líneas. El aprobado sigue rigiendo hasta que el directorio apruebe la nueva.
 */
final class ReformulateBudget
{
    public function handle(Budget $approved): Budget
    {
        return DB::transaction(function () use ($approved): Budget {
            $approved = Budget::query()->lockForUpdate()->findOrFail($approved->id);

            if ($approved->status !== BudgetStatus::Approved) {
                throw ValidationException::withMessages(['budget' => __('Solo se reformula el presupuesto aprobado.')]);
            }

            if (Budget::query()->where('year', $approved->year)->open()->exists()) {
                throw ValidationException::withMessages(['budget' => __('Ya hay una versión en curso de :year.', ['year' => $approved->year])]);
            }

            $budget = Budget::query()->create([
                'year' => $approved->year,
                'version' => (int) Budget::query()->where('year', $approved->year)->max('version') + 1,
                'status' => BudgetStatus::Draft,
                'notes' => $approved->notes,
            ]);
            $budget->lines()->createMany($approved->lines()->get(['account_id', 'month', 'amount'])
                ->map(fn ($line): array => ['account_id' => $line->account_id, 'month' => $line->month, 'amount' => $line->amount])->all());

            return $budget;
        });
    }
}
