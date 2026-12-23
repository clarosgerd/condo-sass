<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use Carbon\CarbonImmutable;

/**
 * @internal PE1: "hoy" para el personal, que es de la administradora y no de un condominio. Es la fecha
 * de pared de Bolivia, sin zona, para compararla con las fechas de las asignaciones.
 */
final class StaffCalendar
{
    public const string TIMEZONE = 'America/La_Paz';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(self::TIMEZONE)->toDateString());
    }
}
