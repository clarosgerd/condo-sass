<?php

declare(strict_types=1);

namespace App\Shared\Export;

/**
 * J1: cómo se escribe una columna. Money va en unidad menor y sale con dos decimales; Date es una
 * fecha sin hora; DateTime se muestra en la zona del condominio. Hours va en minutos y sale en horas
 * con decimales en Excel (para sumar y repartir) y como 7:30 en el PDF.
 */
enum ColumnType
{
    case Text;
    case Integer;
    case Money;
    case Date;
    case DateTime;
    case Hours;
}
