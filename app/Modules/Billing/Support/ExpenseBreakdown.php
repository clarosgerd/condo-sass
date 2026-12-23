<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Shared\Reports\ReportRange;

/**
 * @internal RE3 (REP-08): los egresos registrados (sin los anulados) de un rango, por proveedor y
 * por cuenta, con su parte del total. Los que no tienen proveedor van en una fila aparte.
 */
final class ExpenseBreakdown
{
    /**
     * @return list<array{id: int|null, name: string, count: int, amount: int, share: int}>
     */
    public static function bySupplier(ReportRange $range): array
    {
        $names = Supplier::query()->pluck('name', 'id');

        return self::group($range, 'supplier_id', fn (?int $id) => $id === null ? __('Sin proveedor') : (string) ($names[$id] ?? '#'.$id));
    }

    /**
     * @return list<array{id: int|null, name: string, count: int, amount: int, share: int}>
     */
    public static function byAccount(ReportRange $range): array
    {
        $names = Account::query()->get(['id', 'code', 'name'])->mapWithKeys(fn (Account $account) => [$account->id => $account->code.' · '.$account->name]);

        return self::group($range, 'account_id', fn (?int $id) => (string) ($names[$id] ?? '#'.$id));
    }

    /**
     * @param  'supplier_id'|'account_id'  $column
     * @param  callable(int|null): string  $name
     * @return list<array{id: int|null, name: string, count: int, amount: int, share: int}>
     */
    private static function group(ReportRange $range, string $column, callable $name): array
    {
        $rows = Expense::query()->whereNull('voided_at')->whereBetween('spent_on', $range->bounds())
            ->groupBy($column)
            ->selectRaw("{$column} as id, count(*)::int as count, sum(amount)::bigint as amount")
            ->toBase()->get();
        $total = (int) $rows->sum('amount');

        $lines = array_values($rows->map(function (object $row) use ($name, $total): array {
            $id = data_get($row, 'id');
            $amount = (int) data_get($row, 'amount');

            return [
                'id' => $id === null ? null : (int) $id,
                'name' => $name($id === null ? null : (int) $id),
                'count' => (int) data_get($row, 'count'),
                'amount' => $amount,
                // En puntos básicos (2550 = 25,50 %), para no perder los chicos.
                'share' => $total === 0 ? 0 : intdiv($amount * 10_000, $total),
            ];
        })->all());

        usort($lines, fn (array $a, array $b) => [$b['amount'], $a['name']] <=> [$a['amount'], $b['name']]);

        return $lines;
    }
}
