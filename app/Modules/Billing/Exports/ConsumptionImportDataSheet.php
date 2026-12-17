<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\ConsumptionImportColumns;
use App\Shared\Import\DataSheet;

/**
 * F4: hoja de datos de la plantilla de consumos (o del reporte de errores, con filas). La unidad va
 * como texto.
 */
final class ConsumptionImportDataSheet extends DataSheet
{
    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function __construct(array $rows = [], array $before = [], array $after = [], string $title = 'Consumos')
    {
        parent::__construct(ConsumptionImportColumns::COLUMNS, ['unit'], $rows, $before, $after, $title);
    }
}
