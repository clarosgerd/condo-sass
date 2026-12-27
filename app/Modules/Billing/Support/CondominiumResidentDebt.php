<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Shared\Platform\ResidentDebt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PL3: la morosidad de los residentes por condominio, solo totales y sin nombres ni viviendas.
 *
 * - Vencido: lo que falta cobrar de los cargos pendientes o parciales con vencimiento antes de hoy
 *   (multas incluidas: también se deben).
 * - Del mes: lo emitido y lo cobrado de los cargos del período de hoy, sin los anulados.
 *
 * Cruza condominios a propósito, así que va con el query builder (sin el scope de tenancy): es de
 * solo lectura y solo la usa la plataforma.
 *
 * @internal
 */
final class CondominiumResidentDebt implements ResidentDebt
{
    public function forCondominiums(array $condominiumIds, CarbonImmutable $today): array
    {
        if ($condominiumIds === []) {
            return [];
        }

        $open = [ChargeStatus::Pending->value, ChargeStatus::Partial->value];
        $period = $today->startOfMonth()->toDateString();

        $rows = DB::table('charges')
            ->whereIn('condominium_id', $condominiumIds)
            ->where('status', '!=', ChargeStatus::Void->value)
            ->groupBy('condominium_id')
            ->selectRaw('condominium_id')
            ->selectRaw('coalesce(sum(case when status in (?, ?) and due_date < ? then amount - paid_amount end), 0) as overdue', [...$open, $today->toDateString()])
            ->selectRaw('count(distinct case when status in (?, ?) and due_date < ? then unit_id end) as units_overdue', [...$open, $today->toDateString()])
            ->selectRaw('coalesce(sum(case when period = ? then amount end), 0) as issued', [$period])
            ->selectRaw('coalesce(sum(case when period = ? then paid_amount end), 0) as collected', [$period])
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->condominium_id] = [
                'overdue' => (int) $row->overdue,
                'units_overdue' => (int) $row->units_overdue,
                'issued' => (int) $row->issued,
                'collected' => (int) $row->collected,
            ];
        }

        return $result;
    }
}
