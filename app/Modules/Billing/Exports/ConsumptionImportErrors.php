<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\ConsumptionImportColumns;
use App\Shared\Import\DataSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * F4: filas de consumos que no se importaron, con las columnas de la plantilla entre "Fila" y
 * "Errores": se corrigen y se vuelven a subir tal cual.
 */
final class ConsumptionImportErrors implements Export, WithMultipleSheets
{
    /**
     * @param  list<array{row: int, values: array<string, string|null>, messages: list<string>}>  $errors
     */
    public function __construct(private readonly array $errors) {}

    public function sheets(): array
    {
        $rows = DataSheet::errorRows(ConsumptionImportColumns::COLUMNS, $this->errors);

        return [new ConsumptionImportDataSheet($rows, [__('Fila')], [__('Errores')], __('Errores'))];
    }
}
