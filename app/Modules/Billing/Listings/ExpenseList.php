<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * EG1: el listado de egresos (filtros por cuenta, proveedor, forma de pago, estado y fechas;
 * búsqueda por detalle, referencia o número de factura). Por defecto, los registrados (sin los
 * anulados), del último al primero. Los anulados no suman: en la exportación van sin monto. Lo
 * usan la pantalla y la exportación.
 */
final class ExpenseList implements Exportable
{
    public const array STATUSES = ['active', 'void', 'all'];

    public readonly Listing $listing;

    public readonly ?int $accountId;

    public readonly ?int $supplierId;

    public readonly ?ExpenseMethod $method;

    public readonly string $status;

    public readonly ?CarbonImmutable $from;

    public readonly ?CarbonImmutable $to;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'number' => 'number',
            'spent_on' => 'spent_on',
            'amount' => 'amount',
        ], defaultSort: 'number', defaultDirection: 'desc');
        $this->accountId = $request->integer('account') ?: null;
        $this->supplierId = $request->integer('supplier') ?: null;
        $this->method = ExpenseMethod::tryFrom((string) $request->query('method', ''));
        $status = $request->query('status');
        $this->status = in_array($status, self::STATUSES, true) ? $status : 'active';
        $this->from = self::date($request->query('from'));
        $this->to = self::date($request->query('to'));
    }

    /**
     * @return Builder<Expense>
     */
    public function query(): Builder
    {
        $query = $this->filtered()->with(['account:id,code,name', 'supplier:id,name']);

        $this->listing->search($query, ['description', 'reference', 'invoice_number']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * Lo registrado de lo filtrado (sin los anulados), para el encabezado.
     *
     * @return array{count: int, amount: int}
     */
    public function totals(): array
    {
        $query = $this->filtered()->whereNull('voided_at');
        $this->listing->search($query, ['description', 'reference', 'invoice_number']);
        $row = $query->toBase()->selectRaw('count(*)::int as count, coalesce(sum(amount), 0)::bigint as amount')->first();

        return ['count' => (int) ($row->count ?? 0), 'amount' => (int) ($row->amount ?? 0)];
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [
            ...$this->listing->filters(),
            'account' => $this->accountId,
            'supplier' => $this->supplierId,
            'method' => $this->method?->value,
            'status' => $this->status,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
        ];
    }

    public function exportTitle(): string
    {
        return __('Egresos');
    }

    public function exportFilters(): array
    {
        $supplier = $this->supplierId === null ? null : Supplier::query()->find($this->supplierId, ['id', 'name']);

        return ListFilters::of($this->listing, [
            match (true) {
                $this->from !== null && $this->to !== null => __('Del :from al :to', ['from' => $this->from->format('d/m/Y'), 'to' => $this->to->format('d/m/Y')]),
                $this->from !== null => __('Desde el :from', ['from' => $this->from->format('d/m/Y')]),
                $this->to !== null => __('Hasta el :to', ['to' => $this->to->format('d/m/Y')]),
                default => null,
            },
            ListFilters::account($this->accountId),
            $this->supplierId !== null ? __('Proveedor: :name', ['name' => $supplier->name ?? '#'.$this->supplierId]) : null,
            $this->method !== null ? __('Forma de pago: :method', ['method' => $this->method->label()]) : null,
            match ($this->status) {
                'void' => __('Solo anulados'),
                'all' => __('Registrados y anulados'),
                default => null,
            },
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Número')),
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Cuenta')),
            new ExportColumn(__('Proveedor')),
            new ExportColumn(__('Detalle')),
            new ExportColumn(__('Forma de pago')),
            new ExportColumn(__('Referencia')),
            new ExportColumn(__('N.º de factura')),
            new ExportColumn(__('NIT')),
            new ExportColumn(__('Autorización o CUF')),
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
        foreach ($this->query()->lazy(500) as $expense) {
            yield [
                $expense->label(),
                $expense->spent_on->toDateString(),
                $expense->account->code.' · '.$expense->account->name,
                $expense->supplier?->name,
                $expense->description,
                $expense->method->label(),
                $expense->reference,
                $expense->invoice_number,
                $expense->invoice_nit,
                $expense->invoice_authorization,
                $expense->isVoid() ? null : $expense->amount,
                $expense->isVoid() ? __('Anulado: :reason', ['reason' => $expense->void_reason]) : __('Registrado'),
            ];
        }
    }

    /**
     * @return Builder<Expense>
     */
    private function filtered(): Builder
    {
        return Expense::query()
            ->when($this->status === 'active', fn ($query) => $query->whereNull('voided_at'))
            ->when($this->status === 'void', fn ($query) => $query->whereNotNull('voided_at'))
            ->when($this->accountId !== null, fn ($query) => $query->where('account_id', $this->accountId))
            ->when($this->supplierId !== null, fn ($query) => $query->where('supplier_id', $this->supplierId))
            ->when($this->method !== null, fn ($query) => $query->where('method', $this->method))
            ->when($this->from !== null, fn ($query) => $query->where('spent_on', '>=', $this->from?->toDateString()))
            ->when($this->to !== null, fn ($query) => $query->where('spent_on', '<=', $this->to?->toDateString()));
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }
}
