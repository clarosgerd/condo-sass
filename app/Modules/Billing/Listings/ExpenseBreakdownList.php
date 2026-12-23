<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\ExpenseBreakdown;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;

/**
 * RE3 (REP-08): los gastos de un rango por proveedor (`by=supplier`) o por cuenta (`by=account`),
 * como las dos tablas de la pantalla.
 */
final class ExpenseBreakdownList implements Exportable
{
    public readonly ReportRange $range;

    public readonly string $by;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $this->by = $request->query('by') === 'account' ? 'account' : 'supplier';
    }

    public function exportTitle(): string
    {
        return $this->by === 'account' ? __('Gastos por cuenta') : __('Gastos por proveedor');
    }

    public function exportFilters(): array
    {
        return [$this->range->label(), __('Sin los egresos anulados')];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn($this->by === 'account' ? __('Cuenta') : __('Proveedor')),
            new ExportColumn(__('Egresos'), ColumnType::Integer, total: true),
            ExportColumn::money(__('Monto')),
            new ExportColumn(__('% del total')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->lines());
    }

    public function exportRows(): iterable
    {
        foreach ($this->lines() as $line) {
            yield [$line['name'], $line['count'], $line['amount'], number_format($line['share'] / 100, 2, ',', '.').' %'];
        }
    }

    /**
     * @return list<array{id: int|null, name: string, count: int, amount: int, share: int}>
     */
    private function lines(): array
    {
        return $this->by === 'account' ? ExpenseBreakdown::byAccount($this->range) : ExpenseBreakdown::bySupplier($this->range);
    }
}
