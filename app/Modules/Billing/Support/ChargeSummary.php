<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * @internal F5 (BIL-06): resumen de cargos por período y cuenta.
 *
 * Primero se suma por vivienda (una vivienda puede tener más de un cargo en el mismo período y
 * cuenta: el periódico y uno individual) y después por período y cuenta. Una vivienda está al día
 * si cubrió todo lo de ese período y cuenta. Los cargos anulados no cuentan.
 *
 * H3: la recuperación de mora es lo cobrado de esos cargos con abonos de después del vencimiento.
 * Un saldo a favor que ya estaba antes del vencimiento no es recuperación.
 */
final class ChargeSummary
{
    /**
     * Lo de cada vivienda por período y cuenta: cantidad de cargos, total, cobrado y recuperado.
     *
     * @return Builder<Charge>
     */
    public static function perUnit(?int $year = null, ?int $month = null, ?int $accountId = null): Builder
    {
        return Charge::query()
            ->leftJoinSub(self::recoveredPerCharge(), 'late', 'late.charge_id', '=', 'charges.id')
            ->where('charges.status', '!=', ChargeStatus::Void)
            ->when($year !== null, fn (Builder $query) => $query->whereRaw('extract(year from charges.period) = ?', [$year]))
            ->when($month !== null, fn (Builder $query) => $query->whereRaw('extract(month from charges.period) = ?', [$month]))
            ->when($accountId !== null, fn (Builder $query) => $query->where('charges.account_id', $accountId))
            ->groupBy('charges.period', 'charges.account_id', 'charges.unit_id')
            ->select('charges.period', 'charges.account_id', 'charges.unit_id')
            ->selectRaw('count(*)::int as charges_count, sum(charges.amount)::bigint as total, sum(charges.paid_amount)::bigint as collected')
            ->selectRaw('coalesce(sum(late.recovered), 0)::bigint as recovered');
    }

    /**
     * Por cargo, lo que le asignaron abonos pagados después de su vencimiento. Va unida a cargos
     * del condominio activo, así que no ve otros condominios.
     */
    private static function recoveredPerCharge(): QueryBuilder
    {
        return DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('charges as c', 'c.id', '=', 'pa.charge_id')
            ->whereColumn('p.paid_on', '>', 'c.due_date')
            ->groupBy('pa.charge_id')
            ->select('pa.charge_id')
            ->selectRaw('sum(pa.amount) as recovered');
    }

    /**
     * Los totales de todo lo filtrado: lo mismo que sumar las filas del resumen, más cuántas
     * viviendas distintas tienen cargos y cuántas deben algo de esos períodos.
     *
     * @return array{units: int, units_unpaid: int, total: int, collected: int, balance: int, recovered: int}
     */
    public static function overall(?int $year = null, ?int $month = null, ?int $accountId = null): array
    {
        $row = DB::query()
            ->fromSub(self::perUnit($year, $month, $accountId), 'u')
            ->selectRaw('count(distinct u.unit_id)::int as units')
            ->selectRaw('count(distinct u.unit_id) filter (where u.collected < u.total)::int as units_unpaid')
            ->selectRaw('coalesce(sum(u.total), 0)::bigint as total, coalesce(sum(u.collected), 0)::bigint as collected')
            ->selectRaw('coalesce(sum(u.recovered), 0)::bigint as recovered')
            ->first();

        $total = (int) ($row->total ?? 0);
        $collected = (int) ($row->collected ?? 0);

        return [
            'units' => (int) ($row->units ?? 0),
            'units_unpaid' => (int) ($row->units_unpaid ?? 0),
            'total' => $total,
            'collected' => $collected,
            'balance' => $total - $collected,
            'recovered' => (int) ($row->recovered ?? 0),
        ];
    }

    /**
     * Una fila por período y cuenta, con las viviendas al día e impagas, el total y lo cobrado.
     */
    public static function query(?int $year = null, ?int $month = null, ?int $accountId = null): QueryBuilder
    {
        return DB::query()
            ->fromSub(self::perUnit($year, $month, $accountId), 'u')
            ->join('accounts', 'accounts.id', '=', 'u.account_id')
            ->groupBy('u.period', 'u.account_id', 'accounts.code', 'accounts.name')
            ->select('u.period', 'u.account_id', 'accounts.code as account_code', 'accounts.name as account_name')
            ->selectRaw('count(*) filter (where u.collected >= u.total)::int as units_up_to_date')
            ->selectRaw('count(*) filter (where u.collected < u.total)::int as units_unpaid')
            ->selectRaw('sum(u.total)::bigint as total, sum(u.collected)::bigint as collected')
            ->selectRaw('(sum(u.total) - sum(u.collected))::bigint as balance')
            ->selectRaw('sum(u.recovered)::bigint as recovered');
    }

    /**
     * Los totales de un período y cuenta (para el encabezado del detalle).
     *
     * @return array{units_up_to_date: int, units_unpaid: int, total: int, collected: int, balance: int, recovered: int}
     */
    public static function totals(int $accountId, CarbonImmutable $period): array
    {
        $row = self::query(accountId: $accountId)->where('u.period', $period->toDateString())->first();

        return [
            'units_up_to_date' => (int) ($row->units_up_to_date ?? 0),
            'units_unpaid' => (int) ($row->units_unpaid ?? 0),
            'total' => (int) ($row->total ?? 0),
            'collected' => (int) ($row->collected ?? 0),
            'balance' => (int) ($row->balance ?? 0),
            'recovered' => (int) ($row->recovered ?? 0),
        ];
    }

    /**
     * Años con cargos, del más reciente al más viejo (para el filtro).
     *
     * @return list<int>
     */
    public static function years(): array
    {
        return array_values(Charge::query()
            ->where('status', '!=', ChargeStatus::Void)
            ->selectRaw('distinct extract(year from period)::int as year')
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn (mixed $year): int => (int) $year)
            ->all());
    }
}
