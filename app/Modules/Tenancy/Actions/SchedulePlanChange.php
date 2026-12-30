<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * X6: la administradora pide otro plan. Rige desde el 1.º del mes siguiente: este mes ya está
 * cobrado con el suyo. Pedir otro reemplaza el pedido anterior. No baja a un plan más chico que sus
 * viviendas.
 */
final class SchedulePlanChange
{
    public function handle(Organization $organization, int $planId): Organization
    {
        $changed = DB::transaction(function () use ($organization, $planId): Organization {
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            // SP3: la Demo sigue en su plan (si cambiara, el reinicio del 1.º la dejaría de lado).
            if ($locked->plan()->where('is_demo', true)->exists()) {
                throw ValidationException::withMessages(['plan_id' => __('La administradora Demo no cambia de plan.')]);
            }

            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['plan_id' => __('Podés cambiar de plan cuando la administradora esté activa.')]);
            }

            $plan = Plan::query()->offered()->find($planId)
                ?? throw ValidationException::withMessages(['plan_id' => __('Elegí uno de los planes.')]);

            if ($plan->id === $locked->plan_id) {
                throw ValidationException::withMessages(['plan_id' => __('Ya tenés ese plan.')]);
            }

            $units = OrganizationUsage::billableUnits($locked->id);

            if ($plan->isExceededBy($units)) {
                throw ValidationException::withMessages(['plan_id' => __('Tenés :units viviendas y ese plan llega hasta :max.', ['units' => $units, 'max' => (int) $plan->max_units])]);
            }

            $locked->forceFill([
                'next_plan_id' => $plan->id,
                'next_plan_from' => SubscriptionAccount::today()->startOfMonth()->addMonthNoOverflow()->toDateString(),
            ])->save();

            return $locked->load(['plan', 'nextPlan']);
        });

        Notification::send(User::query()->where('is_superadmin', true)->get(), new SubscriptionNotice(
            __(':organization cambia de plan', ['organization' => $changed->name]),
            [__('De :from a :to desde el :date.', [
                'from' => $changed->plan->name ?? __('sin plan'),
                'to' => $changed->nextPlan->name ?? '',
                'date' => $changed->next_plan_from?->format('d/m/Y'),
            ])],
            __('Ver la administradora'),
            route('platform.organizations.edit', $changed),
        ));

        return $changed;
    }
}
