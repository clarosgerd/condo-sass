<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Refund;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * G4, J1: el listado de reintegros (búsqueda por motivo o referencia). Lo usan la pantalla y la
 * exportación.
 */
final class RefundList implements Exportable
{
    public readonly Listing $listing;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'refunded_on' => 'refunded_on',
            'amount' => 'amount',
        ], defaultSort: 'refunded_on', defaultDirection: 'desc');
    }

    /**
     * @return Builder<Refund>
     */
    public function query(): Builder
    {
        $query = Refund::query()->with(['payment:id,receipt_number', 'recorder:id,name', 'treasury:id,name']);
        $this->listing->search($query, ['reason', 'reference']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return $this->listing->filters();
    }

    public function exportTitle(): string
    {
        return __('Reintegros');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, []);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Del abono')),
            new ExportColumn(__('Forma')),
            new ExportColumn(__('Referencia')),
            new ExportColumn(__('Motivo')),
            new ExportColumn(__('Devuelto por')),
            ExportColumn::money(__('Monto')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500)->chunk(500) as $chunk) {
            $codes = ListFilters::unitCodes(array_values($chunk->map(fn (Refund $refund): int => $refund->unit_id)->all()));

            foreach ($chunk as $refund) {
                yield [
                    $refund->refunded_on->toDateString(),
                    $codes[$refund->unit_id] ?? '—',
                    $refund->payment->receiptLabel(),
                    $refund->method->label(),
                    $refund->reference,
                    $refund->reason,
                    $refund->recorder?->name,
                    $refund->amount,
                ];
            }
        }
    }
}
