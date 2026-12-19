<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * G5, J1: el estado de deudas por unidad (filtros por cuenta, estado y meses en mora; búsqueda por
 * unidad o responsable). Se arma en memoria (una fila por unidad que recibe cargos). Lo usan la
 * pantalla y la exportación.
 */
final class DebtList implements Exportable
{
    public const int MONTHS_FILTER_MAX = 3;

    public readonly Listing $listing;

    public readonly CarbonImmutable $today;

    public readonly int $tolerance;

    /** @var Collection<int, Account> */
    public readonly Collection $accounts;

    public readonly ?int $accountId;

    public readonly ?string $status;

    public readonly ?int $months;

    /** @var array<int, array{debt: int, overdue: int, months: int, oldest_period: string|null}>|null */
    private ?array $debts = null;

    /** @var list<array{id: int, code: string}>|null */
    private ?array $billable = null;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'code' => 'code',
            'months' => 'months',
            'debt' => 'debt',
        ], defaultSort: 'months', defaultDirection: 'desc');

        $this->today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
        $this->tolerance = BillingSettings::current()->delinquency_tolerance_months;
        $this->accounts = Account::query()->orderBy('code')->get(['id', 'code', 'name']);
        $this->accountId = $this->accounts->firstWhere('id', $request->integer('account'))?->id;
        $this->status = in_array($request->query('status'), ['in_arrears', 'current'], true) ? (string) $request->query('status') : null;
        $months = $request->query('months');
        $this->months = is_numeric($months) ? max(0, min(self::MONTHS_FILTER_MAX, (int) $months)) : null;
    }

    /**
     * Las filas filtradas y ordenadas (sin paginar).
     *
     * @return list<array{unit_id: int, code: string, contact: string|null, debt: int, overdue: int, months: int, oldest_period: string|null, in_arrears: bool}>
     */
    public function rows(): array
    {
        $debts = $this->debts();
        $billable = $this->billable();
        $described = app(DescribeUnits::class)->handle(array_column($billable, 'id'));

        $rows = array_map(function (array $unit) use ($debts, $described): array {
            $debt = $debts[$unit['id']] ?? ['debt' => 0, 'overdue' => 0, 'months' => 0, 'oldest_period' => null];

            return [
                'unit_id' => $unit['id'],
                'code' => $unit['code'],
                'contact' => $described[$unit['id']]['billing_contact'] ?? null,
                ...$debt,
                'in_arrears' => DebtStatus::inArrears($debt['months'], $this->tolerance),
            ];
        }, $billable);

        $search = mb_strtolower($this->listing->search);
        $rows = array_values(array_filter($rows, fn (array $row): bool => ($this->status === null || $row['in_arrears'] === ($this->status === 'in_arrears'))
            && ($this->months === null || ($this->months === self::MONTHS_FILTER_MAX ? $row['months'] >= $this->months : $row['months'] === $this->months))
            && ($search === '' || str_contains(mb_strtolower($row['code'].' '.($row['contact'] ?? '')), $search))));

        usort($rows, function (array $a, array $b): int {
            $order = match ($this->listing->sort) {
                'code' => strnatcasecmp($a['code'], $b['code']),
                'debt' => $a['debt'] <=> $b['debt'],
                default => [$a['months'], $a['overdue']] <=> [$b['months'], $b['overdue']],
            };

            // Siempre después por código, así el orden es estable.
            return ($this->listing->direction === 'desc' ? -$order : $order) ?: strnatcasecmp($a['code'], $b['code']);
        });

        return $rows;
    }

    /**
     * Los indicadores de arriba: de todas las unidades (con la cuenta elegida), no de la página.
     *
     * @return array{units: int, in_arrears: int, debt: int, overdue: int}
     */
    public function totals(): array
    {
        return DebtStatus::totals($this->debts(), array_column($this->billable(), 'id'), $this->tolerance);
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'account' => $this->accountId, 'status' => $this->status, 'months' => $this->months];
    }

    public function exportTitle(): string
    {
        return __('Estado de deudas');
    }

    public function exportFilters(): array
    {
        $months = match (true) {
            $this->months === null => null,
            $this->months === self::MONTHS_FILTER_MAX => __('Meses en mora: :months o más', ['months' => $this->months]),
            default => __('Meses en mora: :months', ['months' => $this->months]),
        };

        return ListFilters::of($this->listing, [
            __('Al :date', ['date' => $this->today->format('d/m/Y')]),
            ListFilters::account($this->accountId),
            match ($this->status) {
                'in_arrears' => __('Estado: En mora'),
                'current' => __('Estado: Al día'),
                default => null,
            },
            $months,
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Responsable de pago')),
            new ExportColumn(__('Meses en mora'), ColumnType::Integer),
            new ExportColumn(__('Desde')),
            ExportColumn::money(__('Vencido')),
            ExportColumn::money(__('Deuda total')),
            new ExportColumn(__('Estado')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [
                $row['code'],
                $row['contact'],
                $row['months'],
                $row['oldest_period'] !== null ? substr($row['oldest_period'], 0, 7) : null,
                $row['overdue'],
                $row['debt'],
                $row['in_arrears'] ? __('En mora') : __('Al día'),
            ];
        }
    }

    /**
     * @return array<int, array{debt: int, overdue: int, months: int, oldest_period: string|null}>
     */
    private function debts(): array
    {
        return $this->debts ??= DebtStatus::perUnit($this->today, $this->accountId);
    }

    /**
     * @return list<array{id: int, code: string}>
     */
    private function billable(): array
    {
        return $this->billable ??= array_map(fn (array $unit) => ['id' => $unit['id'], 'code' => $unit['code']], app(ListBillableUnits::class)->handle());
    }
}
