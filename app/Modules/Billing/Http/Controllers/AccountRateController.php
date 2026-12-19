<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\DeleteAccountRate;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Http\Requests\AccountRateRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use App\Modules\Billing\Support\RateSchedule;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * E3 (BIL-02): tarifas por cuenta. Cada cuenta tiene versiones por mes; la que vale en un mes es la
 * última que empieza ese mes o antes. La autorización va en cada ruta (`can:`).
 */
final class AccountRateController extends Controller
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(): Response
    {
        $month = $this->condominium->handle()['current_month'];

        $accounts = Account::query()
            ->where('type', 'income')
            ->orderByDesc('is_active')->orderByDesc('is_system')->orderBy('code')
            ->get()
            ->map(function (Account $account) use ($month) {
                $current = RateSchedule::inEffect($account, $month);
                $next = $account->rates()->where('effective_from', '>', $month->toDateString())->orderBy('effective_from')->first();

                return [
                    'id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->name,
                    'is_active' => $account->is_active,
                    'current' => $current === null ? null : $this->presentRate($current),
                    'next_from' => $next?->effective_from->format('Y-m'),
                ];
            });

        return Inertia::render('condominium/billing/rates/index', [
            'accounts' => $accounts,
            'month' => $month->format('Y-m'),
        ]);
    }

    public function show(Request $request, Account $account, ListBillableUnits $units): Response
    {
        $currentMonth = $this->condominium->handle()['current_month'];
        $month = $this->monthFrom($request) ?? $currentMonth;
        $rate = RateSchedule::inEffect($account, $month);
        $rows = RateSchedule::rows($rate, $units->handle());

        return Inertia::render('condominium/billing/rates/show', [
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'is_active' => $account->is_active],
            'month' => $month->format('Y-m'),
            'current_month' => $currentMonth->format('Y-m'),
            'rate' => $rate === null ? null : $this->presentRate($rate),
            'versions' => $account->rates()->orderByDesc('effective_from')->get()
                ->map(fn (AccountRate $version) => [
                    'id' => $version->id,
                    'effective_from' => $version->effective_from->format('Y-m'),
                    'method_label' => $version->method->label(),
                ]),
            'units' => $rows,
            'totals' => [
                'units' => count($rows),
                'amount' => array_sum(array_map(fn (array $row) => $row['amount'] ?? 0, $rows)),
                'without_amount' => count(array_filter($rows, fn (array $row) => $row['amount'] === null)),
                'aliquot' => $this->aliquotSum($rows),
            ],
            'methods' => array_map(fn (RateMethod $method) => ['value' => $method->value, 'label' => $method->label()], RateMethod::cases()),
            'unit_types' => ListBillableUnits::types(),
            'can' => [
                'manage' => Gate::allows('manageRates', $account),
            ],
        ]);
    }

    public function update(AccountRateRequest $request, Account $account, SaveAccountRate $save): RedirectResponse
    {
        $rate = $save->handle($account, $request->rateData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tarifa de :code guardada desde :month.', [
            'code' => $account->code,
            'month' => $rate->effective_from->format('m/Y'),
        ])]);

        return to_route('condominium.billing.rates.show', ['account' => $account, 'mes' => $rate->effective_from->format('Y-m')]);
    }

    public function destroy(Account $account, AccountRate $rate, DeleteAccountRate $delete): RedirectResponse
    {
        $rate->setRelation('account', $account);
        $delete->handle($rate);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Se quitó la tarifa desde :month.', ['month' => $rate->effective_from->format('m/Y')])]);

        return to_route('condominium.billing.rates.show', $account);
    }

    /**
     * @return array{id: int, effective_from: string, method: string, method_label: string, amount: int|null, amount_input: string|null, amounts_by_type: array<string, int>|null, amounts_by_type_input: array<string, string>}
     */
    private function presentRate(AccountRate $rate): array
    {
        return [
            'id' => $rate->id,
            'effective_from' => $rate->effective_from->format('Y-m'),
            'method' => $rate->method->value,
            'method_label' => $rate->method->label(),
            'amount' => $rate->amount,
            'amount_input' => $rate->amount === null ? null : Money::toInput($rate->amount),
            'amounts_by_type' => $rate->amounts_by_type,
            'amounts_by_type_input' => array_map(fn (int $minor) => Money::toInput($minor), $rate->amounts_by_type ?? []),
        ];
    }

    private function monthFrom(Request $request): ?CarbonImmutable
    {
        $month = $request->query('mes');

        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }

    /**
     * Suma de alícuotas, en texto con 5 decimales y sin float.
     *
     * @param  list<array{aliquot: string|null}>  $rows
     */
    private function aliquotSum(array $rows): string
    {
        $scaled = 0;

        foreach ($rows as $row) {
            if ($row['aliquot'] !== null) {
                [$whole, $decimals] = array_pad(explode('.', $row['aliquot'], 2), 2, '');
                $scaled += (int) $whole * 100_000 + (int) str_pad(substr($decimals, 0, 5), 5, '0');
            }
        }

        return intdiv($scaled, 100_000).'.'.str_pad((string) ($scaled % 100_000), 5, '0', STR_PAD_LEFT);
    }
}
