<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Support\SubscriptionNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * X4: rechaza una solicitud de registro, con un motivo. Anula sus cobros y rechaza los comprobantes
 * sin revisar; lo que haya pagado queda a favor, para devolverlo. Sin `$userId`, la rechaza el
 * sistema porque venció.
 */
final class RejectOrganization
{
    public function __construct(
        private readonly VoidSubscriptionEntry $void,
        private readonly SubscriptionNotices $notices,
    ) {}

    public function handle(Organization $organization, string $reason, ?int $userId = null): Organization
    {
        $refund = DB::transaction(function () use ($organization, $reason, $userId): int {
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            if ($locked->status !== OrganizationStatus::Pending) {
                throw ValidationException::withMessages(['reason' => __('Esta solicitud ya no está en revisión.')]);
            }

            $locked->status = OrganizationStatus::Rejected;
            $locked->rejected_at = now()->toImmutable();
            $locked->rejected_by = $userId;
            $locked->reject_reason = $reason;
            $locked->save();

            $locked->subscriptionCharges()->current()->get()
                ->each(fn (SubscriptionCharge $charge) => $this->void->handle($charge, __('Solicitud rechazada.'), $userId));
            $locked->subscriptionReceipts()->where('status', ReceiptStatus::Pending)->get()
                ->each(fn (SubscriptionReceipt $receipt) => $receipt->forceFill([
                    'status' => ReceiptStatus::Rejected,
                    'reviewed_by' => $userId,
                    'reviewed_at' => now(),
                    'reject_reason' => $reason,
                ])->save());

            return (int) $locked->subscriptionPayments()->current()->sum('amount');
        });

        $organization->refresh();
        $this->notices->rejected($organization, $refund);

        return $organization;
    }
}
