<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * F1: qué originó un asiento. Cada valor corresponde a una tabla de Billing: cargos (F2, F3),
 * abonos (G1) y reintegros (G4). La base solo acepta estos valores (ledger_entries_source_check).
 */
enum LedgerSource: string
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Refund = 'refund';
}
