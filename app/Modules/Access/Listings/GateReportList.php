<?php

declare(strict_types=1);

namespace App\Modules\Access\Listings;

use App\Modules\Access\Support\GateReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * RE5 (REP-10): los ingresos de portería de un rango, por día (`by=day`), hora (`hour`), tipo
 * (`type`) o vivienda (`unit`), como las tablas de la pantalla.
 */
final class GateReportList implements Exportable
{
    public const array BY = ['day', 'hour', 'type', 'unit'];

    public readonly ReportRange $range;

    public readonly string $by;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $this->by = in_array($request->query('by'), self::BY, true) ? (string) $request->query('by') : 'day';
    }

    public function exportTitle(): string
    {
        return match ($this->by) {
            'hour' => __('Ingresos por hora'),
            'type' => __('Ingresos por tipo'),
            'unit' => __('Ingresos por vivienda'),
            default => __('Ingresos por día'),
        };
    }

    public function exportFilters(): array
    {
        return $this->by === 'unit'
            ? [$this->range->label(), __('Las :count viviendas con más ingresos', ['count' => GateReport::TOP_UNITS])]
            : [$this->range->label()];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(match ($this->by) {
                'hour' => __('Hora'),
                'type' => __('Tipo'),
                'unit' => __('Vivienda'),
                default => __('Día'),
            }),
            new ExportColumn(__('Ingresos'), ColumnType::Integer, total: true),
        ];
    }

    public function exportCount(): int
    {
        return count($this->lines());
    }

    public function exportRows(): iterable
    {
        foreach ($this->lines() as [$label, $count]) {
            yield [$label, $count];
        }
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function lines(): array
    {
        $report = app(GateReport::class)->build($this->range);

        return match ($this->by) {
            'hour' => array_map(fn (array $row): array => [sprintf('%02d:00', $row['hour']), $row['count']], $report['hours']),
            'type' => array_map(fn (array $row): array => [$row['label'], $row['count']], $report['types']),
            'unit' => array_map(fn (array $row): array => [$row['label'], $row['count']], $report['units']),
            default => array_map(fn (array $row): array => [CarbonImmutable::parse($row['date'])->format('d/m/Y'), $row['count']], $report['days']),
        };
    }
}
