<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\ChargeSummary;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F5, H3, J1: el resumen de cargos por período y cuenta (filtros por año, mes y cuenta; búsqueda
 * por código o nombre de la cuenta). Lo usan la pantalla y la exportación.
 */
final class ChargeSummaryList implements Exportable
{
    /** Clave pública → alias de la consulta del resumen. */
    public const array SORTABLE = [
        'period' => 'u.period',
        'total' => 'total',
        'collected' => 'collected',
        'balance' => 'balance',
        'units_unpaid' => 'units_unpaid',
        'recovered' => 'recovered',
    ];

    public readonly Listing $listing;

    public readonly ?int $year;

    public readonly ?int $month;

    public readonly ?int $accountId;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, self::SORTABLE, defaultSort: 'period', defaultDirection: 'desc');
        $this->year = $request->integer('year') ?: null;
        $month = $request->integer('month');
        $this->month = $month >= 1 && $month <= 12 ? $month : null;
        $this->accountId = $request->integer('account') ?: null;
    }

    public function query(): Builder
    {
        $query = ChargeSummary::query($this->year, $this->month, $this->accountId);

        if ($this->listing->search !== '') {
            $like = '%'.addcslashes($this->listing->search, '\\%_').'%';
            $query->where(fn ($where) => $where->whereLike('accounts.code', $like)->orWhereLike('accounts.name', $like));
        }

        return $query->orderBy(self::SORTABLE[$this->listing->sort ?? 'period'], $this->listing->direction)
            ->orderBy('accounts.code');
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'year' => $this->year, 'month' => $this->month, 'account' => $this->accountId];
    }

    public function exportTitle(): string
    {
        return __('Resumen de cargos');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            $this->year !== null ? __('Año: :year', ['year' => $this->year]) : null,
            $this->month !== null ? __('Mes: :month', ['month' => sprintf('%02d', $this->month)]) : null,
            ListFilters::account($this->accountId),
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Período')),
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Viviendas al día'), ColumnType::Integer),
            new ExportColumn(__('Viviendas impagas'), ColumnType::Integer),
            ExportColumn::money(__('Total por cobrar')),
            ExportColumn::money(__('Total cobrado')),
            ExportColumn::money(__('Saldo')),
            ExportColumn::money(__('Recuperación de mora')),
        ];
    }

    public function exportCount(): int
    {
        return DB::query()->fromSub($this->query()->reorder(), 'summary')->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->cursor() as $row) {
            $data = (array) $row;

            yield [
                substr((string) $data['period'], 0, 7),
                $data['account_code'].' · '.$data['account_name'],
                (int) $data['units_up_to_date'],
                (int) $data['units_unpaid'],
                (int) $data['total'],
                (int) $data['collected'],
                (int) $data['balance'],
                (int) ($data['recovered'] ?? 0),
            ];
        }
    }
}
