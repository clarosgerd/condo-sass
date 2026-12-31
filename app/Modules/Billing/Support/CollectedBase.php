<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Shared\Platform\UsageBase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SP2 (doc 22): lo recaudado por condominio y mes, base del cobro por uso de la plataforma.
 *
 * - Suma los abonos con fecha de pago en el mes, en todas las cuentas: expensas, multas, reservas y
 *   servicios. Los pagos por QR también son abonos.
 * - Resta lo que de esos abonos se aplicó a garantías (cuentas de custodia): se devuelven, no son
 *   ingreso del condominio.
 * - PL4: resta también lo aplicado a cuotas extraordinarias (charges.extraordinary). Son obras que
 *   decide el condominio (la pintura, un ascensor) y no más trabajo de la plataforma: si contaran, el
 *   cobro se dispararía el mes en que se pagan.
 * - Resta los reintegros del mes. Si queda en cero o menos, el condominio no aparece.
 * - Las viviendas son las distintas que pagaron algo en el mes.
 *
 * Cruza condominios a propósito, así que va con el query builder (sin el scope de tenancy): es de solo
 * lectura y solo la usa la plataforma.
 *
 * @internal
 */
final class CollectedBase implements UsageBase
{
    public function forPeriod(array $condominiumIds, CarbonImmutable $period): array
    {
        if ($condominiumIds === []) {
            return [];
        }

        [$from, $to] = [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()];

        $paid = DB::table('payments')->whereIn('condominium_id', $condominiumIds)->whereBetween('paid_on', [$from, $to])
            ->groupBy('condominium_id')
            ->selectRaw('condominium_id, count(distinct unit_id) as units, sum(amount) as total')
            ->get()->keyBy('condominium_id');

        $excluded = DB::table('payment_allocations')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->join('accounts', 'accounts.id', '=', 'charges.account_id')
            ->whereIn('payments.condominium_id', $condominiumIds)->whereBetween('payments.paid_on', [$from, $to])
            ->where(fn ($query) => $query->where('accounts.type', AccountType::Custody->value)->orWhere('charges.extraordinary', true))
            ->groupBy('payments.condominium_id')
            ->selectRaw('payments.condominium_id, sum(payment_allocations.amount) as total')
            ->pluck('total', 'payments.condominium_id');

        $refunded = DB::table('refunds')->whereIn('condominium_id', $condominiumIds)->whereBetween('refunded_on', [$from, $to])
            ->groupBy('condominium_id')->selectRaw('condominium_id, sum(amount) as total')
            ->pluck('total', 'condominium_id');

        $result = [];

        foreach ($paid as $id => $row) {
            $base = (int) $row->total - (int) ($excluded[$id] ?? 0) - (int) ($refunded[$id] ?? 0);

            if ($base > 0) {
                $result[(int) $id] = ['units' => (int) $row->units, 'base' => $base];
            }
        }

        return $result;
    }
}
