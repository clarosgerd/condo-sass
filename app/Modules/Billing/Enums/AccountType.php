<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * Tipo de cuenta de cobranza. En la fase 1A solo las de ingreso tienen movimientos; las de egreso
 * llegan en la fase 4 (BIL-17), pero el catálogo ya las admite.
 */
enum AccountType: string
{
    case Income = 'income';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Income => __('Ingreso'),
            self::Expense => __('Egreso'),
        };
    }
}
