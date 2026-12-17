<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @internal Candado de la cobranza de una vivienda (pg_advisory_xact_lock). Lo toman quienes mueven
 * su saldo a favor: la asignación de abonos (G1) y los reintegros (G4), así no se pisan. Dura hasta
 * el fin de la transacción.
 */
final class UnitBillingLock
{
    private const int KEY = 7_201;

    public static function acquire(int $unitId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El candado de la vivienda se toma dentro de una transacción.');
        }

        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::KEY, $unitId]);
    }
}
