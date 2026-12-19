<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exceptions;

use LogicException;

/**
 * Un asiento del libro no se edita ni se borra: se corrige con un contra-asiento. El modelo lo
 * corta antes de llegar a la base; el trigger de ledger_entries lo impide igual.
 */
final class LedgerEntryImmutable extends LogicException
{
    public function __construct()
    {
        parent::__construct(__('Los asientos del libro no se editan ni se borran: se anulan con un contra-asiento.'));
    }
}
