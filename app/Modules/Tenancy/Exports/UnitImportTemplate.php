<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * C6: plantilla de importación de viviendas y residentes. La primera hoja es la que se importa;
 * la segunda explica cada columna.
 */
final class UnitImportTemplate implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [new UnitImportDataSheet, new UnitImportInstructionsSheet];
    }
}
