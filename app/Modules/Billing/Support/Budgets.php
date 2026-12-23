<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @internal PR1: los presupuestos del condominio activo. Se carga el del año anterior, el actual y el
 * siguiente (en el año del condominio). Rige el aprobado; la versión en curso es la abierta.
 */
final class Budgets
{
    public static function thisYear(): int
    {
        return CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->year;
    }

    /** @return list<int> del siguiente al anterior */
    public static function editableYears(): array
    {
        $year = self::thisYear();

        return [$year + 1, $year, $year - 1];
    }

    public static function assertYear(int $year): void
    {
        if (! in_array($year, self::editableYears(), true)) {
            throw ValidationException::withMessages(['year' => __('Se carga el presupuesto del año pasado, de este o del próximo.')]);
        }
    }

    public static function approved(int $year): ?Budget
    {
        return Budget::query()->where('year', $year)->where('status', BudgetStatus::Approved)->with('lines')->first();
    }

    public static function open(int $year): ?Budget
    {
        return Budget::query()->where('year', $year)->open()->with('lines')->first();
    }
}
