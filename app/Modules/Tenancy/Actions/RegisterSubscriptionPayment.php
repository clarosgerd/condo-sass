<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Carbon\CarbonImmutable;

/**
 * J4: registrar lo que pagó una administradora. Puede ser más de lo que debe: queda a favor.
 */
final class RegisterSubscriptionPayment
{
    /**
     * @param  array{amount: int, paid_on: CarbonImmutable, method: SubscriptionPaymentMethod, reference?: string|null, notes?: string|null, payment_intent_id?: int|null}  $data
     */
    public function handle(Organization $organization, array $data, ?int $recordedBy = null): SubscriptionPayment
    {
        return SubscriptionPayment::query()->create([
            'organization_id' => $organization->id,
            'amount' => $data['amount'],
            'currency' => SubscriptionAccount::CURRENCY,
            'paid_on' => $data['paid_on'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $recordedBy,
            'payment_intent_id' => $data['payment_intent_id'] ?? null,
        ]);
    }
}
