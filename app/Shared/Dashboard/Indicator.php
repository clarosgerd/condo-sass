<?php

declare(strict_types=1);

namespace App\Shared\Dashboard;

/**
 * RE1 (REP-01): un número del panel, con el listado que lo explica.
 *
 * - `group`: `money` (cobranza), `today` (lo de hoy) o `pending` (lo que espera a la administración).
 * - `format`: `money` (centavos), `count` o `percent` (0 a 100). `value` null: no hay con qué calcularlo.
 * - `tone`: `neutral`, `good`, `warning` o `danger`, para el color.
 */
final readonly class Indicator
{
    public function __construct(
        public string $key,
        public string $group,
        public string $label,
        public ?int $value,
        public string $format = 'count',
        public ?string $hint = null,
        public ?string $href = null,
        public string $tone = 'neutral',
        public int $order = 100,
    ) {}

    /** @return array{key: string, group: string, label: string, value: int|null, format: string, hint: string|null, href: string|null, tone: string} */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'group' => $this->group,
            'label' => $this->label,
            'value' => $this->value,
            'format' => $this->format,
            'hint' => $this->hint,
            'href' => $this->href,
            'tone' => $this->tone,
        ];
    }
}
