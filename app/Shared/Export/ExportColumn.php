<?php

declare(strict_types=1);

namespace App\Shared\Export;

/**
 * J1: una columna de la exportación. Con total, el archivo suma la columna al final. Sin pdf, la
 * columna sale solo en Excel (RE6: el libro de compras del SIAT tiene más columnas que una hoja).
 */
final readonly class ExportColumn
{
    public function __construct(
        public string $label,
        public ColumnType $type = ColumnType::Text,
        public bool $total = false,
        public bool $pdf = true,
    ) {}

    public static function money(string $label, bool $total = true, bool $pdf = true): self
    {
        return new self($label, ColumnType::Money, $total, $pdf);
    }

    /** La misma columna, solo para Excel. */
    public function excelOnly(): self
    {
        return new self($this->label, $this->type, $this->total, false);
    }

    public function isNumeric(): bool
    {
        return in_array($this->type, [ColumnType::Integer, ColumnType::Money, ColumnType::Hours], true);
    }
}
