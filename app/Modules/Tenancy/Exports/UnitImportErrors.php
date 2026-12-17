<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exports;

use App\Modules\Tenancy\Support\UnitImportColumns;
use App\Shared\Import\DataSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * C5: reporte de las filas que no se importaron. Tiene las columnas de la plantilla entre "Fila" y
 * "Errores": se corrige y se vuelve a subir tal cual (el importador ignora esas dos columnas).
 */
final class UnitImportErrors implements Export, WithMultipleSheets
{
    /**
     * @param  list<array{row: int, values: array<string, string|null>, messages: list<string>}>  $errors
     */
    public function __construct(private readonly array $errors) {}

    public function sheets(): array
    {
        $rows = DataSheet::errorRows(UnitImportColumns::COLUMNS, $this->errors);

        return [new UnitImportDataSheet($rows, [__('Fila')], [__('Errores')], __('Errores'))];
    }
}
