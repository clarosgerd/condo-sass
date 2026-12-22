<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * RE2 (REP-03): la antigüedad de la deuda de hoy, vivienda por vivienda, en los tramos de los
 * indicadores (por vencer, 1–30, 31–60, 61–90 y más de 90 días desde el vencimiento). Solo las
 * viviendas que reciben cargos y deben algo; filtro por cuenta y por antigüedad mínima, búsqueda por
 * unidad o responsable. Lo usan la pantalla y la exportación.
 */
final class DebtAgingList implements Exportable
{
    /** Antigüedad mínima: las que tienen algo en ese tramo o en uno más viejo. */
    public const array OLDER_THAN = ['d30', 'd60', 'd90', 'd90_plus'];

    /**
     * El nombre de cada antigüedad mínima, para el filtro.
     *
     * @return array<string, string>
     */
    public static function olderThanLabels(): array
    {
        return [
            'd30' => __('Con algo vencido'),
            'd60' => __('Vencido hace más de 30 días'),
            'd90' => __('Vencido hace más de 60 días'),
            'd90_plus' => __('Vencido hace más de 90 días'),
        ];
    }

    public readonly Listing $listing;

    public readonly CarbonImmutable $today;

    /** @var Collection<int, Account> */
    public readonly Collection $accounts;

    public readonly ?int $accountId;

    public readonly ?string $olderThan;

    /** @var list<array{unit_id: int, code: string, contact: string|null, buckets: array<string, int>, total: int}>|null */
    private ?array $rows = null;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'code' => 'code',
            'total' => 'total',
            'oldest' => 'oldest',
        ], defaultSort: 'oldest', defaultDirection: 'desc');

        $this->today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
        $this->accounts = Account::query()->orderBy('code')->get(['id', 'code', 'name']);
        $this->accountId = $this->accounts->firstWhere('id', $request->integer('account'))?->id;
        $olderThan = $request->query('older_than');
        $this->olderThan = in_array($olderThan, self::OLDER_THAN, true) ? $olderThan : null;
    }

    /**
     * Las filas filtradas y ordenadas (sin paginar).
     *
     * @return list<array{unit_id: int, code: string, contact: string|null, buckets: array<string, int>, total: int}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $billable = app(ListBillableUnits::class)->handle();
        $aging = DebtStatus::agingPerUnit($this->today, array_column($billable, 'id'), $this->accountId);
        $described = app(DescribeUnits::class)->handle(array_keys($aging));
        $keys = array_keys(DebtStatus::bucketLabels());
        // Desde qué tramo cuenta la antigüedad mínima (0: todos).
        $from = $this->olderThan === null ? 0 : (int) array_search($this->olderThan, $keys, true);
        $search = mb_strtolower($this->listing->search);
        $rows = [];

        foreach ($billable as $unit) {
            $buckets = $aging[$unit['id']] ?? null;

            if ($buckets === null) {
                continue;
            }

            $row = [
                'unit_id' => $unit['id'],
                'code' => $unit['code'],
                'contact' => $described[$unit['id']]['billing_contact'] ?? null,
                'buckets' => $buckets,
                'total' => array_sum($buckets),
            ];

            if (array_sum(array_slice($buckets, $from)) > 0 && ($search === '' || str_contains(mb_strtolower($row['code'].' '.($row['contact'] ?? '')), $search))) {
                $rows[] = $row;
            }
        }

        usort($rows, function (array $a, array $b): int {
            $order = match ($this->listing->sort) {
                'code' => strnatcasecmp($a['code'], $b['code']),
                'total' => $a['total'] <=> $b['total'],
                // Lo más viejo primero: compara del tramo más viejo al más nuevo.
                default => array_reverse(array_values($a['buckets'])) <=> array_reverse(array_values($b['buckets'])),
            };

            return ($this->listing->direction === 'desc' ? -$order : $order) ?: strnatcasecmp($a['code'], $b['code']);
        });

        return $this->rows = $rows;
    }

    /**
     * La suma de cada tramo y el total, de las filas filtradas (no de la página).
     *
     * @return array<string, int>
     */
    public function totals(): array
    {
        $totals = array_fill_keys([...array_keys(DebtStatus::bucketLabels()), 'total'], 0);

        foreach ($this->rows() as $row) {
            foreach ($row['buckets'] as $key => $amount) {
                $totals[$key] += $amount;
            }

            $totals['total'] += $row['total'];
        }

        return $totals;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'account' => $this->accountId, 'older_than' => $this->olderThan];
    }

    public function exportTitle(): string
    {
        return __('Antigüedad de la deuda');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            __('Al :date', ['date' => $this->today->format('d/m/Y')]),
            ListFilters::account($this->accountId),
            $this->olderThan !== null ? self::olderThanLabels()[$this->olderThan] : null,
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Unidad')),
            new ExportColumn(__('Responsable de pago')),
            ...array_map(fn (string $label) => ExportColumn::money($label), array_values(DebtStatus::bucketLabels())),
            ExportColumn::money(__('Deuda total')),
        ];
    }

    public function exportCount(): int
    {
        return count($this->rows());
    }

    public function exportRows(): iterable
    {
        foreach ($this->rows() as $row) {
            yield [$row['code'], $row['contact'], ...array_values($row['buckets']), $row['total']];
        }
    }
}
