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
 * RE2 (REP-04): la exportación de la cobranza del mes por cuenta. Sin las cuentas de custodia, así
 * el total del archivo es el de la pantalla.
 */
final class CollectionByAccountList implements Exportable
{
    public readonly CarbonImmutable $month;

    public function __construct(Request $request)
    {
        $this->month = MonthlyCollection::month($request);
    }

    /**
     * @return list<array{account_id: int, account: string, custody: bool, units: int, units_unpaid: int, issued: int, collected: int, pending: int, rate: int|null}>
     */
    private function rows(): array
    {
        return array_values(array_filter(MonthlyCollection::byAccount($this->month), fn (array $row): bool => ! $row['custody']));
    }

    public function exportTitle(): string
    {
        return __('Cobranza del mes por cuenta');
    }

    public function exportFilters(): array
    {
        return [
            __('Cargos de :month', ['month' => $this->month->format('m/Y')]),
            __('Sin garantías en custodia'),
        ];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Viviendas'), ColumnType::Integer),
            new ExportColumn(__('Viviendas impagas'), ColumnType::Integer),
            ExportColumn::money(__('Emitido')),
            ExportColumn::money(__('Cobrado')),
            ExportColumn::money(__('Pendiente')),
            new ExportColumn(__('% cobrado'), ColumnType::Integer),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [$row['account'], $row['units'], $row['units_unpaid'], $row['issued'], $row['collected'], $row['pending'], $row['rate']];
        }
    }
}
