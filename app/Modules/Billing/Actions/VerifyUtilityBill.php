<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SP6: confirma una factura leída. Con los datos que se revisaron crea la lectura y el cargo por
 * ImportConsumption (la misma validación de SP5: una vivienda ya cobrada ese mes es un error) y la
 * deja cobrada. Hasta acá no se cobró nada.
 */
final class VerifyUtilityBill
{
    public function __construct(
        private readonly ImportConsumption $import,
        private readonly ListBillableUnits $units,
    ) {}

    /**
     * @param  array{account_id: int, unit_id: int, period: CarbonImmutable, previous: string|null, current: string|null, amount: string, supply_number: string|null}  $data
     */
    public function handle(UtilityBill $bill, array $data, ?int $verifiedBy): UtilityBill
    {
        return DB::transaction(function () use ($bill, $data, $verifiedBy): UtilityBill {
            $bill = UtilityBill::query()->lockForUpdate()->findOrFail($bill->id);

            if (! $bill->status->isOpen()) {
                throw ValidationException::withMessages(['bill' => __('Esta factura ya no se puede confirmar.')]);
            }

            $account = Account::query()->findOrFail($data['account_id']);
            $code = array_column($this->units->handle(), 'code', 'id')[$data['unit_id']] ?? null;

            if ($code === null) {
                throw ValidationException::withMessages(['unit_id' => __('La vivienda no existe.')]);
            }

            $result = $this->import->handle($account, $data['period'], null, [['row' => 1, 'values' => [
                'unit' => $code,
                'previous' => $data['previous'],
                'current' => $data['current'],
                'amount' => $data['amount'],
            ]]], $verifiedBy);

            if ($result->errors !== []) {
                throw ValidationException::withMessages(['bill' => $result->errors[0]['messages']]);
            }

            $chargeId = Charge::query()
                ->where('account_id', $account->id)->where('unit_id', $data['unit_id'])
                ->where('period', $data['period']->startOfMonth()->toDateString())
                ->whereNotNull('charge_batch_id')->where('extraordinary', false)
                ->where('status', '!=', ChargeStatus::Void)
                ->value('id');

            $bill->forceFill([
                'status' => UtilityBillStatus::Verified,
                'account_id' => $account->id,
                'unit_id' => $data['unit_id'],
                'supply_number' => $data['supply_number'],
                'period' => $data['period']->startOfMonth()->toDateString(),
                'previous' => $data['previous'],
                'current' => $data['current'],
                'amount' => Money::toMinor($data['amount']),
                'charge_id' => $chargeId,
                'verified_by' => $verifiedBy,
                'verified_at' => now(),
            ])->save();

            return $bill;
        });
    }
}
