<?php

declare(strict_types=1);

namespace App\Modules\Exports\Support;

use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Export\ExportFormat;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * @internal J1: escribe un Exportable a Excel o PDF. Arriba van el condominio, el título, los
 * filtros aplicados y cuándo se generó; después la tabla y, al final, los totales de las columnas
 * que los piden. Excel lleva números y fechas de verdad (se pueden sumar y ordenar); el PDF, el
 * texto ya formateado.
 */
final class ExportWriter
{
    /** Más filas que esto en PDF no se leen ni se imprimen: para eso está Excel. */
    public const int PDF_MAX_ROWS = 5_000;

    /** El tope de filas en PDF (config exports.pdf_max_rows, para pruebas). */
    public static function pdfMaxRows(): int
    {
        return (int) config('exports.pdf_max_rows', self::PDF_MAX_ROWS);
    }

    /**
     * @param  array{name: string, currency: string, timezone: string}  $condominium
     */
    public function write(Exportable $export, ExportFormat $format, string $path, array $condominium): int
    {
        $generatedAt = CarbonImmutable::now($condominium['timezone']);
        $columns = $export->exportColumns();

        return match ($format) {
            ExportFormat::Xlsx => $this->xlsx($export, $columns, $path, $condominium, $generatedAt),
            ExportFormat::Pdf => $this->pdf($export, $columns, $path, $condominium, $generatedAt),
        };
    }

    /**
     * @param  list<ExportColumn>  $columns
     * @param  array{name: string, currency: string, timezone: string}  $condominium
     */
    private function xlsx(Exportable $export, array $columns, string $path, array $condominium, CarbonImmutable $generatedAt): int
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle($export->exportTitle())->setCreator($condominium['name']);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $export->exportTitle()) ?? 'Datos', 0, 31));

        $sheet->setCellValue('A1', $condominium['name'].' · '.$export->exportTitle());
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', self::filtersLine($export));
        $sheet->setCellValue('A3', __('Generado el :at', ['at' => $generatedAt->format('d/m/Y H:i')]));
        $sheet->getStyle('A2:A3')->getFont()->getColor()->setRGB('6B7280');

        $header = 5;
        foreach ($columns as $index => $column) {
            $sheet->setCellValue([$index + 1, $header], $column->label);
        }
        $last = count($columns);
        $sheet->getStyle([1, $header, $last, $header])->getFont()->setBold(true);
        $sheet->getStyle([1, $header, $last, $header])->getBorders()->getBottom()->setBorderStyle('thin');

        $row = $header;
        foreach ($export->exportRows() as $values) {
            $row++;
            foreach ($columns as $index => $column) {
                $value = $values[$index] ?? null;
                $cell = $sheet->getCell([$index + 1, $row]);

                match ($column->type) {
                    ColumnType::Money => $value === null ? null : $cell->setValue(self::number($value) / 100),
                    ColumnType::Integer => $value === null ? null : $cell->setValue(self::number($value)),
                    ColumnType::Hours => $value === null ? null : $cell->setValue(round(self::number($value) / 60, 2)),
                    ColumnType::Date, ColumnType::DateTime => ($date = self::date($value, $column->type, $condominium['timezone'])) === null
                        ? null
                        : $cell->setValue(ExcelDate::PHPToExcel($date->format('Y-m-d H:i:s'))),
                    ColumnType::Text => $cell->setValueExplicit($value === null ? '' : (string) $value),
                };
            }
        }

        $rows = $row - $header;

        foreach ($columns as $index => $column) {
            $format = match ($column->type) {
                ColumnType::Money => '#,##0.00',
                ColumnType::Integer => '0',
                ColumnType::Hours => '0.00',
                ColumnType::Date => 'dd/mm/yyyy',
                ColumnType::DateTime => 'dd/mm/yyyy hh:mm',
                ColumnType::Text => NumberFormat::FORMAT_TEXT,
            };
            $sheet->getStyle([$index + 1, $header + 1, $index + 1, max($header + 1, $row + 1)])->getNumberFormat()->setFormatCode($format);
            $sheet->getColumnDimensionByColumn($index + 1)->setAutoSize(true);

            if ($column->total && $rows > 0) {
                $letter = $sheet->getCell([$index + 1, $header])->getColumn();
                $sheet->setCellValue([$index + 1, $row + 1], "=SUM({$letter}".($header + 1).":{$letter}{$row})");
                $sheet->getStyle([$index + 1, $row + 1])->getFont()->setBold(true);
            }
        }

        if ($rows > 0 && self::hasTotals($columns)) {
            $sheet->setCellValue([1, $row + 1], __('Total'));
            $sheet->getStyle([1, $row + 1])->getFont()->setBold(true);
        }

        $sheet->setAutoFilter([1, $header, $last, max($header, $row)]);
        $sheet->freezePane([1, $header + 1]);

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $rows;
    }

    /**
     * @param  list<ExportColumn>  $columns
     * @param  array{name: string, currency: string, timezone: string}  $condominium
     */
    private function pdf(Exportable $export, array $columns, string $path, array $condominium, CarbonImmutable $generatedAt): int
    {
        // Las columnas solo para Excel no entran; los índices siguen siendo los de la fila completa.
        $shown = array_filter($columns, fn (ExportColumn $column): bool => $column->pdf);
        $rows = [];
        $totals = array_fill(0, count($columns), 0);

        foreach ($export->exportRows() as $values) {
            $line = [];
            foreach ($shown as $index => $column) {
                $value = $values[$index] ?? null;

                if ($column->total && $value !== null) {
                    $totals[$index] += self::number($value);
                }

                $line[] = $this->text($value, $column, $condominium);
            }
            $rows[] = $line;
        }

        $columns = array_values($shown);
        $totals = array_values(array_intersect_key($totals, $shown));

        $footer = self::hasTotals($columns) && $rows !== []
            ? array_map(fn (ExportColumn $column, int $index): string => $column->total
                ? $this->text($totals[$index], $column, $condominium)
                : ($index === 0 ? __('Total') : ''), $columns, array_keys($columns))
            : null;

        Pdf::loadView('exports::table', [
            'condominium' => $condominium['name'],
            'title' => $export->exportTitle(),
            'filters' => self::filtersLine($export),
            'generatedAt' => $generatedAt->format('d/m/Y H:i'),
            'columns' => $columns,
            'rows' => $rows,
            'footer' => $footer,
        ])->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait')->save($path);

        return count($rows);
    }

    /**
     * @param  array{name: string, currency: string, timezone: string}  $condominium
     */
    private function text(string|int|CarbonInterface|null $value, ExportColumn $column, array $condominium): string
    {
        if ($value === null) {
            return '';
        }

        return match ($column->type) {
            ColumnType::Money => Money::format(self::number($value), $condominium['currency']),
            ColumnType::Integer => (string) self::number($value),
            ColumnType::Hours => sprintf('%d:%02d', intdiv(self::number($value), 60), abs(self::number($value)) % 60),
            ColumnType::Date => self::date($value, $column->type, $condominium['timezone'])?->format('d/m/Y') ?? '',
            ColumnType::DateTime => self::date($value, $column->type, $condominium['timezone'])?->format('d/m/Y H:i') ?? '',
            ColumnType::Text => (string) $value,
        };
    }

    /** Un monto (en unidad menor) o un entero. */
    private static function number(string|int|CarbonInterface $value): int
    {
        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);
    }

    /** Una fecha sin hora es de calendario (no se mueve de zona); una con hora se muestra en la del condominio. */
    private static function date(string|int|CarbonInterface|null $value, ColumnType $type, string $timezone): ?CarbonImmutable
    {
        if ($value === null || $value === '' || is_int($value)) {
            return null;
        }

        $date = $value instanceof CarbonInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse($value);

        return $type === ColumnType::DateTime ? $date->setTimezone($timezone) : $date;
    }

    private static function filtersLine(Exportable $export): string
    {
        $filters = $export->exportFilters();

        return $filters === [] ? __('Sin filtros: todas las filas.') : __('Filtros: :filters', ['filters' => implode(' · ', $filters)]);
    }

    /**
     * @param  list<ExportColumn>  $columns
     */
    private static function hasTotals(array $columns): bool
    {
        return array_filter($columns, fn (ExportColumn $column) => $column->total) !== [];
    }
}
