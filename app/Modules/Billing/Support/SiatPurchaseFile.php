<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Listings\PurchaseBookList;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * @internal RE7 (D-04): el libro de compras listo para el Registro Masivo del SIAT: una hoja con la fila
 * de encabezados de la plantilla, tal cual, y una fila por factura; las 23 columnas, sin título, totales
 * ni columnas propias. Fecha DD/MM/AAAA y montos con dos decimales; NIT, factura y autorización como
 * texto para no perder dígitos. Las facturas que el SIAT rechazaría salen igual y se listan aparte
 * (`issues`) para revisarlas antes de subir.
 *
 * Fuente: siatinfo.impuestos.gob.bo, «Confirmación y registro de compras».
 */
final class SiatPurchaseFile
{
    /** Los encabezados de la plantilla del SIAT, en su orden. */
    public const array HEADERS = [
        'N°', 'ESPECIFICACIÓN', 'NIT PROVEEDOR', 'RAZÓN SOCIAL PROVEEDOR', 'CÓDIGO DE AUTORIZACIÓN', 'NUMERO FACTURA',
        'NÚMERO DUI/DIM', 'FECHA DE FACTURA/DUI/DIM', 'IMPORTE TOTAL COMPRA', 'IMPORTE ICE', 'IMPORTE IEHD', 'IMPORTE IPJ',
        'TASAS', 'OTRO NO SUJETO A CRÉDITO FISCAL', 'IMPORTES EXENTOS', 'IMPORTE COMPRAS GRAVADAS A TASA CERO', 'SUBTOTAL',
        'DESCUENTOS/BONIFICACIONES /REBAJAS SUJETAS AL IVA', 'IMPORTE GIFT CARD', 'IMPORTE BASE CF', 'CRÉDITO FISCAL',
        'TIPO COMPRA', 'CÓDIGO DE CONTROL',
    ];

    /** Columnas (base 0) con montos en centavos. */
    private const array MONEY = [8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20];

    /** Columnas (base 0) enteras. */
    private const array INTEGER = [0, 1, 21];

    /** Columnas (base 0) de identificadores, que van como texto. */
    private const array TEXT = [2, 3, 4, 5, 6, 22];

    /** Hasta dónde llega la fila del libro de compras que es del SIAT; después van el egreso y el detalle. */
    private const int EXPENSE_COLUMN = 23;

    /**
     * Las facturas del rango que el SIAT rechazaría, con el porqué.
     *
     * @return list<array{expense: string, invoice: string|null, problems: list<string>}>
     */
    public static function issues(PurchaseBookList $book): array
    {
        $issues = [];

        foreach ($book->exportRows() as $row) {
            $problems = self::problems($row);

            if ($problems !== []) {
                $issues[] = ['expense' => (string) $row[self::EXPENSE_COLUMN], 'invoice' => self::text($row[5]), 'problems' => $problems];
            }
        }

        return $issues;
    }

    /**
     * @param  list<string|int|CarbonInterface|null>  $row
     * @return list<string>
     */
    public static function problems(array $row): array
    {
        $nit = self::text($row[2]);
        $authorization = self::text($row[4]);
        $invoice = self::text($row[5]);
        $problems = [];

        if ($nit === null) {
            $problems[] = __('Falta el NIT del proveedor.');
        } elseif (preg_match('/^\d{1,12}$/', $nit) !== 1) {
            $problems[] = __('El NIT lleva solo números, hasta 12.');
        }

        if (self::text($row[3]) === null) {
            $problems[] = __('Falta el proveedor (razón social).');
        }

        if ($authorization === null || $authorization === '0') {
            $problems[] = __('Falta el código de autorización o CUF.');
        }

        if ($invoice === null || preg_match('/^\d{1,20}$/', $invoice) !== 1) {
            $problems[] = __('El número de factura lleva solo números, hasta 20.');
        }

        return $problems;
    }

    /** Escribe el archivo y devuelve cuántas facturas lleva. */
    public static function write(PurchaseBookList $book, string $path): int
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Compras');

        foreach (self::HEADERS as $index => $header) {
            $sheet->setCellValueExplicit([$index + 1, 1], $header, 's');
        }

        $line = 1;

        foreach ($book->exportRows() as $row) {
            $line++;

            foreach (array_keys(self::HEADERS) as $index) {
                $value = $row[$index] ?? null;
                $cell = [$index + 1, $line];

                if ($index === 7) {
                    $sheet->setCellValueExplicit($cell, self::date($value), 's');
                } elseif (in_array($index, self::MONEY, true)) {
                    $sheet->setCellValue($cell, round(self::number($value) / 100, 2));
                } elseif (in_array($index, self::INTEGER, true)) {
                    $sheet->setCellValue($cell, self::number($value));
                } else {
                    $sheet->setCellValueExplicit($cell, self::text($value) ?? '', 's');
                }
            }
        }

        $last = max(2, $line);
        foreach (self::MONEY as $index) {
            $sheet->getStyle([$index + 1, 2, $index + 1, $last])->getNumberFormat()->setFormatCode('0.00');
        }
        foreach ([...self::TEXT, 7] as $index) {
            $sheet->getStyle([$index + 1, 2, $index + 1, $last])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        foreach (array_keys(self::HEADERS) as $index) {
            $sheet->getColumnDimensionByColumn($index + 1)->setAutoSize(true);
        }

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $line - 1;
    }

    /** Un monto en centavos o un entero de la fila del libro. */
    private static function number(mixed $value): int
    {
        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);
    }

    /** La fecha de la factura como la pide el SIAT: DD/MM/AAAA. */
    private static function date(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('d/m/Y');
        }

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->format('d/m/Y') : '';
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }
}
