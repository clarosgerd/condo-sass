<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * J4: cobrarle un mes a una administradora. Guarda el plan y las viviendas facturables de hoy. Un
 * solo cobro vigente por mes: para corregirlo, se anula y se vuelve a cobrar.
 */
final class CreateSubscriptionCharge
{
    /**
     * PL2: con `lines` (BuildSubscriptionLines), el cobro guarda su detalle y su monto es la suma.
     *
     * @param  array{period: CarbonImmutable, amount: int, due_date?: CarbonImmutable|null, notes?: string|null, lines?: list<array{kind: string, description: string, source_condominium_id: int|null, usage_period: string|null, units: int|null, base: int|null, rate: int|null, amount: int}>}  $data
     */
    public function handle(Organization $organization, array $data, ?int $createdBy = null): SubscriptionCharge
    {
        $period = $data['period']->startOfMonth();

        if (SubscriptionCharge::query()->current()->where('organization_id', $organization->id)->whereDate('period', $period)->exists()) {
            throw ValidationException::withMessages(['period' => __(':organization ya tiene el cobro de :period. Anulalo para cobrarlo de nuevo.', ['organization' => $organization->name, 'period' => $period->format('m/Y')])]);
        }

        $organization->loadMissing('plan');

        $lines = $data['lines'] ?? [];

        if ($lines !== []) {
            $data['amount'] = array_sum(array_column($lines, 'amount'));
        }

        try {
            return DB::transaction(function () use ($organization, $period, $data, $lines, $createdBy): SubscriptionCharge {
                $charge = SubscriptionCharge::query()->create([
                    'organization_id' => $organization->id,
                    'period' => $period,
                    'plan_name' => $organization->plan?->name,
                    'billable_units' => OrganizationUsage::billableUnits($organization->id),
                    'amount' => $data['amount'],
                    'currency' => SubscriptionAccount::CURRENCY,
                    'due_date' => $data['due_date'] ?? $period->addMonth()->day(SubscriptionAccount::DUE_DAY),
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $createdBy,
                ]);

                foreach ($lines as $line) {
                    $charge->lines()->create($line);
                }

                return $charge;
            });
        } catch (UniqueConstraintViolationException) {
            // Dos personas a la vez: el índice parcial deja uno solo.
            throw ValidationException::withMessages(['period' => __(':organization ya tiene el cobro de :period. Anulalo para cobrarlo de nuevo.', ['organization' => $organization->name, 'period' => $period->format('m/Y')])]);
        }
    }
}
