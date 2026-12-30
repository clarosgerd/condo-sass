<?php

declare(strict_types=1);

use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Support\Recurrence;
use Carbon\CarbonImmutable;

/*
 * RC1 (TAR-12): las fechas de una tarea recurrente salen siempre de la regla.
 */

$day = fn (string $date): CarbonImmutable => CarbonImmutable::parse($date, 'UTC');
$dates = fn (array $list): array => array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $list);

it('diaria: todos los días o de lunes a viernes', function () use ($day, $dates) {
    // 2026-12-24 es jueves.
    $all = new Recurrence(RecurrenceFrequency::Daily, 1, [], null, $day('2026-12-24'));
    $workdays = new Recurrence(RecurrenceFrequency::Daily, 1, Recurrence::WORKDAYS, null, $day('2026-12-24'));

    expect($dates($all->between($day('2026-12-24'), $day('2026-12-28'))))->toBe(['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-28'])
        ->and($dates($workdays->between($day('2026-12-24'), $day('2026-12-29'))))->toBe(['2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29'])
        ->and($workdays->nextFrom($day('2026-12-26'))?->toDateString())->toBe('2026-12-28');
});

it('semanal: los días elegidos, cada N semanas desde la semana de arranque', function () use ($day, $dates) {
    // Arranca el jueves 24: esa semana cuenta, aunque el lunes ya pasó.
    $biweekly = new Recurrence(RecurrenceFrequency::Weekly, 2, [4, 1], null, $day('2026-12-24'));

    expect($biweekly->weekdays)->toBe([1, 4])
        ->and($dates($biweekly->between($day('2026-12-01'), $day('2027-01-24'))))->toBe(['2026-12-24', '2027-01-04', '2027-01-07', '2027-01-18', '2027-01-21'])
        // La semana del 28 no toca: la próxima es la del 4 de enero.
        ->and($biweekly->nextFrom($day('2026-12-25'))?->toDateString())->toBe('2027-01-04')
        ->and($biweekly->matches($day('2027-01-07')))->toBeTrue()
        ->and($biweekly->matches($day('2026-12-31')))->toBeFalse();

    // El caso de la referencia: una semanal de martes nunca cae en viernes.
    $tuesdays = new Recurrence(RecurrenceFrequency::Weekly, 1, [2], null, $day('2026-12-01'));
    expect($tuesdays->nextFrom($day('2026-12-25'))?->toDateString())->toBe('2026-12-29');
});

it('semanal cada 12 semanas encuentra la próxima', function () use ($day) {
    $rare = new Recurrence(RecurrenceFrequency::Weekly, 12, [7], null, $day('2026-12-21'));

    expect($rare->nextFrom($day('2026-12-28'))?->toDateString())->toBe('2027-03-21');
});

it('mensual: el día elegido cada N meses; si el mes no lo tiene, el último', function () use ($day, $dates) {
    $endOfMonth = new Recurrence(RecurrenceFrequency::Monthly, 1, [], 31, $day('2026-12-01'));
    $semiannual = new Recurrence(RecurrenceFrequency::Monthly, 6, [], 10, $day('2026-12-24'));
    $quarterly = new Recurrence(RecurrenceFrequency::Monthly, 3, [], 29, $day('2027-11-15'));

    expect($dates($endOfMonth->between($day('2026-12-01'), $day('2027-04-30'))))->toBe(['2026-12-31', '2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'])
        // Arranca el 24: el 10 de diciembre ya pasó, la primera es en junio.
        ->and($dates($semiannual->between($day('2026-12-01'), $day('2027-12-31'))))->toBe(['2027-06-10', '2027-12-10'])
        // Febrero de 2028 es bisiesto: tiene el 29.
        ->and($dates($quarterly->between($day('2027-11-01'), $day('2028-08-31'))))->toBe(['2027-11-29', '2028-02-29', '2028-05-29', '2028-08-29']);
});

it('no da fechas antes del arranque ni después del final', function () use ($day, $dates) {
    $rule = new Recurrence(RecurrenceFrequency::Weekly, 1, [1], null, $day('2027-01-01'), $day('2027-01-20'));

    expect($rule->nextFrom($day('2026-12-01'))?->toDateString())->toBe('2027-01-04')
        ->and($dates($rule->between($day('2026-12-01'), $day('2027-12-31'))))->toBe(['2027-01-04', '2027-01-11', '2027-01-18'])
        ->and($rule->nextFrom($day('2027-01-19')))->toBeNull();
});

it('trabaja con días de calendario, sin importar la hora ni la zona', function () use ($day) {
    $rule = new Recurrence(RecurrenceFrequency::Weekly, 1, [4], null, $day('2026-12-01'));
    // Jueves 24 a las 21:00 en La Paz: en UTC ya es viernes, pero el día es el jueves.
    $lateInLaPaz = CarbonImmutable::parse('2026-12-24 21:00', 'America/La_Paz');

    expect($rule->nextFrom($lateInLaPaz)?->toDateString())->toBe('2026-12-24')
        ->and($rule->matches($lateInLaPaz))->toBeTrue();
});
