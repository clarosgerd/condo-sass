<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * @internal RE2 (REP-04): la cobranza de un mes, de dos maneras que no se suman entre sí.
 *
 * - Por cuenta: los cargos del período (emitido, cobrado de esos cargos, pendiente y %), de
 *   ChargeSummary, como el resumen de cargos. Las cuentas de custodia (garantías) van aparte: no
 *   son ingreso del condominio, y el % del panel tampoco las cuenta.
 * - Por medio de pago: los abonos recibidos en el mes menos los reintegros del mes, como "Cobrado
 *   este mes" del panel. Un abono de diciembre puede pagar un cargo de octubre.
 */
final class MonthlyCollection
{
    /**
     * El mes pedido (`period=2026-12`), o el mes en curso del condominio.
     */
    public static function month(Request $request): CarbonImmutable
    {
        $period = $request->query('period');
        $month = is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $period)
            : null;

        return $month instanceof CarbonImmutable ? $month : app(DescribeActiveCondominium::class)->handle()['current_month'];
    }

    /**
     * Una fila por cuenta con cargos en el período.
     *
     * @return list<array{account_id: int, account: string, custody: bool, units: int, units_unpaid: int, issued: int, collected: int, pending: int, rate: int|null}>
     */
    public static function byAccount(CarbonImmutable $month): array
    {
        $rows = ChargeSummary::query($month->year, $month->month)->orderBy('accounts.code')->get();
        $custody = Account::query()->where('type', AccountType::Custody)->pluck('id')->all();

        return array_values($rows->map(function (object $row) use ($custody): array {
            $data = (array) $row;
            $issued = (int) $data['total'];
            $collected = (int) $data['collected'];

            return [
                'account_id' => (int) $data['account_id'],
                'account' => $data['account_code'].' · '.$data['account_name'],
                'custody' => in_array((int) $data['account_id'], $custody, true),
                'units' => (int) $data['units_up_to_date'] + (int) $data['units_unpaid'],
                'units_unpaid' => (int) $data['units_unpaid'],
                'issued' => $issued,
                'collected' => $collected,
                'pending' => $issued - $collected,
                'rate' => self::rate($collected, $issued),
            ];
        })->all());
    }

    /**
     * Una fila por medio de pago con movimiento en el mes, en el orden del enum.
     *
     * @return list<array{method: string, label: string, payments: int, received: int, refunded: int, net: int}>
     */
    public static function byMethod(CarbonImmutable $month): array
    {
        $range = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
        $payments = Payment::query()->whereBetween('paid_on', $range)
            ->groupBy('method')->select('method')
            ->selectRaw('count(*)::int as payments, sum(amount)::bigint as amount')
            ->toBase()->get()->keyBy('method');
        $refunds = Refund::query()->whereBetween('refunded_on', $range)
            ->groupBy('method')->select('method')
            ->selectRaw('sum(amount)::bigint as amount')
            ->toBase()->get()->keyBy('method');

        $rows = [];

        foreach (PaymentMethod::cases() as $method) {
            $paid = $payments->get($method->value);
            $refunded = (int) ($refunds->get($method->value)->amount ?? 0);

            if ($paid === null && $refunded === 0) {
                continue;
            }

            $received = (int) ($paid->amount ?? 0);
            $rows[] = [
                'method' => $method->value,
                'label' => $method->label(),
                'payments' => (int) ($paid->payments ?? 0),
                'received' => $received,
                'refunded' => $refunded,
                'net' => $received - $refunded,
            ];
        }

        return $rows;
    }

    /** El porcentaje cobrado, hacia abajo (como el panel); null si no hay nada emitido. */
    public static function rate(int $collected, int $issued): ?int
    {
        return $issued === 0 ? null : (int) floor($collected * 100 / $issued);
    }
}
