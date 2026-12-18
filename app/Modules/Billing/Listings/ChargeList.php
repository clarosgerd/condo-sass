<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * F4, J1: todos los cargos (filtros por cuenta, unidad y estado; búsqueda por concepto). Lo usan
 * la pantalla y la exportación.
 */
final class ChargeList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?int $accountId;

    public readonly ?int $unitId;

    public readonly ?ChargeStatus $status;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'period' => 'period',
            'due_date' => 'due_date',
            'amount' => 'amount',
        ], defaultSort: 'period', defaultDirection: 'desc');
        $this->accountId = $request->integer('account') ?: null;
        $this->unitId = $request->integer('unit') ?: null;
        $this->status = ChargeStatus::tryFrom((string) $request->query('status', ''));
    }

    /**
     * @return Builder<Charge>
     */
    public function query(): Builder
    {
        $query = Charge::query()
            ->with('account:id,code')
            ->when($this->accountId !== null, fn ($query) => $query->where('account_id', $this->accountId))
            ->when($this->unitId !== null, fn ($query) => $query->where('unit_id', $this->unitId))
            ->when($this->status !== null, fn ($query) => $query->where('status', $this->status));

        $this->listing->search($query, ['concept']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'account' => $this->accountId, 'unit' => $this->unitId, 'status' => $this->status?->value];
    }

    public function exportTitle(): string
    {
        return __('Cargos');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            ListFilters::account($this->accountId),
            ListFilters::unit($this->unitId),
            $this->status !== null ? __('Estado: :status', ['status' => $this->status->label()]) : null,
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Concepto')),
            new ExportColumn(__('Período')),
            new ExportColumn(__('Vence'), ColumnType::Date),
            ExportColumn::money(__('Monto')),
            ExportColumn::money(__('Cobrado')),
            ExportColumn::money(__('Saldo')),
            new ExportColumn(__('Estado')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500)->chunk(500) as $chunk) {
            $codes = ListFilters::unitCodes(array_values($chunk->map(fn (Charge $charge): int => $charge->unit_id)->all()));

            foreach ($chunk as $charge) {
                $void = $charge->status === ChargeStatus::Void;

                yield [
                    $codes[$charge->unit_id] ?? '—',
                    $charge->account->code,
                    $charge->concept,
                    $charge->period->format('Y-m'),
                    $charge->due_date->toDateString(),
                    $charge->amount,
                    $charge->paid_amount,
                    $void ? 0 : $charge->amount - $charge->paid_amount,
                    $charge->status->label(),
                ];
            }
        }
    }
}
