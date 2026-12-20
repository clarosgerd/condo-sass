<?php

declare(strict_types=1);

namespace App\Modules\Payments\Events;

use Carbon\CarbonImmutable;

/**
 * V3: entró el pago de un cobro por QR, por el monto exacto. Se emite una sola vez por cobro, dentro
 * de la transacción que lo marca pagado y en el contexto de su dueño: si quien escucha falla, el cobro
 * sigue pendiente y se reintenta. Por eso el listener no puede ir a la cola.
 *
 * Cada módulo atiende solo su `purpose`. Si el pago ya no se puede aplicar, lanza CannotApplyPayment.
 */
final readonly class PaymentConfirmed
{
    /**
     * @param  array<string, mixed>  $subject
     */
    public function __construct(
        public int $intentId,
        public string $reference,
        public string $purpose,
        public array $subject,
        public int $amount,
        public string $currency,
        public CarbonImmutable $paidAt,
        public ?int $createdBy,
    ) {}
}
