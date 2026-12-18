<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * @internal I1 (BIL-08, BIL-14): lo que ve un residente de sus unidades, igual en la web y en la API.
 * Solo las unidades donde es residente vigente y que reciben cargos (Tenancy\ListResidentUnits).
 */
final class ResidentPortal
{
    public function __construct(
        private readonly ListResidentUnits $units,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * Sus unidades con la deuda de hoy, como en el estado de deudas.
     *
     * @return list<array{id: int, code: string, type_label: string, relation_label: string, debt: int, overdue: int, months: int, in_arrears: bool, balance: int}>
     */
    public function units(int $userId): array
    {
        $units = $this->units->handle($userId);
        $debts = DebtStatus::perUnit($this->today());
        $tolerance = BillingSettings::current()->delinquency_tolerance_months;

        return array_map(function (array $unit) use ($debts, $tolerance): array {
            $debt = $debts[$unit['id']] ?? ['debt' => 0, 'overdue' => 0, 'months' => 0];

            return [
                ...$unit,
                'debt' => $debt['debt'],
                'overdue' => $debt['overdue'],
                'months' => $debt['months'],
                'in_arrears' => DebtStatus::inArrears($debt['months'], $tolerance),
                // Saldo del libro: lo que debe menos lo que tiene a favor.
                'balance' => LedgerBalance::forUnit($unit['id']),
            ];
        }, $units);
    }

    /** @return list<int> */
    public function unitIds(int $userId): array
    {
        return array_column($this->units->handle($userId), 'id');
    }

    /**
     * Los abonos de sus unidades, del más nuevo al más viejo.
     *
     * @param  list<int>  $unitIds
     * @return Builder<Payment>
     */
    public static function payments(array $unitIds): Builder
    {
        return Payment::query()
            ->whereIn('unit_id', $unitIds)
            ->withSum('allocations', 'amount')
            ->withSum('refunds', 'amount')
            ->orderByDesc('paid_on')->orderByDesc('id');
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
    }
}
