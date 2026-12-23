<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Reports\ReportRange;
use Illuminate\Database\Eloquent\Builder;

/**
 * @internal RE5 (REP-10): los ingresos de portería de un rango en el condominio activo: por día, por
 * hora del día, por tipo y por vivienda, y cuántos fueron de personas restringidas, con invitación,
 * frecuentes o fuera de horario. Días y horas, en la zona del condominio.
 */
final class GateReport
{
    public const int TOP_UNITS = 15;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
    ) {}

    /**
     * @return array{
     *     totals: array{visits: int, restricted: int, invited: int, frequent: int, off_schedule: int},
     *     days: list<array{date: string, count: int}>,
     *     hours: list<array{hour: int, count: int}>,
     *     types: list<array{type: string, label: string, count: int}>,
     *     units: list<array{id: int|null, label: string, count: int}>
     * }
     */
    public function build(ReportRange $range): array
    {
        $timezone = $this->condominium->handle()['timezone'];
        [$start, $end] = $range->instants($timezone);
        $query = fn (): Builder => Visit::query()->where('entered_at', '>=', $start)->where('entered_at', '<', $end);

        $totals = $query()->selectRaw('count(*) as visits')
            ->selectRaw('count(restricted_person_id) as restricted')
            ->selectRaw('count(visit_invitation_id) as invited')
            ->selectRaw('count(authorized_visitor_id) as frequent')
            ->selectRaw('count(*) filter (where off_schedule) as off_schedule')
            ->toBase()->first();
        $byDay = $query()->selectRaw("to_char(entered_at AT TIME ZONE ?, 'YYYY-MM-DD') as day, count(*) as count", [$timezone])->groupByRaw('1')->toBase()->pluck('count', 'day');
        $byHour = $query()->selectRaw('extract(hour from entered_at AT TIME ZONE ?)::int as hour, count(*) as count', [$timezone])->groupByRaw('1')->toBase()->pluck('count', 'hour');
        $byType = $query()->selectRaw('type, count(*) as count')->groupBy('type')->toBase()->pluck('count', 'type');
        $byUnit = $query()->selectRaw('unit_id, count(*) as count')->groupBy('unit_id')->orderByDesc('count')->orderBy('unit_id')
            ->limit(self::TOP_UNITS)->toBase()->get();
        $labels = $this->units->handle(array_values(array_filter($byUnit->pluck('unit_id')->map(fn (mixed $id): ?int => $id === null ? null : (int) $id)->all())));

        $days = [];

        for ($day = $range->from; $day->lessThanOrEqualTo($range->to); $day = $day->addDay()) {
            $days[] = ['date' => $day->toDateString(), 'count' => (int) ($byDay[$day->toDateString()] ?? 0)];
        }

        return [
            'totals' => [
                'visits' => (int) ($totals->visits ?? 0),
                'restricted' => (int) ($totals->restricted ?? 0),
                'invited' => (int) ($totals->invited ?? 0),
                'frequent' => (int) ($totals->frequent ?? 0),
                'off_schedule' => (int) ($totals->off_schedule ?? 0),
            ],
            'days' => $days,
            'hours' => array_map(fn (int $hour): array => ['hour' => $hour, 'count' => (int) ($byHour[$hour] ?? 0)], range(0, 23)),
            'types' => array_map(fn (VisitType $type): array => ['type' => $type->value, 'label' => $type->label(), 'count' => (int) ($byType[$type->value] ?? 0)], VisitType::cases()),
            'units' => array_values($byUnit->map(function (object $row) use ($labels): array {
                $id = $row->unit_id === null ? null : (int) $row->unit_id;
                $unit = $id === null ? null : ($labels[$id] ?? null);

                return [
                    'id' => $id,
                    'label' => $unit === null ? __('Sin vivienda') : trim(($unit['block'] === null ? '' : $unit['block'].' · ').$unit['code']),
                    'count' => (int) $row->count,
                ];
            })->all()),
        ];
    }
}
