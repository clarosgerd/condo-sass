<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Expense;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * RE3 (REP-09): el libro de compras para el contador: los egresos registrados con número de
 * factura en un rango, con el NIT, la razón social y la autorización o CUF. Sin los anulados.
 */
final class PurchaseBookList implements Exportable
{
    public readonly ReportRange $range;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
    }

    /**
     * @return Builder<Expense>
     */
    public function query(): Builder
    {
        return Expense::query()->whereNull('voided_at')->whereNotNull('invoice_number')
            ->whereBetween('spent_on', $this->range->bounds())
            ->with('supplier:id,name,nit')
            ->orderBy('spent_on')->orderBy('number');
    }

    public function exportTitle(): string
    {
        return __('Libro de compras');
    }

    public function exportFilters(): array
    {
        return [$this->range->label(), __('Egresos con factura, sin los anulados')];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('N.º'), ColumnType::Integer),
            new ExportColumn(__('Fecha de la factura'), ColumnType::Date),
            new ExportColumn(__('NIT del proveedor')),
            new ExportColumn(__('Razón social')),
            new ExportColumn(__('N.º de factura')),
            new ExportColumn(__('Autorización o CUF')),
            ExportColumn::money(__('Importe total')),
            new ExportColumn(__('Egreso')),
            new ExportColumn(__('Detalle')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        $i = 0;

        foreach ($this->query()->lazy(500) as $expense) {
            yield [
                ++$i,
                $expense->spent_on->toDateString(),
                $expense->invoice_nit ?? $expense->supplier?->nit,
                $expense->supplier?->name,
                $expense->invoice_number,
                $expense->invoice_authorization,
                $expense->amount,
                $expense->label(),
                $expense->description,
            ];
        }
    }
}
