<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\IncomeAndExpenses;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Illuminate\Http\Request;

/**
 * RE3 (REP-08): ingresos y egresos de un año, mes a mes, como la pantalla. Las filas de totales
 * vienen armadas: las columnas no se suman al final, porque mezclan ingresos y egresos.
 */
final class IncomeAndExpensesList implements Exportable
{
    public readonly int $year;

    public function __construct(Request $request)
    {
        $this->year = self::year($request);
    }

    public static function year(Request $request): int
    {
        $current = app(DescribeActiveCondominium::class)->handle()['current_month']->year;
        $year = $request->integer('year', $current);

        return $year >= 2000 && $year <= $current ? $year : $current;
    }

    public function exportTitle(): string
    {
        return __('Ingresos y egresos');
    }

    public function exportFilters(): array
    {
        return [__('Año :year, comparado con :previous', ['year' => $this->year, 'previous' => $this->year - 1])];
    }

    public function exportColumns(): array
    {
        $months = [__('Ene'), __('Feb'), __('Mar'), __('Abr'), __('May'), __('Jun'), __('Jul'), __('Ago'), __('Sep'), __('Oct'), __('Nov'), __('Dic')];

        return [
            new ExportColumn(__('Concepto')),
            ...array_map(fn (string $month) => ExportColumn::money($month, total: false), $months),
            ExportColumn::money(__('Total'), total: false),
            ExportColumn::money(__('Año anterior'), total: false),
        ];
    }

    public function exportCount(): int
    {
        return count(iterator_to_array($this->exportRows(), false));
    }

    public function exportRows(): iterable
    {
        $data = IncomeAndExpenses::year($this->year);
        $line = self::line(...);
        $heading = self::heading(...);

        yield $heading(__('Ingresos'));
        foreach ($data['income'] as $row) {
            yield $line($row['account'], $row);
        }
        yield $line(__('A cuenta (saldo a favor)'), $data['credit']);
        yield $line(__('Reintegros'), $data['refunds']);
        yield $line(__('Total ingresos'), $data['income_total']);

        yield $heading(__('Egresos'));
        foreach ($data['expenses'] as $row) {
            yield $line($row['account'], $row);
        }
        yield $line(__('Total egresos'), $data['expense_total']);
        yield $line(__('Resultado (ingresos − egresos)'), $data['result']);

        if ($data['custody'] !== []) {
            yield $heading(__('En custodia (garantías; no son ingreso)'));
            foreach ($data['custody'] as $row) {
                yield $line($row['account'], $row);
            }
        }
    }

    /**
     * @param  array{values: list<int>, total: int, previous: int}  $line
     * @return list<string|int|null>
     */
    private static function line(string $label, array $line): array
    {
        return array_merge([$label], $line['values'], [$line['total'], $line['previous']]);
    }

    /** @return list<string|int|null> */
    private static function heading(string $label): array
    {
        return array_merge([$label], array_fill(0, 14, null));
    }
}
