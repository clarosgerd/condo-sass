<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Budget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1: descarta la versión en curso (en borrador u observada), con sus líneas. Si era una
 * reformulación, sigue rigiendo el aprobado.
 */
final class DiscardBudget
{
    public function handle(Budget $budget): void
    {
        DB::transaction(function () use ($budget): void {
            $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);

            if (! $budget->status->isEditable()) {
                throw ValidationException::withMessages(['budget' => __('Solo se descarta un presupuesto en borrador u observado.')]);
            }

            $budget->delete();
        });
    }
}
