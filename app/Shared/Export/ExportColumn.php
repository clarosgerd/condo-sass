<?php

declare(strict_types=1);

namespace App\Shared\Export;

/**
 * J1: una columna de la exportación. Con total, el archivo suma la columna al final.
 */
final readonly class ExportColumn
{
    public function __construct(
        public string $label,
        public ColumnType $type = ColumnType::Text,
        public bool $total = false,
    ) {}

    public static function money(string $label, bool $total = true): self
    {
        return new self($label, ColumnType::Money, $total);
    }

    public function isNumeric(): bool
    {
        return in_array($this->type, [ColumnType::Integer, ColumnType::Money, ColumnType::Hours], true);
    }
}
