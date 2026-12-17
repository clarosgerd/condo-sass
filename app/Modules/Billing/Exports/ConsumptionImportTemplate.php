<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * F4: plantilla de consumos de una cuenta y un mes, con una fila por unidad que recibe cargos y la
 * lectura anterior ya puesta. La primera hoja es la que se importa.
 */
final class ConsumptionImportTemplate implements Export, WithMultipleSheets
{
    /**
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function __construct(private readonly array $rows, private readonly string $account, private readonly string $month) {}

    public function sheets(): array
    {
        return [new ConsumptionImportDataSheet($this->rows), new ConsumptionImportInstructionsSheet($this->account, $this->month)];
    }
}
