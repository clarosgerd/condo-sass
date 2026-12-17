<?php

declare(strict_types=1);

namespace App\Shared\Import;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Hoja de datos de una plantilla de importación, o del reporte de errores (con filas y las
 * columnas "Fila" y "Errores" a los costados). Las columnas de texto se formatean como texto, para
 * que "001" no se vuelva 1.
 */
class DataSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  array<string, string>  $columns  clave → encabezado
     * @param  list<string>  $textColumns  claves que van como texto
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $before  encabezados antes de las columnas
     * @param  list<string>  $after  encabezados después
     */
    public function __construct(
        private readonly array $columns,
        private readonly array $textColumns,
        private readonly array $rows,
        private readonly array $before,
        private readonly array $after,
        private readonly string $title,
    ) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [...$this->before, ...array_values($this->columns), ...$this->after];
    }

    public function columnFormats(): array
    {
        $formats = [];
        $keys = array_keys($this->columns);

        foreach ($this->textColumns as $key) {
            $index = count($this->before) + (int) array_search($key, $keys, true) + 1;
            $formats[self::letter($index)] = NumberFormat::FORMAT_TEXT;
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

    /**
     * Filas del reporte de errores: "Fila", las columnas en orden y "Errores".
     *
     * @param  array<string, string>  $columns
     * @param  list<array{row: int, values: array<string, string|null>, messages: list<string>}>  $errors
     * @return list<list<string|int|null>>
     */
    public static function errorRows(array $columns, array $errors): array
    {
        return array_map(fn (array $error) => [
            $error['row'],
            ...array_map(fn (string $key) => $error['values'][$key] ?? null, array_keys($columns)),
            implode(' ', $error['messages']),
        ], $errors);
    }

    private static function letter(int $index): string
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
