<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * W2, J1: los cobros por QR de expensas (por defecto, los que esperan una decisión). Lo usan la
 * pantalla y la exportación.
 */
final class QrPaymentList implements Exportable
{
    public readonly Listing $listing;

    public readonly string $status;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'created_at' => 'created_at',
            'paid_at' => 'paid_at',
            'amount' => 'amount',
        ], defaultSort: 'created_at', defaultDirection: 'desc');
        $status = (string) $request->query('status', 'review');
        $this->status = array_key_exists($status, self::statuses()) ? $status : 'review';
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            'review' => __('En revisión'),
            'refund' => __('Por devolver'),
            'paid' => __('Pagados'),
            'resolved' => __('Aplicados o devueltos'),
            'pending' => __('Sin pagar todavía'),
            'closed' => __('Vencidos o cancelados'),
            'all' => __('Todos'),
        ];
    }

    /**
     * @return Builder<PaymentIntent>
     */
    public function query(): Builder
    {
        $query = app(QueryIntents::class)->handle(StartQrPayment::PURPOSE)->with('creator:id,name');

        match ($this->status) {
            'review' => $query->where('status', IntentStatus::Mismatch)->whereNull('resolution'),
            'refund' => $query->where('resolution', Resolution::Refund),
            'paid' => $query->where('status', IntentStatus::Paid),
            'resolved' => $query->whereIn('resolution', [Resolution::Applied, Resolution::Refunded]),
            'pending' => $query->whereIn('status', [IntentStatus::Created, IntentStatus::Pending]),
            'closed' => $query->whereIn('status', [IntentStatus::Expired, IntentStatus::Cancelled]),
            default => $query,
        };

        $this->listing->search($query, ['reference']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /** Cuántos esperan una decisión (el contador de la pestaña). */
    public static function reviewCount(): int
    {
        return app(QueryIntents::class)->handle(StartQrPayment::PURPOSE)->where('status', IntentStatus::Mismatch)->whereNull('resolution')->count();
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'status' => $this->status];
    }

    public function exportTitle(): string
    {
        return __('Pagos por QR');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [__('Estado: :status', ['status' => self::statuses()[$this->status]])]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Generado'), ColumnType::DateTime),
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Residente')),
            new ExportColumn(__('Referencia')),
            ExportColumn::money(__('Monto')),
            new ExportColumn(__('Pagado el'), ColumnType::DateTime),
            ExportColumn::money(__('Recibido')),
            new ExportColumn(__('Estado')),
            new ExportColumn(__('Motivo')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500)->chunk(500) as $chunk) {
            $codes = ListFilters::unitCodes(array_values($chunk->map(fn (PaymentIntent $intent): int => (int) $intent->subject['unit_id'])->all()));

            foreach ($chunk as $intent) {
                yield [
                    $intent->created_at,
                    $codes[(int) $intent->subject['unit_id']] ?? '—',
                    $intent->creator?->name,
                    $intent->reference,
                    $intent->amount,
                    $intent->paid_at,
                    $intent->paid_amount,
                    $intent->displayLabel(),
                    $intent->review_reason?->label(),
                ];
            }
        }
    }
}
