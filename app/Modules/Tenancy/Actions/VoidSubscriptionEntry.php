<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use Illuminate\Validation\ValidationException;

/**
 * J4: anular un cobro o un pago cargado por error. No se borra: queda en la cuenta, tachado, con
 * quién lo anuló y por qué.
 */
final class VoidSubscriptionEntry
{
    public function handle(SubscriptionCharge|SubscriptionPayment $entry, string $reason, ?int $voidedBy = null): void
    {
        if ($entry->voided_at !== null) {
            throw ValidationException::withMessages(['reason' => __('Ya estaba anulado.')]);
        }

        $entry->update(['voided_at' => now(), 'voided_by' => $voidedBy, 'void_reason' => $reason]);
    }
}
