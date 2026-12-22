<?php

declare(strict_types=1);

namespace App\Modules\Payments\Events;

/**
 * W2: entró un pago que no se registró solo. Se emite una vez por cobro, ya guardado y en el contexto
 * de su dueño. Cada módulo atiende solo su `purpose`.
 */
final readonly class PaymentNeedsReview
{
    /**
     * @param  array<string, mixed>  $subject
     */
    public function __construct(
        public int $intentId,
        public string $purpose,
        public array $subject,
        public int $paidAmount,
        public string $reason,
    ) {}
}
