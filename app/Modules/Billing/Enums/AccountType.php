<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * Tipo de cuenta de cobranza. En la fase 1A solo las de ingreso tienen movimientos; las de egreso
 * llegan en la fase 4 (BIL-17), pero el catálogo ya las admite. RP2: en custodia es plata que se cobra
 * pero no es del condominio (la garantía de una reserva, que se devuelve); se carga como una de ingreso
 * pero no cuenta como ingreso ni lleva multas.
 */
enum AccountType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Custody = 'custody';

    /** RP2: las que reciben cargos. */
    public function chargeable(): bool
    {
        return $this === self::Income || $this === self::Custody;
    }

    public function label(): string
    {
        return match ($this) {
            self::Income => __('Ingreso'),
            self::Expense => __('Egreso'),
            self::Custody => __('En custodia'),
        };
    }
}
