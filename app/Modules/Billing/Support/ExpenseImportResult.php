<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Shared\Import\Cells;

/**
 * EG2 (EGR-05): resultado de importar egresos: cuántos se registraron y por cuánto, y las filas que
 * no se importaron con sus motivos.
 *
 * @internal
 */
final class ExpenseImportResult
{
    public int $created = 0;

    public int $amount = 0;

    /** @var list<array{row: int, values: array<string, string|null>, messages: list<string>}> */
    public array $errors = [];

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $messages
     */
    public function fail(int $row, array $values, array $messages): void
    {
        $this->errors[] = [
            'row' => $row,
            'values' => array_map(fn (mixed $value) => Cells::text($value), $values),
            'messages' => $messages,
        ];
    }

    /**
     * @return array{created: int, amount: int, rows_imported: int, rows_failed: int}
     */
    public function summary(): array
    {
        return [
            'created' => $this->created,
            'amount' => $this->amount,
            'rows_imported' => $this->created,
            'rows_failed' => count($this->errors),
        ];
    }
}
