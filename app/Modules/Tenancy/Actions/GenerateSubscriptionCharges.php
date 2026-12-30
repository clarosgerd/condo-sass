<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use Carbon\CarbonImmutable;

/**
 * J4: los cobros de un mes para todas las administradoras activas. Las que ya tienen el cobro de ese
 * mes se saltan: se puede repetir sin duplicar.
 *
 * PL2: cada cobro lleva el plan del mes y el uso del mes anterior por condominio
 * (BuildSubscriptionLines). Si no suma nada (plan sin precio y sin uso), no se cobra y la
 * administradora queda en `without_price`.
 *
 * SP2: también lleva las viviendas por el precio por vivienda, y el uso es sobre lo recaudado. La
 * administradora con plan Demo no se cobra y se cuenta aparte, en `demo`.
 */
final class GenerateSubscriptionCharges
{
    public function __construct(
        private readonly CreateSubscriptionCharge $create,
        private readonly ApplyPlanChanges $applyPlanChanges,
        private readonly BuildSubscriptionLines $lines,
    ) {}

    /**
     * @return array{created: int, existing: int, without_price: list<string>, demo: int}
     */
    public function handle(CarbonImmutable $period, ?int $createdBy = null, bool $dryRun = false): array
    {
        $period = $period->startOfMonth();

        // X6: un cambio de plan que rige desde este mes se cobra con el plan nuevo.
        if (! $dryRun) {
            $this->applyPlanChanges->handle($period);
        }

        $billed = SubscriptionCharge::query()->current()->whereDate('period', $period)->pluck('organization_id')->all();
        $result = ['created' => 0, 'existing' => 0, 'without_price' => [], 'demo' => 0];

        $organizations = Organization::query()->with(['plan', 'nextPlan'])
            ->where('status', OrganizationStatus::Active)->orderBy('name')->get();

        foreach ($organizations as $organization) {
            if (in_array($organization->id, $billed, true)) {
                $result['existing']++;

                continue;
            }

            if ($organization->planFor($period)?->is_demo) {
                $result['demo']++;

                continue;
            }

            $lines = $this->lines->handle($organization, $period);
            $amount = array_sum(array_column($lines, 'amount'));

            if ($amount === 0) {
                $result['without_price'][] = $organization->name;

                continue;
            }

            if (! $dryRun) {
                $this->create->handle($organization, ['period' => $period, 'amount' => $amount, 'lines' => $lines], $createdBy);
            }
            $result['created']++;
        }

        return $result;
    }
}
