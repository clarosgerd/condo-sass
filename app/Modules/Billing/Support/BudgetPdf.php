<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;

/**
 * @internal PR2 (PRE-05): el presupuesto aprobado para residentes, en PDF (A4): el total del año
 * por cuenta y los totales por mes. Sin notas.
 */
final class BudgetPdf
{
    public static function render(Budget $budget): Document
    {
        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'tempDir' => storage_path('framework')])
            ->loadView('billing::budgets.residents', self::viewData($budget))
            ->setPaper('a4');
    }

    /** @return array<string, mixed> */
    public static function viewData(Budget $budget): array
    {
        $place = app(DescribeActiveCondominium::class)->handle();
        $amounts = $budget->amounts();
        $accounts = Account::query()->whereIn('id', array_keys($amounts))->orderBy('code')->get(['id', 'code', 'name', 'type']);
        $section = fn (AccountType $type): array => $accounts->where('type', $type)->map(fn (Account $account): array => [
            'account' => $account->code.' · '.$account->name,
            'total' => array_sum($amounts[$account->id]),
        ])->values()->all();
        $months = fn (AccountType $type): array => array_map(
            fn (int $i): int => (int) $accounts->where('type', $type)->sum(fn (Account $account): int => $amounts[$account->id][$i]),
            range(0, 11),
        );
        $income = $months(AccountType::Income);
        $expenses = $months(AccountType::Expense);

        return [
            'condominium' => ['name' => $place['name'], 'address' => $place['address']],
            'year' => $budget->year,
            'version' => $budget->version,
            'approved' => $budget->approved_at?->setTimezone($place['timezone'])->format('d/m/Y'),
            'income' => $section(AccountType::Income),
            'expenses' => $section(AccountType::Expense),
            'months' => array_map(fn (int $i): array => [
                'label' => ucfirst(now()->setDate($budget->year, $i + 1, 1)->translatedFormat('M')),
                'income' => $income[$i],
                'expenses' => $expenses[$i],
                'result' => $income[$i] - $expenses[$i],
            ], range(0, 11)),
            'income_total' => array_sum($income),
            'expense_total' => array_sum($expenses),
            'money' => fn (mixed $amount): string => Money::format((int) $amount, $place['currency']),
        ];
    }
}
