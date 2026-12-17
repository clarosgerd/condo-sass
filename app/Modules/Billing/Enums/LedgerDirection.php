<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * F1: sentido de un asiento del libro, visto desde la vivienda. Un débito aumenta lo que debe (un
 * cargo, un reintegro); un crédito lo baja (un abono).
 */
enum LedgerDirection: string
{
    case Debit = 'debit';
    case Credit = 'credit';

    public function opposite(): self
    {
        return match ($this) {
            self::Debit => self::Credit,
            self::Credit => self::Debit,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Debit => __('Débito'),
            self::Credit => __('Crédito'),
        };
    }
}
