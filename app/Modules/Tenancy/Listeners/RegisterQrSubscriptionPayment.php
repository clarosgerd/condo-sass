<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Exceptions\CannotApplyPayment;
use App\Modules\Tenancy\Actions\RegisterSubscriptionPayment;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionNotices;
use App\Shared\Tenancy\TenantContext;

/**
 * X2: el banco confirmó el QR de un plan: registra el pago. Corre dentro de la transacción que marca el
 * cobro como pagado, por eso no va a la cola. No reactiva a una administradora suspendida: eso lo decide
 * el superadmin.
 */
final class RegisterQrSubscriptionPayment
{
    public function __construct(private readonly RegisterSubscriptionPayment $register, private readonly SubscriptionNotices $notices, private readonly TenantContext $tenant) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->purpose !== StartSubscriptionPayment::PURPOSE) {
            return;
        }

        $organization = Organization::query()->find((int) $event->subject['organization_id'])
            ?? throw new CannotApplyPayment('La administradora ya no existe.');

        $payment = $this->register->handle($organization, [
            'amount' => $event->amount,
            'paid_on' => $event->paidAt->setTimezone(SubscriptionAccount::TIMEZONE)->startOfDay(),
            'method' => SubscriptionPaymentMethod::Qr,
            'reference' => $event->reference,
            'notes' => __('Confirmado automáticamente por el banco.'),
            'payment_intent_id' => $event->intentId,
        ]);

        $this->tenant->afterCommit(fn () => $this->notices->registered($organization, $payment, $event->createdBy));
    }
}
