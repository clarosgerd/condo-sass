<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @internal FO1: lo que necesitan los formularios y las reglas de los fondos: cuáles se pueden usar,
 * el saldo del condominio y el saldo libre.
 */
final class Funds
{
    /**
     * El saldo del condominio a una fecha, como lo cuenta la rendición: el saldo inicial de la primera
     * rendición más lo cobrado (sin la custodia, que no es del condominio) menos los reintegros y los
     * egresos, desde ese mes. No depende de que los meses estén cerrados.
     */
    public static function condominiumBalance(CarbonImmutable $date): int
    {
        $first = MonthlyReport::query()->orderBy('period')->first();
        $from = $first?->period->startOfMonth()->toDateString();
        $to = $date->toDateString();
        $range = fn (string $column) => fn ($query) => $query->where($column, '<=', $to)->when($from !== null, fn ($q) => $q->where($column, '>=', $from));

        $paid = (int) Payment::query()->where($range('paid_on'))->sum('amount');
        $custody = (int) PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->join('accounts', 'accounts.id', '=', 'charges.account_id')
            ->where('accounts.type', AccountType::Custody->value)
            ->where($range('payments.paid_on'))
            ->sum('payment_allocations.amount');
        $refunded = (int) Refund::query()->where($range('refunded_on'))->sum('amount');
        $spent = (int) Expense::query()->whereNull('voided_at')->where($range('spent_on'))->sum('amount');

        return ($first === null ? 0 : (int) $first->opening_balance) + $paid - $custody - $refunded - $spent;
    }

    /** Lo que se puede gastar sin tocar los fondos: el saldo del condominio menos el de los fondos. */
    public static function free(CarbonImmutable $date): int
    {
        return self::condominiumBalance($date) - array_sum(FundBalances::current($date));
    }

    /**
     * Los fondos que se pueden usar en un egreso nuevo, con su saldo de hoy.
     *
     * @return list<array{id: int, name: string, balance: int, starts_on: string}>
     */
    public static function forForms(CarbonImmutable $today): array
    {
        $balances = FundBalances::current($today);

        return array_values(Fund::query()->where('is_active', true)->where('starts_on', '<=', $today->toDateString())->orderBy('name')->get()
            ->map(fn (Fund $fund): array => ['id' => $fund->id, 'name' => $fund->name, 'balance' => $balances[$fund->id] ?? 0, 'starts_on' => $fund->starts_on->toDateString()])
            ->all());
    }

    /**
     * Un fondo activo, ya arrancado a esa fecha, bloqueado hasta el final de la transacción para que
     * dos egresos a la vez no lo dejen en negativo.
     */
    public static function lockForSpending(int $id, CarbonImmutable $on, string $field): Fund
    {
        $fund = Fund::query()->whereKey($id)->lockForUpdate()->first();

        if ($fund === null || ! $fund->is_active) {
            throw ValidationException::withMessages([$field => __('Elegí un fondo activo.')]);
        }

        if ($on->lessThan($fund->starts_on)) {
            throw ValidationException::withMessages([$field => __('El fondo «:name» arranca el :date.', ['name' => $fund->name, 'date' => $fund->starts_on->format('d/m/Y')])]);
        }

        return $fund;
    }

    /** Que el fondo tenga, hoy, al menos ese monto; si no, el error dice cuánto tiene. */
    public static function assertCovers(Fund $fund, int $amount, CarbonImmutable $today, string $field): void
    {
        $balance = FundBalances::current($today)[$fund->id] ?? 0;

        if ($amount > $balance) {
            throw ValidationException::withMessages([$field => __('El fondo «:name» tiene :balance: no alcanza.', ['name' => $fund->name, 'balance' => Money::format(max(0, $balance), app(DescribeActiveCondominium::class)->handle()['currency'])])]);
        }
    }
}
