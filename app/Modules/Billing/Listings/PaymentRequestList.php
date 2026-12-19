<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Models\PaymentRequest;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * G3, J1: las solicitudes de pago (por defecto las pendientes; "all" son todas). Lo usan la
 * pantalla y la exportación.
 */
final class PaymentRequestList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?PaymentRequestStatus $status;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'created_at' => 'created_at',
            'paid_on' => 'paid_on',
            'amount' => 'amount',
        ], defaultSort: 'created_at', defaultDirection: 'asc');
        $rawStatus = (string) $request->query('status', PaymentRequestStatus::Pending->value);
        $this->status = $rawStatus === 'all' ? null : (PaymentRequestStatus::tryFrom($rawStatus) ?? PaymentRequestStatus::Pending);
    }

    /**
     * @return Builder<PaymentRequest>
     */
    public function query(): Builder
    {
        $query = PaymentRequest::query()
            ->with('submitter:id,name')
            ->when($this->status !== null, fn ($query) => $query->where('status', $this->status));

        $this->listing->search($query, ['reference']);
        $this->listing->sort($query)->orderBy('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'status' => $this->status->value ?? 'all'];
    }

    public function exportTitle(): string
    {
        return __('Solicitudes de pago');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            __('Estado: :status', ['status' => $this->status?->label() ?? __('Todas')]),
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Recibida'), ColumnType::DateTime),
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Residente')),
            new ExportColumn(__('Pagó el'), ColumnType::Date),
            new ExportColumn(__('Forma de pago')),
            new ExportColumn(__('Referencia')),
            ExportColumn::money(__('Monto')),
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
            $codes = ListFilters::unitCodes(array_values($chunk->map(fn (PaymentRequest $item): int => $item->unit_id)->all()));

            foreach ($chunk as $item) {
                yield [
                    $item->created_at,
                    $codes[$item->unit_id] ?? '—',
                    $item->submitter?->name,
                    $item->paid_on->toDateString(),
                    $item->method->label(),
                    $item->reference,
                    $item->amount,
                    $item->status->label(),
                ];
            }
        }
    }
}
