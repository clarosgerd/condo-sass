<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Enums\RecurrenceFrequency;
use Carbon\CarbonImmutable;

/**
 * RC1 (TAR-12): la regla de una tarea recurrente y sus fechas. La próxima fecha se calcula siempre
 * desde acá; no se guarda (criterio de TAR-12).
 *
 * - Diaria: todos los días, o solo de lunes a viernes.
 * - Semanal: los días elegidos, cada N semanas contadas desde la semana de arranque.
 * - Mensual: el día elegido, cada N meses contados desde el mes de arranque; si el mes no tiene ese
 *   día, el último del mes.
 *
 * Ninguna fecha cae antes del arranque ni después del final. Trabaja con días de calendario: la hora y
 * la zona de lo que recibe no cuentan, y lo que devuelve es el día a las 00:00 UTC.
 */
final readonly class Recurrence
{
    public const array WORKDAYS = [1, 2, 3, 4, 5];

    public const int MAX_INTERVAL = 12;

    /** @var list<int> */
    public array $weekdays;

    public CarbonImmutable $startsOn;

    public ?CarbonImmutable $endsOn;

    /**
     * @param  list<int>  $weekdays  ISO: 1 = lunes … 7 = domingo. En la diaria, vacío = todos los días.
     */
    public function __construct(
        public RecurrenceFrequency $frequency,
        public int $interval,
        array $weekdays,
        public ?int $monthDay,
        CarbonImmutable $startsOn,
        ?CarbonImmutable $endsOn = null,
    ) {
        $days = array_values(array_unique($weekdays));
        sort($days);
        $this->weekdays = $days;
        $this->startsOn = self::day($startsOn);
        $this->endsOn = $endsOn === null ? null : self::day($endsOn);
    }

    /** El mismo día de calendario, a las 00:00 UTC. */
    public static function day(CarbonImmutable $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString(), 'UTC');
    }

    /** La primera fecha desde $from (incluida), o null si la regla ya terminó. */
    public function nextFrom(CarbonImmutable $from): ?CarbonImmutable
    {
        $day = self::day($from)->max($this->startsOn);

        $next = match ($this->frequency) {
            RecurrenceFrequency::Monthly => $this->nextMonthly($day),
            default => $this->nextByDay($day),
        };

        return $next === null || ($this->endsOn !== null && $next->gt($this->endsOn)) ? null : $next;
    }

    /**
     * Las fechas entre $from y $to, las dos incluidas.
     *
     * @return list<CarbonImmutable>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, int $limit = 400): array
    {
        $dates = [];
        $next = $this->nextFrom($from);

        $last = self::day($to);

        while ($next !== null && $next->lte($last) && count($dates) < $limit) {
            $dates[] = $next;
            $next = $this->nextFrom($next->addDay());
        }

        return $dates;
    }

    public function matches(CarbonImmutable $day): bool
    {
        return $this->nextFrom($day)?->toDateString() === $day->toDateString();
    }

    /** «Cada 2 semanas: lunes y jueves», para la lista. */
    public function describe(): string
    {
        return match ($this->frequency) {
            RecurrenceFrequency::Daily => $this->weekdays === self::WORKDAYS ? __('De lunes a viernes') : __('Todos los días'),
            RecurrenceFrequency::Weekly => ($this->interval === 1 ? __('Cada semana') : __('Cada :n semanas', ['n' => $this->interval]))
                .': '.self::join(array_map(fn (int $day): string => self::dayName($day), $this->weekdays)),
            RecurrenceFrequency::Monthly => ($this->interval === 1 ? __('Cada mes') : __('Cada :n meses', ['n' => $this->interval]))
                .': '.($this->monthDay >= 29 ? __('el :day o el último día', ['day' => $this->monthDay]) : __('el día :day', ['day' => $this->monthDay])),
        };
    }

    public static function dayName(int $day): string
    {
        return match ($day) {
            1 => __('lunes'), 2 => __('martes'), 3 => __('miércoles'), 4 => __('jueves'),
            5 => __('viernes'), 6 => __('sábado'), default => __('domingo'),
        };
    }

    private function nextByDay(CarbonImmutable $day): ?CarbonImmutable
    {
        // Semanal cada 12 semanas: a lo sumo 12 semanas más una.
        for ($i = 0; $i < 7 * (self::MAX_INTERVAL + 1); $i++) {
            $candidate = $day->addDays($i);

            if ($this->dayMatches($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function dayMatches(CarbonImmutable $day): bool
    {
        if ($this->frequency === RecurrenceFrequency::Daily) {
            return $this->weekdays === [] || in_array($day->dayOfWeekIso, $this->weekdays, true);
        }

        $weeks = intdiv((int) $this->startsOn->startOfWeek()->diffInDays($day->startOfWeek(), true), 7);

        return $weeks % $this->interval === 0 && in_array($day->dayOfWeekIso, $this->weekdays, true);
    }

    private function nextMonthly(CarbonImmutable $day): ?CarbonImmutable
    {
        $month = $day->startOfMonth();
        $offset = self::monthIndex($month) - self::monthIndex($this->startsOn);
        $month = $month->addMonths((($this->interval - $offset % $this->interval) % $this->interval));

        // A lo sumo dos vueltas: la de este mes ya pasó, la siguiente sirve.
        for ($i = 0; $i < 2; $i++) {
            $candidate = $month->day(min((int) $this->monthDay, $month->daysInMonth));

            if ($candidate->gte($day)) {
                return $candidate;
            }

            $month = $month->addMonths($this->interval);
        }

        return null;
    }

    private static function monthIndex(CarbonImmutable $date): int
    {
        return $date->year * 12 + $date->month;
    }

    /**
     * @param  list<string>  $items
     */
    private static function join(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' '.__('y').' '.$last;
    }
}
