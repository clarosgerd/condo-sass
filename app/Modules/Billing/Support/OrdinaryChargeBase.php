<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Shared\Platform\UsageBase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PL2: la cuota ordinaria emitida por condominio y mes, para el cobro por uso de la plataforma.
 *
 * Cuenta los cargos de la generación mensual (con lote, no extraordinarios) de las cuentas marcadas
 * como de cuota ordinaria, sin los anulados. Quedan afuera las multas y los cargos individuales (sin
 * lote), las cuotas extraordinarias y las demás cuentas. Cruza condominios a propósito, así que va con
 * el query builder (sin el scope de tenancy): es de solo lectura y solo la usa la plataforma.
 *
 * @internal
 */
final class OrdinaryChargeBase implements UsageBase
{
    public function forPeriod(array $condominiumIds, CarbonImmutable $period): array
    {
        if ($condominiumIds === []) {
            return [];
        }

        $rows = DB::table('charges')
            ->join('accounts', 'accounts.id', '=', 'charges.account_id')
            ->whereIn('charges.condominium_id', $condominiumIds)
            ->where('charges.period', $period->startOfMonth()->toDateString())
            ->where('accounts.is_ordinary', true)
            ->whereNotNull('charges.charge_batch_id')
            ->where('charges.extraordinary', false)
            ->where('charges.status', '!=', ChargeStatus::Void->value)
            ->groupBy('charges.condominium_id')
            ->selectRaw('charges.condominium_id, count(distinct charges.unit_id) as units, sum(charges.amount) as base')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $base = (int) $row->base;

            if ($base > 0) {
                $result[(int) $row->condominium_id] = ['units' => (int) $row->units, 'base' => $base];
            }
        }

        return $result;
    }
}
