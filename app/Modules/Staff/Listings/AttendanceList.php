<?php

declare(strict_types=1);

namespace App\Modules\Staff\Listings;

use App\Modules\Staff\Support\AttendanceReport;
use App\Modules\Staff\Support\StaffCalendar;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * PE4 (PER-08): la asistencia del personal en el condominio, como la pantalla: el total, por persona
 * (solo para quien ve los nombres), por puesto y por día. El período es el de la pantalla
 * (`desde`, `hasta`, hasta 62 días).
 */
final class AttendanceList implements Exportable
{
    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public function __construct(Request $request, private readonly bool $names)
    {
        [$this->from, $this->to] = AttendanceReport::period($request->query('desde'), $request->query('hasta'), StaffCalendar::today());
    }

    public function exportTitle(): string
    {
        return (string) __('Asistencia del personal');
    }

    public function exportFilters(): array
    {
        return [AttendanceColumns::period($this->from, $this->to)];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Sección')),
            new ExportColumn(__('Detalle')),
            ...AttendanceColumns::columns(),
        ];
    }

    public function exportCount(): int
    {
        return count(iterator_to_array($this->exportRows(), false));
    }

    public function exportRows(): iterable
    {
        $report = AttendanceReport::build($this->from, $this->to);

        yield [(string) __('Total'), AttendanceColumns::period($this->from, $this->to), ...AttendanceColumns::values($report['totals'])];

        if ($this->names) {
            foreach ($report['people'] as $person) {
                yield [(string) __('Por persona'), (string) $person['name'], ...AttendanceColumns::values($person)];
            }
        }

        foreach ($report['positions'] as $position) {
            yield [(string) __('Por puesto'), (string) $position['position_label'], ...AttendanceColumns::values($position)];
        }

        foreach ($report['days'] as $day) {
            if ($day['shifts'] === 0) {
                continue;
            }

            yield [(string) __('Por día'), CarbonImmutable::parse($day['date'])->format('d/m/Y'), $day['shifts'], $day['covered']];
        }
    }
}
