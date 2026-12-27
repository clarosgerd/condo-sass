<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\ChargeBatch;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * F3, J1: las generaciones de cargos (filtro por cuenta, búsqueda por código o nombre de la
 * cuenta, o por el concepto de una cuota extraordinaria, PL1). Lo usan la pantalla y la exportación.
 */
final class ChargeBatchList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?int $accountId;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'period' => 'period',
            'created_at' => 'created_at',
        ], defaultSort: 'period', defaultDirection: 'desc');
        $this->accountId = $request->integer('account') ?: null;
    }

    /**
     * @return Builder<ChargeBatch>
     */
    public function query(): Builder
    {
        $query = ChargeBatch::query()
            ->with(['account:id,code,name', 'generator:id,name'])
            ->when($this->accountId !== null, fn ($query) => $query->where('account_id', $this->accountId))
            ->when($this->listing->search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->whereHas('account', fn ($account) => $this->listing->search($account, ['code', 'name']))
                ->orWhere(fn ($batch) => $this->listing->search($batch, ['concept']))));

        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'account' => $this->accountId];
    }

    public function exportTitle(): string
    {
        return __('Generaciones de cargos');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [ListFilters::account($this->accountId)]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Período')),
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Cuota extraordinaria')),
            new ExportColumn(__('Vence'), ColumnType::Date),
            new ExportColumn(__('Cargos'), ColumnType::Integer, total: true),
            ExportColumn::money(__('Total')),
            new ExportColumn(__('Generado por')),
            new ExportColumn(__('Generado el'), ColumnType::DateTime),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500) as $batch) {
            yield [
                $batch->period->format('Y-m'),
                $batch->account->code.' · '.$batch->account->name,
                $batch->concept,
                $batch->due_date,
                $batch->charges_count,
                $batch->total,
                $batch->generator?->name,
                $batch->created_at,
            ];
        }
    }
}
