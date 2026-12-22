<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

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

    /**
     * Los totales del estado de deudas: viviendas, cuántas en mora, deuda y vencido. Cuenta solo las
     * viviendas que reciben cargos, como el listado.
     *
     * @param  array<int, array{debt: int, overdue: int, months: int, oldest_period: string|null}>  $debts
     * @param  list<int>  $unitIds
     * @return array{units: int, in_arrears: int, debt: int, overdue: int}
     */
    public static function totals(array $debts, array $unitIds, int $toleranceMonths): array
    {
        $totals = ['units' => count($unitIds), 'in_arrears' => 0, 'debt' => 0, 'overdue' => 0];

        foreach ($unitIds as $unitId) {
            $debt = $debts[$unitId] ?? null;

            if ($debt === null) {
                continue;
            }

            $totals['in_arrears'] += self::inArrears($debt['months'], $toleranceMonths) ? 1 : 0;
            $totals['debt'] += $debt['debt'];
            $totals['overdue'] += $debt['overdue'];
        }

        return $totals;
    }

    /**
     * H3 (BIL-13): la deuda de hoy por antigüedad, según los días desde el vencimiento de cada cargo.
     * La suma de los tramos es la deuda total del estado de deudas.
     *
     * @param  list<int>  $unitIds  viviendas que reciben cargos
     * @return list<array{key: string, label: string, amount: int, units: int}>
     */
    public static function aging(CarbonImmutable $today, array $unitIds, ?int $accountId = null): array
    {
        $rows = self::openCharges($unitIds, $accountId)
            ->selectRaw(self::BUCKET.' as bucket', self::bucketBindings($today))
            ->selectRaw('sum(amount - paid_amount)::bigint as amount, count(distinct unit_id)::int as units')
            ->groupByRaw('1')
            ->toBase()
            ->get()
            ->keyBy('bucket');

        $aging = [];

        foreach (self::bucketLabels() as $key => $label) {
            $row = $rows->get($key);
            $aging[] = [
                'key' => $key,
                'label' => $label,
                'amount' => (int) ($row->amount ?? 0),
                'units' => (int) ($row->units ?? 0),
            ];
        }

        return $aging;
    }

    /**
     * RE2 (REP-03): la misma antigüedad, vivienda por vivienda. Solo las que deben algo; la suma de
     * cada tramo es la del tramo en aging().
     *
     * @param  list<int>  $unitIds  viviendas que reciben cargos
     * @return array<int, array<string, int>> por vivienda: tramo => monto (todos los tramos, en orden)
     */
    public static function agingPerUnit(CarbonImmutable $today, array $unitIds, ?int $accountId = null): array
    {
        $rows = self::openCharges($unitIds, $accountId)
            ->select('unit_id')
            ->selectRaw(self::BUCKET.' as bucket', self::bucketBindings($today))
            ->selectRaw('sum(amount - paid_amount)::bigint as amount')
            ->groupBy('unit_id')
            ->groupByRaw('2')
            ->toBase()
            ->get();

        $empty = array_fill_keys(array_keys(self::bucketLabels()), 0);
        $units = [];

        foreach ($rows as $row) {
            $units[(int) $row->unit_id] ??= $empty;
            $units[(int) $row->unit_id][(string) $row->bucket] = (int) $row->amount;
        }

        return $units;
    }

    /**
     * Los tramos de antigüedad, en orden, con su nombre.
     *
     * @return array<string, string>
     */
    public static function bucketLabels(): array
    {
        return [
            'not_due' => __('Por vencer'),
            'd30' => __('1 a 30 días'),
            'd60' => __('31 a 60 días'),
            'd90' => __('61 a 90 días'),
            'd90_plus' => __('Más de 90 días'),
        ];
    }

    /** El tramo de un cargo según los días desde su vencimiento (cuatro veces la fecha de hoy). */
    private const string BUCKET = "case when due_date >= ?::date then 'not_due'
        when ?::date - due_date <= 30 then 'd30'
        when ?::date - due_date <= 60 then 'd60'
        when ?::date - due_date <= 90 then 'd90'
        else 'd90_plus' end";

    /** @return list<string> */
    private static function bucketBindings(CarbonImmutable $today): array
    {
        return array_fill(0, 4, $today->toDateString());
    }

    /**
     * @param  list<int>  $unitIds
     * @return Builder<Charge>
     */
    private static function openCharges(array $unitIds, ?int $accountId): Builder
    {
        return Charge::query()
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
            ->whereIn('unit_id', $unitIds)
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId));
    }

    public static function inArrears(int $months, int $toleranceMonths): bool
    {
        return $months > $toleranceMonths;
    }
}
