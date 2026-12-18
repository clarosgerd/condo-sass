<?php

declare(strict_types=1);

namespace App\Shared\Export;

/**
 * J1: cómo se escribe una columna. Money va en unidad menor y sale con dos decimales; Date es una
 * fecha sin hora; DateTime se muestra en la zona del condominio.
 */
enum ColumnType
{
    case Text;
    case Integer;
    case Money;
    case Date;
    case DateTime;
}
