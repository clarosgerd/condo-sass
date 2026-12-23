<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;

/**
 * CJ1 (CAJ-04): los movimientos de una caja en un rango, con el saldo después de cada uno, como la
 * pantalla. El saldo inicial y el final van como filas.
 */
final class TreasuryMovementsList implements Exportable
{
    public readonly ReportRange $range;

    public readonly Treasury $treasury;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $this->treasury = Treasury::query()->findOrFail($request->integer('treasury'));
    }

    public function exportTitle(): string
    {
        return __('Movimientos de :name', ['name' => $this->treasury->name]);
    }

    public function exportFilters(): array
    {
        return [$this->range->label()];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Movimiento')),
            new ExportColumn(__('Detalle')),
            ExportColumn::money(__('Entra'), total: false),
            ExportColumn::money(__('Sale'), total: false),
            ExportColumn::money(__('Saldo'), total: false),
        ];
    }

    public function exportCount(): int
    {
        return count(TreasuryBalances::ledger($this->treasury, $this->range->from, $this->range->to)['rows']) + 2;
    }

    public function exportRows(): iterable
    {
        $ledger = TreasuryBalances::ledger($this->treasury, $this->range->from, $this->range->to);

        yield [null, __('Saldo al empezar'), null, null, null, $ledger['opening']];
        foreach ($ledger['rows'] as $row) {
            yield [$row['date'], $row['label'], $row['detail'], $row['in'] ?: null, $row['out'] ?: null, $row['balance']];
        }
        yield [null, __('Saldo al terminar'), null, null, null, $ledger['closing']];
    }
}
