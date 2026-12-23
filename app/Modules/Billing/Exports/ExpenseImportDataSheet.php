<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\ExpenseImportColumns;
use App\Shared\Import\DataSheet;

/**
 * EG2: hoja de datos de la plantilla de egresos (o del reporte de errores, con filas). La cuenta, la
 * referencia y los datos de factura van como texto.
 */
final class ExpenseImportDataSheet extends DataSheet
{
    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function __construct(array $rows = [], array $before = [], array $after = [], string $title = 'Egresos')
    {
        parent::__construct(ExpenseImportColumns::COLUMNS, ExpenseImportColumns::TEXT_COLUMNS, $rows, $before, $after, $title);
    }
}
