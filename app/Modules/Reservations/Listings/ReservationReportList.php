<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Listings;

use App\Modules\Reservations\Support\ReservationReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;

/**
 * RE5 (REP-10): el uso de cada área común en un rango, como la tabla de la pantalla.
 */
final class ReservationReportList implements Exportable
{
    public readonly ReportRange $range;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
    }

    public function exportTitle(): string
    {
        return __('Uso de las áreas comunes');
    }

    public function exportFilters(): array
    {
        return [$this->range->label(), __('Solo las reservas aprobadas. Las garantías no son ingreso.')];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Área')),
            new ExportColumn(__('Reservas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Horas'), ColumnType::Integer, total: true),
            ExportColumn::money(__('Ingresos')),
            ExportColumn::money(__('Garantías en custodia')),
            ExportColumn::money(__('Garantías devueltas')),
            ExportColumn::money(__('Garantías retenidas')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [$row['name'], $row['reservations'], intdiv($row['minutes'], 60), $row['revenue'], $row['deposits_held'], $row['deposits_returned'], $row['deposits_kept']];
        }
    }

    /**
     * @return list<array{id: int, name: string, reservations: int, minutes: int, revenue: int, deposits_held: int, deposits_returned: int, deposits_kept: int}>
     */
    private function rows(): array
    {
        return app(ReservationReport::class)->build($this->range)['amenities'];
    }
}
