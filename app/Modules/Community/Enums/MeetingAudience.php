<?php

declare(strict_types=1);

namespace App\Modules\Community\Enums;

/**
 * MT1 (COM-04): a quién se convoca. Asamblea: los propietarios, la asistencia es por vivienda y hay
 * quórum. Informativa: todos los residentes (también inquilinos), la asistencia es por persona.
 */
enum MeetingAudience: string
{
    case Owners = 'owners';
    case Residents = 'residents';

    public function label(): string
    {
        return match ($this) {
            self::Owners => __('Asamblea de propietarios'),
            self::Residents => __('Reunión informativa'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owners => __('Se convoca a los propietarios. Cuenta una asistencia por vivienda, con quórum.'),
            self::Residents => __('Se convoca a todos los residentes, propietarios e inquilinos. Cuenta cada persona.'),
        };
    }

    public function byUnit(): bool
    {
        return $this === self::Owners;
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $audience) => ['value' => $audience->value, 'label' => $audience->label(), 'description' => $audience->description()], self::cases());
    }
}
