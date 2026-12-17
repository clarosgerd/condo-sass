<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Shared\Import\Cells;

/**
 * E2: resultado de importar cuentas: cuántas se crearon o cambiaron, y las filas que no se
 * importaron con sus motivos.
 *
 * @internal
 */
final class AccountImportResult
{
    public int $created = 0;

    public int $updated = 0;

    public int $rowsImported = 0;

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
     * @return array{created: int, updated: int, rows_imported: int, rows_failed: int}
     */
    public function summary(): array
    {
        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'rows_imported' => $this->rowsImported,
            'rows_failed' => count($this->errors),
        ];
    }
}
