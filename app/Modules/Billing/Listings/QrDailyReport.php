<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Payments\Actions\SummarizeIntents;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * W3 (PAY-07), J1: lo cobrado por QR día por día, para comparar con el extracto del banco. Por defecto,
 * el mes en curso; hasta un año por vez.
 */
final class QrDailyReport implements Exportable
{
    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    private readonly string $timezone;

    /** @var list<array{day: string, generated: int, unpaid: int, payments: int, received: int, registered: int, review: int, to_refund: int, refunded: int}>|null */
    private ?array $rows = null;

    public function __construct(Request $request)
    {
        $this->timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $today = CarbonImmutable::parse(CarbonImmutable::now($this->timezone)->toDateString());
        $to = self::day($request->query('to')) ?? $today;
        $from = self::day($request->query('from')) ?? $to->startOfMonth();

        // Al revés o demasiado largo: se corrige en vez de fallar.
        $this->from = $from->greaterThan($to) ? $to : ($from->lessThan($to->subYear()) ? $to->subYear() : $from);
        $this->to = $to;
    }

    /**
     * @return list<array{day: string, generated: int, unpaid: int, payments: int, received: int, registered: int, review: int, to_refund: int, refunded: int}>
     */
    public function rows(): array
    {
        return $this->rows ??= app(SummarizeIntents::class)->handle(StartQrPayment::PURPOSE, $this->from, $this->to, $this->timezone);
    }

    /**
     * @return array{from: string, to: string}
     */
    public function filters(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    public function exportTitle(): string
    {
        return __('Conciliación de pagos por QR');
    }

    public function exportFilters(): array
    {
        return [__('Del :from al :to', ['from' => $this->from->format('d/m/Y'), 'to' => $this->to->format('d/m/Y')])];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Día'), ColumnType::Date),
            new ExportColumn(__('QR generados'), ColumnType::Integer, true),
            new ExportColumn(__('Vencidos o cancelados'), ColumnType::Integer, true),
            new ExportColumn(__('Pagos recibidos'), ColumnType::Integer, true),
            ExportColumn::money(__('Recibido')),
            ExportColumn::money(__('Registrado')),
            ExportColumn::money(__('En revisión')),
            ExportColumn::money(__('Por devolver')),
            ExportColumn::money(__('Devuelto')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield array_values($row);
        }
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
