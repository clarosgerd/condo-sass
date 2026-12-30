<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Carbon\CarbonImmutable;

/**
 * SP7 (doc 22): las fechas de la demo, relativas al mes actual de La Paz, así la demo no envejece
 * (se reinicia el 1.º de cada mes). El mes 0 es el actual, -1 el anterior. Un día que todavía no
 * llegó queda en hoy: al reiniciar el 1.º, lo de este mes pasa ese día y nada queda en el futuro.
 */
final class DemoDates
{
    public const string TIMEZONE = 'America/La_Paz';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /** El 1.º del mes, contando desde el actual. */
    public static function month(int $offset = 0): CarbonImmutable
    {
        return self::today()->startOfMonth()->addMonthsNoOverflow($offset);
    }

    /** "2026-12" */
    public static function ym(int $offset = 0): string
    {
        return self::month($offset)->format('Y-m');
    }

    /** "diciembre" */
    public static function monthName(int $offset = 0): string
    {
        return self::month($offset)->settings(['locale' => 'es'])->translatedFormat('F');
    }

    /** Ese día del mes (el último, si el mes es más corto), nunca después de hoy. */
    public static function day(int $offset, int $day): CarbonImmutable
    {
        $month = self::month($offset);
        $date = $month->setDay(min($day, $month->daysInMonth));

        return $date->greaterThan(self::today()) ? self::today() : $date;
    }
}
