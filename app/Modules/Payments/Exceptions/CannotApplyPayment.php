<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * V3: la lanza quien escucha PaymentConfirmed si lo que se pagaba ya no existe o no admite el pago.
 * El dinero entró: el cobro queda en revisión.
 */
final class CannotApplyPayment extends RuntimeException {}
