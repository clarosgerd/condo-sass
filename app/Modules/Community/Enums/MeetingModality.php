<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * MT1 (COM-04): virtual (con link), presencial (con lugar) o mixta (las dos cosas).
 */
enum MeetingModality: string
{
    case Virtual = 'virtual';
    case InPerson = 'in_person';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::Virtual => __('Virtual'),
            self::InPerson => __('Presencial'),
            self::Hybrid => __('Mixta'),
        };
    }

    public function hasLink(): bool
    {
        return $this !== self::InPerson;
    }

    public function hasPlace(): bool
    {
        return $this !== self::Virtual;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $modality) => ['value' => $modality->value, 'label' => $modality->label()], self::cases());
    }
}
