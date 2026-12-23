<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * EG2: plantilla de egresos. La primera hoja es la que se importa; la segunda explica cada columna y
 * trae las cuentas y los proveedores del condominio.
 */
final class ExpenseImportTemplate implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [new ExpenseImportDataSheet, new ExpenseImportInstructionsSheet];
    }
}
