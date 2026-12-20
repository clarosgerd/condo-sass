<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Support\QrPaymentNotices;
use App\Modules\Payments\Actions\ConfirmRefund;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * W2 (PAY-05): la plata de un pago marcado para devolver ya se devolvió. Le avisa al residente.
 */
final class ConfirmQrRefund
{
    public function __construct(
        private readonly ConfirmRefund $confirm,
        private readonly DescribeActiveCondominium $condominium,
        private readonly QrPaymentNotices $notices,
    ) {}

    public function handle(int $intentId, CarbonImmutable $refundedOn, ?string $reference, int $userId): PaymentIntent
    {
        $intent = $this->confirm->handle($intentId, $refundedOn, $reference, $userId, $this->condominium->handle()['timezone']);
        $this->notices->resolved($intent);

        return $intent;
    }
}
