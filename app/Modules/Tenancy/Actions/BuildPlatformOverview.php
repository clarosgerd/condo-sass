<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionChargeLine;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Platform\ResidentDebt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PL3 (doc 21): el tablero de consolidación del superadmin. Tres partes:
 *
 * - Finanzas: lo facturado y lo cobrado en cada uno de los últimos 12 meses, lo que se debe hoy y su
 *   antigüedad (al día, 1–30, 31–60 y más de 60 días desde el vencimiento), por administradora.
 * - Por condominio: sus viviendas, el último uso facturado y la morosidad de sus residentes, solo en
 *   totales (ResidentDebt, que implementa Billing).
 * - Uso y crecimiento: lo activo hoy y, por mes, las administradoras cobradas y sus viviendas
 *   facturables según lo guardado en cada cobro (no se reconstruye desde fechas de alta).
 *
 * Entran las administradoras activas y las suspendidas; las solicitudes pendientes o rechazadas no.
 * Solo lectura.
 */
final class BuildPlatformOverview
{
    public const array BUCKETS = ['current', 'd1_30', 'd31_60', 'd61'];

    public function __construct(private readonly ResidentDebt $residents) {}

    /**
     * @return array{
     *     today: string,
     *     finance: array{months: list<array{month: string, billed: int, collected: int}>, balance: int, overdue: int, owing: int, aging: array<string, int>},
     *     organizations: list<array{id: int, name: string, status: string, plan: string|null, units: int, max_units: int|null, balance: int, overdue: int, overdue_days: int|null, bucket: string|null, condominiums: list<array{id: int, name: string, units: int, last_usage: array{month: string, amount: int}|null, residents: array{overdue: int, units_overdue: int, issued: int, collected: int}|null}>}>,
     *     growth: array{organizations: int, condominiums: int, units: int, users: int, exceeding: int, months: list<array{month: string, organizations: int, units: int}>}
     * }
     */
    public function handle(?CarbonImmutable $today = null): array
    {
        $today = ($today ?? SubscriptionAccount::today())->startOfDay();
        $from = $today->startOfMonth()->subMonths(11);

        $organizations = Organization::query()->with('plan')
            ->whereIn('status', [OrganizationStatus::Active, OrganizationStatus::Suspended])
            ->orderBy('name')->get();
        $ids = array_values(array_map('intval', $organizations->modelKeys()));

        $condominiums = Condominium::query()->whereIn('organization_id', $ids)->orderBy('name')->get(['id', 'organization_id', 'name']);
        $condominiumIds = array_values(array_map('intval', $condominiums->modelKeys()));
        $units = DB::table('units')->whereIn('condominium_id', $condominiumIds)->where('is_active', true)
            ->whereIn('type', OrganizationUsage::BILLABLE_TYPES)
            ->groupBy('condominium_id')->selectRaw('condominium_id, count(*) as total')->pluck('total', 'condominium_id');
        $residents = $this->residents->forCondominiums($condominiumIds, $today);
        $lastUsage = $this->lastUsage($condominiumIds);

        [$accounts, $aging] = $this->aging($ids, $today);

        $rows = [];
        $finance = ['balance' => 0, 'overdue' => 0, 'owing' => 0];

        foreach ($organizations as $organization) {
            $account = $accounts[$organization->id];
            $orgCondominiums = $condominiums->where('organization_id', $organization->id)->values();
            $orgUnits = 0;
            $list = [];

            foreach ($orgCondominiums as $condominium) {
                $count = (int) ($units[$condominium->id] ?? 0);
                $orgUnits += $count;
                $list[] = [
                    'id' => $condominium->id,
                    'name' => $condominium->name,
                    'units' => $count,
                    'last_usage' => $lastUsage[$condominium->id] ?? null,
                    'residents' => $residents[$condominium->id] ?? null,
                ];
            }

            $rows[] = [
                'id' => $organization->id,
                'name' => $organization->name,
                'status' => $organization->status->value,
                'plan' => $organization->plan?->name,
                'units' => $orgUnits,
                'max_units' => $organization->plan?->max_units,
                'balance' => $account['balance'],
                'overdue' => $account['overdue'],
                'overdue_days' => $account['overdue_days'],
                'bucket' => $account['bucket'],
                'condominiums' => $list,
            ];

            $finance['balance'] += max(0, $account['balance']);
            $finance['overdue'] += $account['overdue'];
            $finance['owing'] += $account['balance'] > 0 ? 1 : 0;
        }

        // Los que deben primero, del más atrasado al menos.
        usort($rows, fn (array $a, array $b): int => [$b['overdue_days'] ?? -1, $b['balance'], $a['name']] <=> [$a['overdue_days'] ?? -1, $a['balance'], $b['name']]);

        return [
            'today' => $today->toDateString(),
            'finance' => [...$finance, 'aging' => $aging, 'months' => $this->months($from, $today)],
            'organizations' => $rows,
            'growth' => $this->growth($organizations->where('status', OrganizationStatus::Active)->count(), $condominiumIds, (int) $units->sum(), $rows, $from),
        ];
    }

    /**
     * Lo pendiente de cada administradora, repartido por antigüedad (pagos del cobro más viejo al más
     * nuevo, como SubscriptionAccount).
     *
     * @param  list<int>  $ids
     * @return array{0: array<int, array{balance: int, overdue: int, overdue_days: int|null, bucket: string|null}>, 1: array<string, int>}
     */
    private function aging(array $ids, CarbonImmutable $today): array
    {
        $charges = SubscriptionCharge::query()->current()->whereIn('organization_id', $ids)
            ->orderBy('period')->orderBy('id')->get(['id', 'organization_id', 'amount', 'due_date'])
            ->groupBy('organization_id');
        $paid = SubscriptionPayment::query()->current()->whereIn('organization_id', $ids)
            ->groupBy('organization_id')->selectRaw('organization_id, sum(amount) as total')->pluck('total', 'organization_id');

        $totals = array_fill_keys(self::BUCKETS, 0);
        $accounts = [];

        foreach ($ids as $id) {
            $list = array_values($charges->get($id, collect())->all());
            $totalPaid = (int) ($paid[$id] ?? 0);
            $pending = SubscriptionAccount::pendingByCharge($list, $totalPaid);
            $billed = array_sum(array_map(fn (SubscriptionCharge $charge): int => $charge->amount, $list));
            $overdue = 0;
            $oldest = null;

            foreach ($list as $charge) {
                $amount = $pending[$charge->id];

                if ($amount === 0) {
                    continue;
                }

                $days = $charge->due_date->lt($today) ? (int) $charge->due_date->diffInDays($today) : 0;
                $totals[self::bucket($days)] += $amount;

                if ($days > 0) {
                    $overdue += $amount;
                    $oldest = max($oldest ?? 0, $days);
                }
            }

            $balance = $billed - $totalPaid;
            $accounts[$id] = [
                'balance' => $balance,
                'overdue' => $overdue,
                'overdue_days' => $oldest,
                'bucket' => $balance > 0 ? self::bucket($oldest ?? 0) : null,
            ];
        }

        return [$accounts, $totals];
    }

    private static function bucket(int $days): string
    {
        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => 'd1_30',
            $days <= 60 => 'd31_60',
            default => 'd61',
        };
    }

    /**
     * @return list<array{month: string, billed: int, collected: int}>
     */
    private function months(CarbonImmutable $from, CarbonImmutable $today): array
    {
        $billed = SubscriptionCharge::query()->current()->where('period', '>=', $from->toDateString())
            ->groupBy('period')->selectRaw('period, sum(amount) as total')->pluck('total', 'period')
            ->mapWithKeys(fn ($total, $period): array => [CarbonImmutable::parse((string) $period)->format('Y-m') => (int) $total]);
        $collected = SubscriptionPayment::query()->current()->where('paid_on', '>=', $from->toDateString())
            ->selectRaw("to_char(paid_on, 'YYYY-MM') as month, sum(amount) as total")->groupBy('month')->pluck('total', 'month');

        $months = [];

        for ($month = $from; $month->lte($today); $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $months[] = ['month' => $key, 'billed' => (int) ($billed[$key] ?? 0), 'collected' => (int) ($collected[$key] ?? 0)];
        }

        return $months;
    }

    /**
     * El último uso facturado de cada condominio, en un cobro vigente.
     *
     * @param  list<int>  $condominiumIds
     * @return array<int, array{month: string, amount: int}>
     */
    private function lastUsage(array $condominiumIds): array
    {
        $lines = SubscriptionChargeLine::query()
            ->where('kind', SubscriptionChargeLine::USAGE)
            ->whereIn('source_condominium_id', $condominiumIds)
            ->whereHas('charge', fn ($charge) => $charge->whereNull('voided_at'))
            ->orderBy('usage_period')->orderBy('id')
            ->get(['source_condominium_id', 'usage_period', 'amount']);

        $result = [];

        foreach ($lines as $line) {
            $result[(int) $line->source_condominium_id] = ['month' => $line->usage_period?->format('Y-m') ?? '', 'amount' => $line->amount];
        }

        return $result;
    }

    /**
     * @param  list<int>  $condominiumIds
     * @param  list<array{units: int, max_units: int|null}>  $rows
     * @return array{organizations: int, condominiums: int, units: int, users: int, exceeding: int, months: list<array{month: string, organizations: int, units: int}>}
     */
    private function growth(int $active, array $condominiumIds, int $units, array $rows, CarbonImmutable $from): array
    {
        $history = SubscriptionCharge::query()->current()->where('period', '>=', $from->toDateString())
            ->groupBy('period')->orderBy('period')
            ->selectRaw('period, count(distinct organization_id) as organizations, sum(billable_units) as units')->get();

        return [
            'organizations' => $active,
            'condominiums' => count($condominiumIds),
            'units' => $units,
            'users' => (int) DB::table('memberships')->whereIn('condominium_id', $condominiumIds)
                ->where('status', Membership::STATUS_ACTIVE)->distinct()->count('user_id'),
            'exceeding' => count(array_filter($rows, fn (array $row): bool => $row['max_units'] !== null && $row['units'] > $row['max_units'])),
            'months' => array_values($history->map(fn (SubscriptionCharge $row): array => [
                'month' => $row->period->format('Y-m'),
                'organizations' => (int) $row->getAttribute('organizations'),
                'units' => (int) $row->getAttribute('units'),
            ])->all()),
        ];
    }
}
