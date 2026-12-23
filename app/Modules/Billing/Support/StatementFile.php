<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Shared\Import\Cells;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Facades\Excel;

/**
 * @internal CO1 (CON-01): lee el extracto (xlsx, xls o csv; la primera hoja) como una grilla y saca
 * sus movimientos con un mapeo de columnas.
 *
 * - Una fila sin fecha, o con algo que no es fecha y sin montos, se saltea: son los títulos, los
 *   saldos y los totales que los bancos ponen arriba y abajo.
 * - Una fila con fecha que no se entiende o con un monto que no se lee es un error, con la fila.
 * - Una fila con monto cero (débito y crédito vacíos) se saltea.
 *
 * @phpstan-type Line array{row: int, posted_on: string, description: string, reference: string|null, amount: int, balance: int|null}
 */
final class StatementFile
{
    public const int MAX_ROWS = 5000;

    public const int PREVIEW_ROWS = 25;

    /**
     * Las filas de la primera hoja, tal como vienen.
     *
     * @return list<list<mixed>>
     */
    public static function grid(string $path, string $disk = ReceiptFiles::DISK): array
    {
        $delimiter = self::delimiter($path, $disk);
        $import = new class($delimiter) implements Import, WithCalculatedFormulas, WithCustomCsvSettings
        {
            public function __construct(private readonly string $delimiter) {}

            /** @return array<string, mixed> */
            public function getCsvSettings(): array
            {
                return ['delimiter' => $this->delimiter, 'input_encoding' => 'UTF-8'];
            }
        };

        $sheets = Excel::toArray($import, $path, $disk);
        $rows = array_values($sheets)[0] ?? [];

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('El archivo tiene más de :max filas. Bajá un extracto más corto.', ['max' => self::MAX_ROWS])]);
        }

        return array_values(array_map(fn (array $row): array => array_values($row), $rows));
    }

    /**
     * Los movimientos del extracto con ese mapeo, o los errores por fila.
     *
     * @param  list<list<mixed>>  $grid
     * @return array{lines: list<Line>, errors: list<string>}
     */
    public static function parse(array $grid, StatementMapping $mapping): array
    {
        $at = fn (array $row, ?string $column): mixed => $column === null ? null : ($row[StatementMapping::index($column)] ?? null);
        $lines = [];
        $errors = [];

        foreach (array_slice($grid, $mapping->firstRow - 1, null, true) as $offset => $row) {
            $number = $offset + 1;
            $rawDate = $at($row, $mapping->date);

            if (Cells::text($rawDate) === null) {
                continue;
            }

            $amounts = $mapping->amounts === 'signed'
                ? [self::money($at($row, $mapping->amount), $mapping->decimal)]
                : [self::money($at($row, $mapping->credit), $mapping->decimal), self::money($at($row, $mapping->debit), $mapping->decimal)];
            $date = self::date($rawDate);

            if ($date === null) {
                // Sin montos es un título o un encabezado repetido: se saltea. Con un monto, es un error.
                if (array_filter($amounts, 'is_int') !== []) {
                    $errors[] = __('Fila :row: «:value» no es una fecha.', ['row' => $number, 'value' => Cells::text($rawDate)]);
                }

                continue;
            }

            if (in_array(false, $amounts, true)) {
                $errors[] = __('Fila :row: un monto no se puede leer.', ['row' => $number]);

                continue;
            }

            $amount = $mapping->amounts === 'signed'
                ? (int) $amounts[0]
                : (int) $amounts[0] - abs((int) $amounts[1]);

            if ($amount === 0) {
                continue;
            }

            $balance = $mapping->balance === null ? null : self::money($at($row, $mapping->balance), $mapping->decimal);
            $description = Cells::text($at($row, $mapping->description));

            $lines[] = [
                'row' => $number,
                'posted_on' => $date,
                'description' => mb_substr($description ?? '—', 0, 500),
                'reference' => ($reference = Cells::text($at($row, $mapping->reference))) === null ? null : mb_substr($reference, 0, 100),
                'amount' => $amount,
                'balance' => is_int($balance) ? $balance : null,
            ];
        }

        return ['lines' => $lines, 'errors' => $errors];
    }

    /**
     * Un monto en centavos. null si la celda está vacía; false si no se entiende. Acepta números de
     * Excel y texto como "1.234,56", "1,234.56", "Bs 150", "(150,00)" o "150,00-".
     */
    public static function money(mixed $value, string $decimal): int|false|null
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }

        $text = Cells::text($value);

        if ($text === null) {
            return null;
        }

        $negative = str_starts_with($text, '(') && str_ends_with($text, ')') || str_ends_with($text, '-') || str_starts_with($text, '-');
        $text = (string) preg_replace('/[^0-9.,]/', '', $text);

        if ($text === '') {
            return false;
        }

        $text = $decimal === ','
            ? str_replace(',', '.', str_replace('.', '', $text))
            : str_replace(',', '', $text);

        if (preg_match('/^\d+(\.\d{1,2})?$/', $text) !== 1) {
            return false;
        }

        $cents = (int) round(((float) $text) * 100);

        return $negative ? -$cents : $cents;
    }

    /** Una fecha (sin la hora, si la trae) como AAAA-MM-DD, o null si no lo es. */
    private static function date(mixed $value): ?string
    {
        if (is_string($value)) {
            $value = explode(' ', trim($value))[0];
        }

        $date = Cells::date($value);

        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date >= '2000-01-01' && $date <= '2100-12-31' ? $date : null;
    }

    /** Los CSV de los bancos de acá suelen venir con punto y coma. */
    private static function delimiter(string $path, string $disk): string
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'csv') {
            return ',';
        }

        $head = substr((string) Storage::disk($disk)->get($path), 0, 4096);

        return substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
    }
}
