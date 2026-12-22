<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RE1 (REP-01): la cobranza del condominio activo para el panel.
 *
 * - Cobrado en el mes: los abonos del mes menos los reintegros del mes.
 * - Cobranza del mes: de lo emitido para el mes (cargos del período, sin anular), cuánto está cobrado.
 *   Sin las garantías de reservas: son plata en custodia, no expensas.
 * - Deuda vencida: lo que falta pagar de los cargos ya vencidos (la misma regla que `HasOverdueDebt`),
 *   y cuántas viviendas la tienen.
 */
final class BillingIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function handle(): array
    {
        $place = $this->condominium->handle();
        $month = $place['current_month'];
        $today = CarbonImmutable::now($place['timezone'])->toDateString();
        $range = [$month->toDateString(), $month->endOfMonth()->toDateString()];

        $payments = Payment::query()->whereBetween('paid_on', $range);
        $collected = (int) (clone $payments)->sum('amount') - (int) Refund::query()->whereBetween('refunded_on', $range)->sum('amount');
        $count = (clone $payments)->count();

        $issued = Charge::query()->where('period', $month->toDateString())->where('status', '<>', ChargeStatus::Void)
            ->whereHas('account', fn ($account) => $account->where('type', '<>', AccountType::Custody))
            ->selectRaw('COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(paid_amount), 0) AS paid')
            ->toBase()->first();
        $issuedAmount = (int) ($issued->amount ?? 0);
        $issuedPaid = (int) ($issued->paid ?? 0);
        $rate = $issuedAmount === 0 ? null : (int) floor($issuedPaid * 100 / $issuedAmount);

        $overdue = Charge::query()->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])->where('due_date', '<', $today);
        $overdueAmount = (int) (clone $overdue)->sum(DB::raw('amount - paid_amount'));
        $overdueUnits = (clone $overdue)->distinct()->count('unit_id');

        $money = fn (int $amount): string => Money::format($amount, $place['currency']);

        return [
            new Indicator('collected_month', 'money', __('Cobrado este mes'), $collected, 'money',
                trans_choice('{0} Sin abonos todavía|{1} 1 abono|[2,*] :count abonos', $count, ['count' => $count]),
                route('condominium.billing.payments.index'), order: 10),
            new Indicator('collection_rate', 'money', __('Cobranza del mes'), $rate, 'percent',
                $rate === null ? __('Todavía no hay cargos de este mes') : __(':paid de :issued', ['paid' => $money($issuedPaid), 'issued' => $money($issuedAmount)]),
                route('condominium.billing.charges.summary', ['year' => $month->year, 'month' => $month->month]),
                $rate === null ? 'neutral' : ($rate >= 80 ? 'good' : 'warning'), order: 20),
            new Indicator('overdue_amount', 'money', __('Deuda vencida'), $overdueAmount, 'money',
                trans_choice('{0} Ninguna vivienda debe|{1} 1 vivienda|[2,*] :count viviendas', $overdueUnits, ['count' => $overdueUnits]),
                route('condominium.billing.debts.index'), $overdueAmount > 0 ? 'danger' : 'good', order: 30),
        ];
    }
}
