<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\MonthlyCollection;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * RE2 (REP-04): la exportación de lo cobrado en el mes por medio de pago (abonos menos reintegros).
 */
final class CollectionByMethodList implements Exportable
{
    public readonly CarbonImmutable $month;

    public function __construct(Request $request)
    {
        $this->month = MonthlyCollection::month($request);
    }

    public function exportTitle(): string
    {
        return __('Cobrado en el mes por medio de pago');
    }

    public function exportFilters(): array
    {
        return [__('Abonos y reintegros de :month', ['month' => $this->month->format('m/Y')])];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Medio de pago')),
            new ExportColumn(__('Abonos'), ColumnType::Integer, total: true),
            ExportColumn::money(__('Recibido')),
            ExportColumn::money(__('Reintegrado')),
            ExportColumn::money(__('Neto')),
        ];
    }

    public function exportCount(): int
    {
        return count(MonthlyCollection::byMethod($this->month));
    }

    public function exportRows(): iterable
    {
        foreach (MonthlyCollection::byMethod($this->month) as $row) {
            yield [$row['label'], $row['payments'], $row['received'], $row['refunded'], $row['net']];
        }
    }
}
