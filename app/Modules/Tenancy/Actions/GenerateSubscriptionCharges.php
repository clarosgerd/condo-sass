<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use Carbon\CarbonImmutable;

/**
 * J4: los cobros de un mes para todas las administradoras activas con plan con precio. Las que ya
 * tienen el cobro de ese mes se saltan: se puede repetir sin duplicar.
 */
final class GenerateSubscriptionCharges
{
    public function __construct(
        private readonly CreateSubscriptionCharge $create,
        private readonly ApplyPlanChanges $applyPlanChanges,
    ) {}

    /**
     * @return array{created: int, existing: int, without_price: list<string>}
     */
    public function handle(CarbonImmutable $period, ?int $createdBy = null, bool $dryRun = false): array
    {
        $period = $period->startOfMonth();

        // X6: un cambio de plan que rige desde este mes se cobra con el plan nuevo.
        if (! $dryRun) {
            $this->applyPlanChanges->handle($period);
        }

        $billed = SubscriptionCharge::query()->current()->whereDate('period', $period)->pluck('organization_id')->all();
        $result = ['created' => 0, 'existing' => 0, 'without_price' => []];

        $organizations = Organization::query()->with(['plan', 'nextPlan'])
            ->where('status', OrganizationStatus::Active)->orderBy('name')->get();

        foreach ($organizations as $organization) {
            if (in_array($organization->id, $billed, true)) {
                $result['existing']++;

                continue;
            }

            $price = $organization->planFor($period)?->monthly_price;

            if ($price === null || $price === 0) {
                $result['without_price'][] = $organization->name;

                continue;
            }

            if (! $dryRun) {
                $this->create->handle($organization, ['period' => $period, 'amount' => $price], $createdBy);
            }
            $result['created']++;
        }

        return $result;
    }
}
