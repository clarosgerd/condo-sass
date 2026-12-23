<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Support\BudgetExecution;
use App\Modules\Billing\Support\Budgets;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Illuminate\Http\Request;

/**
 * PR2 (PRE-03): la ejecución del presupuesto aprobado, como la pantalla: el mes elegido y el
 * acumulado. Las filas de totales vienen armadas: mezclan ingresos y egresos.
 *
 * @phpstan-import-type Line from BudgetExecution
 */
final class BudgetExecutionList implements Exportable
{
    public readonly int $year;

    public readonly int $month;

    public function __construct(Request $request)
    {
        $this->year = self::year($request);
        $month = $request->integer('month');
        $this->month = $month >= 1 && $month <= 12 ? $month : BudgetExecution::defaultMonth($this->year);
    }

    public static function year(Request $request): int
    {
        $current = Budgets::thisYear();
        $year = $request->integer('year', $current);

        return $year >= 2000 && $year <= $current + 1 ? $year : $current;
    }

    public function exportTitle(): string
    {
        return __('Ejecución del presupuesto');
    }

    public function exportFilters(): array
    {
        return [__(':year, acumulado de enero a :month', [
            'year' => $this->year,
            'month' => mb_strtolower(now()->setDate($this->year, $this->month, 1)->translatedFormat('F')),
        ])];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Cuenta')),
            ExportColumn::money(__('Presupuesto del mes'), total: false),
            ExportColumn::money(__('Real del mes'), total: false),
            ExportColumn::money(__('Presupuesto acumulado'), total: false),
            ExportColumn::money(__('Real acumulado'), total: false),
            ExportColumn::money(__('Diferencia'), total: false),
            new ExportColumn(__('% ejecutado'), ColumnType::Integer),
            ExportColumn::money(__('Presupuesto del año'), total: false),
        ];
    }

    public function exportCount(): int
    {
        return count(iterator_to_array($this->exportRows(), false));
    }

    public function exportRows(): iterable
    {
        $data = BudgetExecution::for($this->year, $this->month);

        if ($data === null) {
            return;
        }

        yield self::heading(__('Ingresos'));
        foreach ($data['income'] as $line) {
            yield self::line($line);
        }
        yield self::line($data['income_total']);

        yield self::heading(__('Egresos'));
        foreach ($data['expenses'] as $line) {
            yield self::line($line);
        }
        yield self::line($data['expense_total']);
        yield self::line($data['result']);
    }

    /**
     * @param  Line  $line
     * @return list<string|int|null>
     */
    private static function line(array $line): array
    {
        return [$line['account'], $line['month_budget'], $line['month_actual'], $line['ytd_budget'], $line['ytd_actual'], $line['difference'], $line['percent'], $line['year_budget']];
    }

    /** @return list<string|int|null> */
    private static function heading(string $label): array
    {
        return array_merge([$label], array_fill(0, 7, null));
    }
}
