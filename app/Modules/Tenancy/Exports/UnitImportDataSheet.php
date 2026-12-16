<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exports;

use App\Modules\Tenancy\Support\UnitImportColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * C6: hoja de datos de la plantilla (o del reporte de errores, con filas). Código y piso van como
 * texto, para que "001" no se vuelva 1.
 */
final class UnitImportDataSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  list<list<string|int|null>>  $rows
     * @param  list<string>  $before  encabezados antes de las columnas de la plantilla
     * @param  list<string>  $after  encabezados después
     */
    public function __construct(
        private readonly array $rows = [],
        private readonly array $before = [],
        private readonly array $after = [],
        private readonly string $title = 'Viviendas',
    ) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [...$this->before, ...array_values(UnitImportColumns::COLUMNS), ...$this->after];
    }

    public function columnFormats(): array
    {
        $formats = [];
        $columns = array_keys(UnitImportColumns::COLUMNS);

        foreach (['code', 'floor'] as $key) {
            $index = count($this->before) + (int) array_search($key, $columns, true) + 1;
            $formats[$this->letter($index)] = NumberFormat::FORMAT_TEXT;
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return $this->title;
    }

    private function letter(int $index): string
    {
        $letter = '';

        while ($index > 0) {
            $index--;
            $letter = chr(65 + $index % 26).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }
}
