<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * X3: el superadmin aprueba un comprobante, que pasa a ser un pago, o lo rechaza con un motivo. Con la
 * fila bloqueada: no se aprueba dos veces.
 */
final class ReviewSubscriptionReceipt
{
    public function __construct(private readonly RegisterSubscriptionPayment $register) {}

    /** Aprobado si no hay motivo; con motivo, rechazado. */
    public function handle(Organization $organization, int $receiptId, int $userId, ?string $rejectReason = null): SubscriptionReceipt
    {
        return $rejectReason === null
            ? $this->approve($organization, $receiptId, $userId)
            : $this->reject($organization, $receiptId, $rejectReason, $userId);
    }

    private function approve(Organization $organization, int $receiptId, int $userId): SubscriptionReceipt
    {
        $receipt = $this->review($organization, $receiptId, function (SubscriptionReceipt $receipt) use ($organization, $userId): void {
            $payment = $this->register->handle($organization, [
                'amount' => $receipt->amount,
                'paid_on' => $receipt->paid_on->toImmutable(),
                'method' => SubscriptionPaymentMethod::Transfer,
                'reference' => $receipt->reference,
                'notes' => __('Comprobante aprobado.'),
            ], $userId);
            $receipt->forceFill(['status' => ReceiptStatus::Approved, 'subscription_payment_id' => $payment->id]);
        }, $userId);

        $this->notify($organization, $receipt, __('Aprobamos tu pago de :amount del :date. Ya está en la cuenta.', self::values($receipt)));

        return $receipt;
    }

    private function reject(Organization $organization, int $receiptId, string $reason, int $userId): SubscriptionReceipt
    {
        $receipt = $this->review($organization, $receiptId, fn (SubscriptionReceipt $receipt) => $receipt->forceFill(['status' => ReceiptStatus::Rejected, 'reject_reason' => $reason]), $userId);

        $this->notify($organization, $receipt, __('No pudimos aprobar tu pago de :amount del :date. Motivo: :reason', [...self::values($receipt), 'reason' => $reason]));

        return $receipt;
    }

    /**
     * @param  callable(SubscriptionReceipt): mixed  $decide
     */
    private function review(Organization $organization, int $receiptId, callable $decide, int $userId): SubscriptionReceipt
    {
        return DB::transaction(function () use ($organization, $receiptId, $decide, $userId): SubscriptionReceipt {
            $receipt = $organization->subscriptionReceipts()->lockForUpdate()->findOrFail($receiptId);

            if ($receipt->status !== ReceiptStatus::Pending) {
                throw ValidationException::withMessages(['receipt' => __('Otra persona ya revisó este comprobante.')]);
            }

            $decide($receipt);
            $receipt->forceFill(['reviewed_by' => $userId, 'reviewed_at' => now()])->save();

            return $receipt;
        });
    }

    private function notify(Organization $organization, SubscriptionReceipt $receipt, string $line): void
    {
        $receipt->loadMissing('submitter')->submitter?->notify(new SubscriptionNotice(
            __('Tu pago del plan de :organization', ['organization' => $organization->name]),
            [$line],
            __('Ver mi plan'),
            route('organization.show', $organization),
        ));
    }

    /**
     * @return array{amount: string, date: string}
     */
    private static function values(SubscriptionReceipt $receipt): array
    {
        return ['amount' => Money::format($receipt->amount, $receipt->currency), 'date' => $receipt->paid_on->format('d/m/Y')];
    }
}
