<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * RP2: un cargo quedó pagado del todo. Sale después del commit, con el condominio, porque quien escucha
 * (reservas) puede correr fuera del contexto del condominio (un pago por QR que llega por webhook).
 */
final class ChargePaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $condominiumId,
        public readonly int $chargeId,
    ) {}
}
