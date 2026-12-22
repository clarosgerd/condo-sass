<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use Carbon\CarbonImmutable;

/**
 * EG2: en el panel, los gastos fijos del mes que todavía no se cargaron. Sin gastos fijos activos no
 * se muestra.
 *
 * @internal
 */
final class FixedExpenseIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function handle(): array
    {
        if (! ExpenseTemplate::query()->where('is_active', true)->exists()) {
            return [];
        }

        $month = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfMonth();
        $pending = FixedExpenses::pending($month);

        return [new Indicator('fixed_expenses_pending', 'pending', __('Gastos fijos sin cargar'), $pending, 'count', null,
            route('condominium.billing.fixed-expenses.load', ['period' => $month->format('Y-m')]),
            $pending > 0 ? 'warning' : 'good', order: 95)];
    }
}
