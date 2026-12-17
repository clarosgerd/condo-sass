<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use Carbon\CarbonImmutable;

/**
 * @internal H1 (BIL-11): la deuda de cada vivienda a una fecha.
 *
 * - Deuda total: lo que falta cobrar de sus cargos abiertos, vencidos o no.
 * - Vencido: lo de los cargos cuyo vencimiento ya pasó.
 * - Meses en mora: cuántos períodos tienen algo vencido (dos cuentas del mismo mes son un mes).
 *
 * Los anulados y los pagados no cuentan. El estado (EN MORA o VIGENTE) lo da la tolerancia.
 */
final class DebtStatus
{
    /**
     * @return array<int, array{debt: int, overdue: int, months: int, oldest_period: string|null}> por vivienda, solo las que deben
     */
    public static function perUnit(CarbonImmutable $today, ?int $accountId = null): array
    {
        $day = $today->toDateString();

        $rows = Charge::query()
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->groupBy('unit_id')
            ->select('unit_id')
            ->selectRaw('sum(amount - paid_amount)::bigint as debt')
            ->selectRaw('coalesce(sum(amount - paid_amount) filter (where due_date < ?), 0)::bigint as overdue', [$day])
            ->selectRaw('count(distinct period) filter (where due_date < ?)::int as months', [$day])
            ->selectRaw('min(period) filter (where due_date < ?) as oldest_period', [$day])
            ->toBase()
            ->get();

        $debts = [];

        foreach ($rows as $row) {
            $debts[(int) $row->unit_id] = [
                'debt' => (int) $row->debt,
                'overdue' => (int) $row->overdue,
                'months' => (int) $row->months,
                'oldest_period' => $row->oldest_period === null ? null : substr((string) $row->oldest_period, 0, 7),
            ];
        }

        return $debts;
    }

    public static function inArrears(int $months, int $toleranceMonths): bool
    {
        return $months > $toleranceMonths;
    }
}
