<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Reports\ReportRange;

/**
 * @internal RE3 (REP-09): el libro por cuenta para el contador. Cada cobro aplicado a un cargo de
 * la cuenta (con la fecha y el recibo del abono) y cada egreso registrado en ella, en un rango.
 * Lo cobrado a cuenta y los reintegros no son de ninguna cuenta: están en Ingresos y egresos.
 */
final class AccountBook
{
    /**
     * @return list<array{key: string, account_id: int, account: string, date: string, kind: string, kind_label: string, document: string, party: string|null, detail: string, income: int, expense: int, link: array{type: string, id: int}}>
     */
    public static function rows(ReportRange $range, ?int $accountId): array
    {
        $accounts = Account::query()->get(['id', 'code', 'name'])->keyBy('id');

        $allocations = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->whereBetween('payments.paid_on', $range->bounds())
            ->when($accountId !== null, fn ($query) => $query->where('charges.account_id', $accountId))
            ->select(['payment_allocations.id', 'payment_allocations.amount', 'payments.id as payment_id', 'payments.paid_on', 'payments.receipt_number', 'payments.unit_id', 'charges.account_id', 'charges.concept'])
            ->toBase()->get();
        $units = app(DescribeUnits::class)->handle(array_values(array_unique(array_map('intval', $allocations->pluck('unit_id')->all()))));

        $expenses = Expense::query()->whereNull('voided_at')->whereBetween('spent_on', $range->bounds())
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->with('supplier:id,name')
            ->get();

        $rows = [];
        $accountLabel = fn (int $id) => isset($accounts[$id]) ? $accounts[$id]->code.' · '.$accounts[$id]->name : '#'.$id;

        foreach ($allocations as $allocation) {
            $account = (int) data_get($allocation, 'account_id');
            $unit = (int) data_get($allocation, 'unit_id');
            $rows[] = [
                'key' => 'a'.(int) data_get($allocation, 'id'),
                'account_id' => $account,
                'account' => $accountLabel($account),
                'date' => substr((string) data_get($allocation, 'paid_on'), 0, 10),
                'kind' => 'payment',
                'kind_label' => __('Cobro'),
                'document' => __('Recibo :number', ['number' => ReceiptNumber::format((int) data_get($allocation, 'receipt_number'))]),
                'party' => $units[$unit]['code'] ?? null,
                'detail' => (string) data_get($allocation, 'concept'),
                'income' => (int) data_get($allocation, 'amount'),
                'expense' => 0,
                'link' => ['type' => 'payment', 'id' => (int) data_get($allocation, 'payment_id')],
            ];
        }

        foreach ($expenses as $expense) {
            $rows[] = [
                'key' => 'e'.$expense->id,
                'account_id' => $expense->account_id,
                'account' => $accountLabel($expense->account_id),
                'date' => $expense->spent_on->toDateString(),
                'kind' => 'expense',
                'kind_label' => __('Egreso'),
                'document' => $expense->label(),
                'party' => $expense->supplier?->name,
                'detail' => $expense->description,
                'income' => 0,
                'expense' => $expense->amount,
                'link' => ['type' => 'expense', 'id' => $expense->id],
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['account'], $a['date'], $a['kind'], $a['document']] <=> [$b['account'], $b['date'], $b['kind'], $b['document']]);

        return $rows;
    }
}
