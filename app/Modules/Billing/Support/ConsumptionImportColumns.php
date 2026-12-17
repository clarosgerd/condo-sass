<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Shared\Import\Cells;

/**
 * F4: columnas de la plantilla de consumos. La plantilla, el importador y el reporte de errores
 * salen de acá, así no se desalinean.
 *
 * @internal
 */
final class ConsumptionImportColumns
{
    public const int MAX_ROWS = 1000;

    /** Clave interna → encabezado de la plantilla. */
    public const array COLUMNS = [
        'unit' => 'Unidad',
        'previous' => 'Lectura anterior',
        'current' => 'Lectura actual',
        'amount' => 'Monto',
    ];

    /** Otros encabezados que se aceptan (ya normalizados). */
    private const array ALIASES = [
        'codigo' => 'unit',
        'codigo_de_unidad' => 'unit',
        'vivienda' => 'unit',
        'departamento' => 'unit',
        'anterior' => 'previous',
        'actual' => 'current',
        'lectura' => 'current',
        'importe' => 'amount',
    ];

    public static function keyFor(mixed $heading): ?string
    {
        return Cells::heading($heading, self::COLUMNS, self::ALIASES);
    }
}
