<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Payment;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * G1, J1: el listado de abonos (filtros por unidad y forma de pago, búsqueda por referencia). Lo
 * usan la pantalla y la exportación.
 */
final class PaymentList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?int $unitId;

    public readonly ?PaymentMethod $method;

    public function __construct(Request $request)
    {
        // G2: por defecto, los últimos registrados (el número de recibo crece con cada abono).
        $this->listing = Listing::fromRequest($request, [
            'receipt_number' => 'receipt_number',
            'paid_on' => 'paid_on',
            'amount' => 'amount',
        ], defaultSort: 'receipt_number', defaultDirection: 'desc');
        $this->unitId = $request->integer('unit') ?: null;
        $this->method = PaymentMethod::tryFrom((string) $request->query('method', ''));
    }

    /**
     * @return Builder<Payment>
     */
    public function query(): Builder
    {
        $query = Payment::query()
            ->withSum('allocations', 'amount')
            ->withSum('refunds', 'amount')
            ->when($this->unitId !== null, fn ($query) => $query->where('unit_id', $this->unitId))
            ->when($this->method !== null, fn ($query) => $query->where('method', $this->method));

        $this->listing->search($query, ['reference']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'unit' => $this->unitId, 'method' => $this->method?->value];
    }

    public function exportTitle(): string
    {
        return __('Abonos');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            ListFilters::unit($this->unitId),
            $this->method !== null ? __('Forma de pago: :method', ['method' => $this->method->label()]) : null,
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Recibo')),
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Forma de pago')),
            new ExportColumn(__('Referencia')),
            ExportColumn::money(__('Monto')),
            ExportColumn::money(__('Aplicado')),
            ExportColumn::money(__('Reintegrado')),
            ExportColumn::money(__('A favor')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500)->chunk(500) as $chunk) {
            $codes = ListFilters::unitCodes(array_values($chunk->map(fn (Payment $payment): int => $payment->unit_id)->all()));

            foreach ($chunk as $payment) {
                $allocated = (int) $payment->getAttribute('allocations_sum_amount');
                $refunded = (int) $payment->getAttribute('refunds_sum_amount');

                yield [
                    $payment->receiptLabel(),
                    $payment->paid_on->toDateString(),
                    $codes[$payment->unit_id] ?? '—',
                    $payment->method->label(),
                    $payment->reference,
                    $payment->amount,
                    $allocated,
                    $refunded,
                    $payment->amount - $allocated - $refunded,
                ];
            }
        }
    }
}
