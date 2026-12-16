<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * C5: resultado de una importación: cuántas viviendas y residentes se crearon o cambiaron, y las
 * filas que no se importaron con sus motivos.
 *
 * @internal
 */
final class UnitImportResult
{
    public int $unitsCreated = 0;

    public int $unitsUpdated = 0;

    public int $residentsAdded = 0;

    public int $residentsUpdated = 0;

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
            'values' => array_map(fn (mixed $value) => UnitImportColumns::text($value), $values),
            'messages' => $messages,
        ];
    }

    /**
     * @return array{units_created: int, units_updated: int, residents_added: int, residents_updated: int, rows_imported: int, rows_failed: int}
     */
    public function summary(): array
    {
        return [
            'units_created' => $this->unitsCreated,
            'units_updated' => $this->unitsUpdated,
            'residents_added' => $this->residentsAdded,
            'residents_updated' => $this->residentsUpdated,
            'rows_imported' => $this->rowsImported,
            'rows_failed' => count($this->errors),
        ];
    }
}
