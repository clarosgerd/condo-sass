<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Carbon\CarbonImmutable;

/**
 * RS3 (RES-02): el calendario de un área en vista día, semana o mes. Todo va ya en la hora del
 * condominio: los días de la grilla, las horas que se muestran, y cada reserva o bloqueo cortado por día
 * (un bloqueo de tres días son tres tramos). El navegador solo dibuja.
 */
final class BuildReservationCalendar
{
    public const array VIEWS = ['day', 'week', 'month'];

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
    ) {}

    /**
     * @param  'day'|'week'|'month'  $view
     * @return array{view: string, date: string, today: string, prev: string, next: string, days: list<array{date: string, in_range: bool}>, hours: array{from: int, to: int}, items: list<array<string, mixed>>}
     */
    public function handle(Amenity $amenity, string $view, ?string $date): array
    {
        $timezone = $this->condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $anchor = $this->parse($date, $timezone) ?? $today;

        [$from, $to, $prev, $next, $rangeFrom, $rangeTo] = match ($view) {
            'day' => [$anchor, $anchor->addDay(), $anchor->subDay(), $anchor->addDay(), $anchor, $anchor->addDay()],
            'week' => [
                $anchor->startOfWeek(CarbonImmutable::MONDAY), $anchor->startOfWeek(CarbonImmutable::MONDAY)->addWeek(),
                $anchor->subWeek(), $anchor->addWeek(),
                $anchor->startOfWeek(CarbonImmutable::MONDAY), $anchor->startOfWeek(CarbonImmutable::MONDAY)->addWeek(),
            ],
            'month' => [
                $anchor->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $anchor->endOfMonth()->startOfDay()->startOfWeek(CarbonImmutable::MONDAY)->addWeek(),
                $anchor->startOfMonth()->subMonth(), $anchor->startOfMonth()->addMonth(),
                $anchor->startOfMonth(), $anchor->startOfMonth()->addMonth(),
            ],
        };

        $days = [];
        for ($day = $from; $day->lessThan($to); $day = $day->addDay()) {
            $days[] = ['date' => $day->toDateString(), 'in_range' => $day->greaterThanOrEqualTo($rangeFrom) && $day->lessThan($rangeTo)];
        }

        $reservations = Reservation::query()->holding()->where('amenity_id', $amenity->id)
            ->overlapping($from->utc(), $to->utc())->with('requester:id,name')->orderBy('starts_at')->get();
        $blocks = AmenityBlock::query()->where('amenity_id', $amenity->id)
            ->overlapping($from->utc(), $to->utc())->orderBy('starts_at')->get();
        $described = $this->units->handle(array_values(array_unique($reservations->map(fn (Reservation $reservation): int => $reservation->unit_id)->all())));

        $items = [];
        foreach ($blocks as $block) {
            foreach ($this->split($block->starts_at->toImmutable(), $block->ends_at->toImmutable(), $from, $to, $timezone) as $segment) {
                $items[] = [...$segment, 'kind' => 'block', 'id' => $block->id, 'label' => $block->reason, 'status' => null, 'detail' => null];
            }
        }
        foreach ($reservations as $reservation) {
            foreach ($this->split($reservation->starts_at->toImmutable(), $reservation->ends_at->toImmutable(), $from, $to, $timezone) as $segment) {
                $items[] = [
                    ...$segment,
                    'kind' => 'reservation',
                    'id' => $reservation->id,
                    'label' => $described[$reservation->unit_id]['code'] ?? '—',
                    'status' => $reservation->status->value,
                    'detail' => $reservation->note,
                ];
            }
        }
        usort($items, fn (array $a, array $b): int => [$a['date'], $a['start']] <=> [$b['date'], $b['start']]);

        return [
            'view' => $view,
            'date' => $anchor->toDateString(),
            'today' => $today->toDateString(),
            'prev' => $prev->toDateString(),
            'next' => $next->toDateString(),
            'days' => $days,
            'hours' => $this->hours($amenity, $items),
            'items' => $items,
        ];
    }

    private function parse(?string $date, string $timezone): ?CarbonImmutable
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        return $parsed === null || $parsed->toDateString() !== $date ? null : $parsed;
    }

    /**
     * Corta [start, end) en tramos de un día, dentro de [from, to). Un tramo que termina a la medianoche
     * va hasta "24:00".
     *
     * @return list<array{date: string, start: string, end: string}>
     */
    private function split(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $start = $start->setTimezone($timezone)->max($from);
        $end = $end->setTimezone($timezone)->min($to);
        $segments = [];

        while ($start->lessThan($end)) {
            $midnight = $start->startOfDay()->addDay();
            $until = $end->min($midnight);
            $segments[] = [
                'date' => $start->toDateString(),
                'start' => $start->format('H:i'),
                'end' => $until->equalTo($midnight) ? '24:00' : $until->format('H:i'),
            ];
            $start = $until;
        }

        return $segments;
    }

    /**
     * Las horas que muestran las vistas día y semana: el horario del área, ampliado si una reserva cae
     * afuera (por ejemplo, cargada antes de cambiar el horario). Los bloqueos no amplían: se recortan.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{from: int, to: int}
     */
    private function hours(Amenity $amenity, array $items): array
    {
        $from = $amenity->opensAt() === null ? 0 : (int) substr((string) $amenity->opensAt(), 0, 2);
        $to = $amenity->closesAt() === null ? 24 : (int) ceil(((int) substr((string) $amenity->closesAt(), 0, 2) * 60 + (int) substr((string) $amenity->closesAt(), 3, 2)) / 60);

        foreach (array_filter($items, fn (array $item): bool => $item['kind'] === 'reservation') as $item) {
            $from = min($from, (int) substr((string) $item['start'], 0, 2));
            $to = max($to, (int) ceil(((int) substr((string) $item['end'], 0, 2) * 60 + (int) substr((string) $item['end'], 3, 2)) / 60));
        }

        return ['from' => $from, 'to' => max($to, $from + 1)];
    }
}
