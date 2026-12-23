<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\AccountBook;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;

/**
 * RE3 (REP-09): el libro por cuenta (cobros aplicados y egresos) de un rango, de una cuenta o de
 * todas, ordenado por cuenta y fecha. Lo usan la pantalla y la exportación.
 */
final class AccountBookList implements Exportable
{
    public readonly Listing $listing;

    public readonly ReportRange $range;

    public readonly ?int $accountId;

    /** @var list<array{key: string, account_id: int, account: string, date: string, kind: string, kind_label: string, document: string, party: string|null, detail: string, income: int, expense: int, link: array{type: string, id: int}}>|null */
    private ?array $rows = null;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request);
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $this->accountId = $request->integer('account') ?: null;
    }

    /**
     * @return list<array{key: string, account_id: int, account: string, date: string, kind: string, kind_label: string, document: string, party: string|null, detail: string, income: int, expense: int, link: array{type: string, id: int}}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $rows = AccountBook::rows($this->range, $this->accountId);
        $search = mb_strtolower($this->listing->search);

        // Búsqueda por comprobante, vivienda o proveedor, y detalle.
        if ($search !== '') {
            $rows = array_values(array_filter($rows, fn (array $row) => str_contains(
                mb_strtolower($row['document'].' '.$row['party'].' '.$row['detail']),
                $search,
            )));
        }

        return $this->rows = $rows;
    }

    /** @return array{income: int, expense: int, count: int} */
    public function totals(): array
    {
        $rows = $this->rows();

        return ['income' => array_sum(array_column($rows, 'income')), 'expense' => array_sum(array_column($rows, 'expense')), 'count' => count($rows)];
    }

    /** @return array<string, string|int|null> */
    public function filters(): array
    {
        return [...$this->listing->filters(), ...$this->range->filters(), 'account' => $this->accountId];
    }

    public function exportTitle(): string
    {
        return __('Libro por cuenta');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [$this->range->label(), ListFilters::account($this->accountId)]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Movimiento')),
            new ExportColumn(__('Comprobante')),
            new ExportColumn(__('Vivienda o proveedor')),
            new ExportColumn(__('Detalle')),
            ExportColumn::money(__('Ingreso')),
            ExportColumn::money(__('Egreso')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [$row['account'], $row['date'], $row['kind_label'], $row['document'], $row['party'], $row['detail'], $row['income'] ?: null, $row['expense'] ?: null];
        }
    }
}
