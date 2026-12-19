<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exports;

use App\Modules\Tenancy\Support\UnitImportColumns;
use App\Shared\Import\DataSheet;

/**
 * C6: hoja de datos de la plantilla (o del reporte de errores, con filas). Código y piso van como
 * texto, para que "001" no se vuelva 1.
 */
final class UnitImportDataSheet extends DataSheet
{
    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $before  encabezados antes de las columnas de la plantilla
     * @param  list<string>  $after  encabezados después
     */
    public function __construct(array $rows = [], array $before = [], array $after = [], string $title = 'Viviendas')
    {
        parent::__construct(UnitImportColumns::COLUMNS, ['code', 'floor'], $rows, $before, $after, $title);
    }
}
