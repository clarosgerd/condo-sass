<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * E2: plantilla de cuentas. La primera hoja es la que se importa; la segunda explica cada columna.
 */
final class AccountImportTemplate implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [new AccountImportDataSheet, new AccountImportInstructionsSheet];
    }
}
