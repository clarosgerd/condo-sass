<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * V1: el dueño no tiene una cuenta de cobro activa. Nunca se usa la de otro en su lugar.
 */
final class NoPaymentAccount extends RuntimeException {}
