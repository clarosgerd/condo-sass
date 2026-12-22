<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Payments\Enums\RemoteState;
use Carbon\CarbonImmutable;

/**
 * V1: lo que responde el proveedor sobre un cobro. Si está pagado, dice cuánto y cuándo.
 */
final readonly class RemoteStatus
{
    private function __construct(
        public RemoteState $state,
        public int $paidAmount = 0,
        public ?CarbonImmutable $paidAt = null,
    ) {}

    public static function paid(int $amount, CarbonImmutable $at): self
    {
        return new self(RemoteState::Paid, $amount, $at);
    }

    public static function unpaid(RemoteState $state): self
    {
        return new self($state);
    }
}
