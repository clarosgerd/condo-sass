<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V2: qué puede pasar con un QR simulado.
 */
enum Scenario: string
{
    case Paid = 'paid';
    case WrongAmount = 'wrong_amount';
    case RepeatedNotice = 'repeated_notice';
    case Expired = 'expired';
    case Late = 'late';
    case Down = 'down';

    public function label(): string
    {
        return match ($this) {
            self::Paid => __('Se paga'),
            self::WrongAmount => __('Se paga otro monto'),
            self::RepeatedNotice => __('Se paga y el aviso llega dos veces'),
            self::Expired => __('Vence sin pagarse'),
            self::Late => __('Se paga después de vencer'),
            self::Down => __('El banco no responde'),
        };
    }
}
