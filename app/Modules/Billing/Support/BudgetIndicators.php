<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use App\Shared\Dashboard\Indicator;
use Illuminate\Support\Facades\Gate;

/**
 * PR1: en el panel, el presupuesto que espera a cada uno. Directorio: el enviado, para aprobar.
 * Administración: el observado, para corregir.
 *
 * @internal
 */
final class BudgetIndicators
{
    /** @return list<Indicator> */
    public function handle(): array
    {
        $indicators = [];

        if (Gate::allows('billing.approve')) {
            $waiting = Budget::query()->where('status', BudgetStatus::Submitted)->orderBy('year')->pluck('year');

            if ($waiting->isNotEmpty()) {
                $indicators[] = new Indicator('budget_to_approve', 'pending', __('Presupuesto para aprobar'), $waiting->count(), 'count',
                    __('De :years', ['years' => $waiting->join(', ', ' y ')]), route('condominium.billing.budgets.show', (int) $waiting->first()), 'warning', order: 95);
            }
        }

        if (Gate::allows('create', Budget::class)) {
            $observed = Budget::query()->where('status', BudgetStatus::Observed)->orderBy('year')->pluck('year');

            if ($observed->isNotEmpty()) {
                $indicators[] = new Indicator('budget_observed', 'pending', __('Presupuesto observado'), $observed->count(), 'count',
                    __('De :years: el directorio pidió cambios', ['years' => $observed->join(', ', ' y ')]), route('condominium.billing.budgets.show', (int) $observed->first()), 'warning', order: 95);
            }
        }

        return $indicators;
    }
}
