<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @internal G2 (BIL-09): el próximo número de recibo del condominio.
 *
 * Una sola sentencia que suma uno y devuelve el número: la fila del condominio queda bloqueada hasta
 * que termina la transacción del abono. Otro abono del mismo condominio espera, así no se repite; si
 * el abono falla, la suma vuelve atrás, así no salta.
 */
final class ReceiptNumber
{
    public static function next(int $condominiumId): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El número de recibo se toma dentro de la transacción del abono.');
        }

        $row = DB::selectOne(<<<'SQL'
            INSERT INTO receipt_sequences (condominium_id, last_number) VALUES (?, 1)
            ON CONFLICT (condominium_id) DO UPDATE SET last_number = receipt_sequences.last_number + 1
            RETURNING last_number
            SQL, [$condominiumId]);

        return (int) $row->last_number;
    }

    /** 123 → "000123". */
    public static function format(int $number): string
    {
        return str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
