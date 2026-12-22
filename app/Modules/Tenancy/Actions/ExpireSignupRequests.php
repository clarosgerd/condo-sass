<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * X4: rechaza las solicitudes cuyo primer mes venció sin ningún pago. No toca las que tienen un pago,
 * un comprobante por revisar o un QR abierto o en revisión: esas las decide el superadmin.
 */
final class ExpireSignupRequests
{
    public function __construct(
        private readonly RejectOrganization $reject,
        private readonly QueryIntents $intents,
    ) {}

    /**
     * @return list<string> las administradoras rechazadas
     */
    public function handle(CarbonImmutable $today): array
    {
        $pending = Organization::query()->where('status', OrganizationStatus::Pending)->orderBy('id')->get();

        if ($pending->isEmpty()) {
            return [];
        }

        $ids = $pending->pluck('id')->all();
        $due = SubscriptionCharge::query()->current()->whereIn('organization_id', $ids)
            ->groupBy('organization_id')->selectRaw('organization_id, min(due_date) as due')->pluck('due', 'organization_id');
        $busy = [
            ...SubscriptionPayment::query()->current()->whereIn('organization_id', $ids)->pluck('organization_id')->all(),
            ...SubscriptionReceipt::query()->where('status', ReceiptStatus::Pending)->whereIn('organization_id', $ids)->pluck('organization_id')->all(),
            ...$this->intents->handle(StartSubscriptionPayment::PURPOSE, platform: true)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $open) => $open->where('status', IntentStatus::Pending)->where('expires_at', '>', now()))
                    ->orWhere(fn (Builder $review) => $review->where('status', IntentStatus::Mismatch)->whereNull('resolution')))
                ->get()->map(fn (PaymentIntent $intent): int => (int) $intent->subject['organization_id'])->all(),
        ];

        $expired = [];

        foreach ($pending as $organization) {
            $dueDate = $due[$organization->id] ?? null;

            if ($dueDate === null || in_array($organization->id, $busy, true) || ! CarbonImmutable::parse((string) $dueDate, $today->timezone)->lt($today)) {
                continue;
            }

            try {
                $this->reject->handle($organization, __('Venció el plazo para pagar el primer mes.'));
                $expired[] = $organization->name;
            } catch (ValidationException) {
                // Otra persona la decidió mientras tanto.
            }
        }

        return $expired;
    }
}
