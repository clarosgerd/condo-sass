<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;

/**
 * @internal PR1 (PRE-01): de dónde partir al cargar el presupuesto de un año, cuenta → doce montos:
 *
 * - previous: el presupuesto del año anterior (el aprobado; si no hay, la última versión).
 * - actual: lo real del año anterior, por caja, como el reporte de ingresos y egresos (RE3): lo que
 *   los abonos pagaron por cuenta y los egresos sin anular.
 * - rates: lo que emitirían las tarifas de cada cuenta de ingreso en cada mes, para todas las
 *   viviendas cobrables de hoy (sin contar si después se pagan).
 */
final class BudgetSuggestions
{
    public function __construct(private readonly ListBillableUnits $units) {}

    /**
     * @return array{previous: array<int, list<int>>, actual: array<int, list<int>>, rates: array<int, list<int>>}
     */
    public function for(int $year): array
    {
        return [
            'previous' => $this->previous($year - 1),
            'actual' => $this->actual($year - 1),
            'rates' => $this->rates($year),
        ];
    }

    /**
     * @return array<int, list<int>>
     */
    private function previous(int $year): array
    {
        $budget = Budgets::approved($year)
            ?? Budget::query()->where('year', $year)->orderByDesc('version')->with('lines')->first();

        return $budget?->amounts() ?? [];
    }

    /**
     * @return array<int, list<int>>
     */
    private function actual(int $year): array
    {
        $report = IncomeAndExpenses::year($year);
        $amounts = [];

        foreach ([...$report['income'], ...$report['expenses']] as $line) {
            if ($line['total'] > 0) {
                $amounts[$line['account_id']] = array_map(fn (int $value): int => max(0, $value), $line['values']);
            }
        }

        return $amounts;
    }

    /**
     * @return array<int, list<int>>
     */
    private function rates(int $year): array
    {
        $units = $this->units->handle();
        $amounts = [];

        foreach (Account::query()->where('type', AccountType::Income)->where('is_active', true)->orderBy('code')->get() as $account) {
            $months = [];

            foreach (range(1, 12) as $month) {
                $rate = RateSchedule::inEffect($account, CarbonImmutable::create($year, $month, 1) ?? CarbonImmutable::now());
                $months[] = $rate === null ? 0 : (int) array_sum(array_map(fn (array $row): int => $row['amount'] ?? 0, RateSchedule::rows($rate, $units)));
            }

            if (array_sum($months) > 0) {
                $amounts[$account->id] = $months;
            }
        }

        return $amounts;
    }
}
