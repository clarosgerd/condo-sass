<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Exceptions\CannotApplyPayment;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * W1 (PAY-02): el banco confirmó un QR de expensas: registra el abono, con su recibo. Corre dentro de
 * la transacción que marca el cobro como pagado, por eso no va a la cola.
 *
 * Si entretanto un cargo se anuló o se pagó de otra forma, la plata cubre los demás o queda a favor.
 */
final class RegisterQrPayment
{
    public function __construct(
        private readonly RegisterPayment $register,
        private readonly DescribeActiveCondominium $condominium,
        private readonly BillingNotices $notices,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->purpose !== StartQrPayment::PURPOSE) {
            return;
        }

        try {
            $payment = $this->register->handle([
                'unit_id' => (int) $event->subject['unit_id'],
                'method' => PaymentMethod::Qr,
                'amount' => $event->amount,
                'paid_on' => $event->paidAt->setTimezone($this->condominium->handle()['timezone'])->startOfDay(),
                'reference' => $event->reference,
                'notes' => __('Confirmado automáticamente por el banco.'),
                'payment_intent_id' => $event->intentId,
            ]);
        } catch (ValidationException $e) {
            // La unidad ya no recibe cargos: la plata entró y tiene que decidir la administración.
            throw new CannotApplyPayment($e->getMessage(), previous: $e);
        }

        $this->tenant->afterCommit(fn () => $this->notices->paymentRegistered($payment));
    }
}
