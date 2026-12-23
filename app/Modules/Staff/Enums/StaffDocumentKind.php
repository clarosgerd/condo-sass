<?php

declare(strict_types=1);

namespace App\Modules\Staff\Enums;

/** PE1: qué es un documento del personal. */
enum StaffDocumentKind: string
{
    case Contract = 'contract';
    case Background = 'background';
    case Certificate = 'certificate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Contract => __('Contrato'),
            self::Background => __('Antecedentes'),
            self::Certificate => __('Certificado'),
            self::Other => __('Otro'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
