<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exceptions;

use RuntimeException;

/** Un asiento se anula una sola vez, y un contra-asiento no se anula. */
final class LedgerEntryNotReversible extends RuntimeException
{
    public static function alreadyReversed(): self
    {
        return new self(__('El asiento ya fue anulado.'));
    }

    public static function isReversal(): self
    {
        return new self(__('Un contra-asiento no se anula.'));
    }
}
