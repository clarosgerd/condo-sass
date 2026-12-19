<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\AccountImportColumns;
use App\Shared\Import\DataSheet;

/**
 * E2: hoja de datos de la plantilla de cuentas (o del reporte de errores, con filas). El código va
 * como texto.
 */
final class AccountImportDataSheet extends DataSheet
{
    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function __construct(array $rows = [], array $before = [], array $after = [], string $title = 'Cuentas')
    {
        parent::__construct(AccountImportColumns::COLUMNS, ['code'], $rows, $before, $after, $title);
    }
}
