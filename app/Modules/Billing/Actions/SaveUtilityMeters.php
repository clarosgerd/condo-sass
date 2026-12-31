<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SP5 (doc 22): los medidores de una cuenta de servicio, todos juntos: por vivienda, la empresa y
 * el número de suministro de su aviso. Una vivienda sin número ni empresa queda sin medidor (si
 * tenía, se desactiva: sus lecturas no se pierden).
 */
final class SaveUtilityMeters
{
    public function __construct(private readonly ListBillableUnits $units) {}

    /**
     * @param  list<array{unit_id: int, utility_provider_id: int|null, supply_number: string|null}>  $meters
     * @return int los medidores activos que quedaron
     */
    public function handle(Account $account, array $meters): int
    {
        if ($account->service_type === null) {
            throw ValidationException::withMessages(['account_id' => __('La cuenta no es de un servicio.')]);
        }

        $units = array_column($this->units->handle(), 'code', 'id');
        $providers = array_column(UtilityProvider::options($account->service_type), 'value');

        return DB::transaction(function () use ($account, $meters, $units, $providers): int {
            foreach ($meters as $index => $data) {
                if (! isset($units[$data['unit_id']])) {
                    throw ValidationException::withMessages(["meters.{$index}.unit_id" => __('La unidad no recibe cargos.')]);
                }

                $meter = UtilityMeter::query()->where('account_id', $account->id)->where('unit_id', $data['unit_id'])->first();

                // SC2: una empresa desactivada no se elige de nuevo, pero el medidor que ya la tenía la conserva.
                if ($data['utility_provider_id'] !== null && ! in_array($data['utility_provider_id'], $providers, true)
                    && $data['utility_provider_id'] !== $meter?->utility_provider_id) {
                    throw ValidationException::withMessages(["meters.{$index}.utility_provider_id" => __('Esa empresa no da este servicio.')]);
                }

                $supply = $data['supply_number'] === null ? null : trim($data['supply_number']);
                $empty = ($supply === null || $supply === '') && $data['utility_provider_id'] === null;

                if ($empty && $meter === null) {
                    continue;
                }

                $meter ??= new UtilityMeter(['account_id' => $account->id, 'unit_id' => $data['unit_id']]);
                $meter->setRelation('account', $account);
                $meter->fill([
                    'utility_provider_id' => $data['utility_provider_id'],
                    'supply_number' => $supply === '' ? null : $supply,
                    'is_active' => ! $empty,
                ])->save();
            }

            return UtilityMeter::query()->where('account_id', $account->id)->where('is_active', true)->count();
        });
    }
}
