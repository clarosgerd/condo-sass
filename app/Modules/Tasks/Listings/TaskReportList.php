<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Listings;

use App\Modules\Tasks\Support\TaskReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;

/**
 * RE5 (REP-10): el mantenimiento de un rango por categoría (`by=category`) o por ubicación
 * (`location`), como las tablas de la pantalla.
 */
final class TaskReportList implements Exportable
{
    public readonly ReportRange $range;

    public readonly string $by;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $this->by = $request->query('by') === 'location' ? 'location' : 'category';
    }

    public function exportTitle(): string
    {
        return $this->by === 'location' ? __('Mantenimiento por ubicación') : __('Mantenimiento por categoría');
    }

    public function exportFilters(): array
    {
        return [$this->range->label(), __('Tareas creadas en el período. Costo: los egresos aplicados a ellas.')];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn($this->by === 'location' ? __('Ubicación') : __('Categoría')),
            new ExportColumn(__('Creadas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Finalizadas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Abiertas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Vencidas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Horas para resolver (promedio)')),
            ExportColumn::money(__('Costo')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [$row['name'], $row['created'], $row['done'], $row['open'], $row['overdue'], $row['resolution_hours'] === null ? '' : number_format($row['resolution_hours'], 1, ',', '.'), $row['cost']];
        }
    }

    /**
     * @return list<array{key: string, name: string, created: int, done: int, open: int, overdue: int, resolution_hours: float|null, cost: int}>
     */
    private function rows(): array
    {
        $report = app(TaskReport::class)->build($this->range);

        return $this->by === 'location' ? $report['locations'] : $report['categories'];
    }
}
