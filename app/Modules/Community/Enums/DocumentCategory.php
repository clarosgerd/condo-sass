<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * I3: de qué es un documento (COM-02: reglamento, actas, balances).
 */
enum DocumentCategory: string
{
    case Rules = 'rules';
    case Minutes = 'minutes';
    case Financial = 'financial';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rules => __('Reglamento'),
            self::Minutes => __('Actas'),
            self::Financial => __('Balances'),
            self::Other => __('Otros'),
        };
    }
}
