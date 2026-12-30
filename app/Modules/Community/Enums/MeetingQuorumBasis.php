<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * MT1 (COM-04): sobre qué se mide el quórum de una asamblea: viviendas presentes o alícuota presente.
 */
enum MeetingQuorumBasis: string
{
    case Units = 'units';
    case Aliquot = 'aliquot';

    public function label(): string
    {
        return match ($this) {
            self::Units => __('Por viviendas'),
            self::Aliquot => __('Por alícuota'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $basis) => ['value' => $basis->value, 'label' => $basis->label()], self::cases());
    }
}
