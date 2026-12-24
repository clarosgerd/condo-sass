<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Support\StatementMovements;
use App\Modules\Billing\Support\StatementReconciliation;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Illuminate\Http\Request;

/**
 * CO2b (CON-05): el reporte de conciliación de un extracto, para el contador: el saldo del banco, el
 * del sistema, lo que está en tránsito, lo registrado después, lo que no corresponde y la
 * diferencia; después, cada línea del extracto con lo que la explica. De un extracto cerrado, los
 * números del cierre.
 */
final class BankReconciliationList implements Exportable
{
    public readonly BankStatement $statement;

    public function __construct(Request $request)
    {
        $this->statement = BankStatement::query()->with('treasury')->findOrFail($request->integer('statement'));
    }

    public function exportTitle(): string
    {
        return __('Conciliación de :name', ['name' => $this->statement->treasury->name]);
    }

    public function exportFilters(): array
    {
        return [
            __('Extracto del :from al :to', ['from' => $this->statement->period_from->format('d/m/Y'), 'to' => $this->statement->period_to->format('d/m/Y')]),
            $this->statement->isClosed()
                ? __('Cerrada el :date', ['date' => $this->statement->closed_at?->format('d/m/Y')])
                : __('Sin cerrar: los números pueden cambiar'),
        ];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Sección')),
            new ExportColumn(__('Fecha'), ColumnType::Date),
            new ExportColumn(__('Concepto')),
            new ExportColumn(__('Detalle')),
            ExportColumn::money(__('Monto'), total: false),
        ];
    }

    public function exportCount(): int
    {
        return count(iterator_to_array($this->exportRows(), false));
    }

    public function exportRows(): iterable
    {
        $result = StatementReconciliation::current($this->statement);
        $to = $this->statement->period_to->format('d/m/Y');
        $summary = self::t('Resumen');

        yield [$summary, null, self::t('Saldo final según el banco'), $to, $result['bank']];
        yield [$summary, null, self::t('En tránsito'), self::t('En el sistema; el banco todavía no lo muestra'), $result['transit_total']];
        yield [$summary, null, self::t('Menos: registrado después en el sistema'), self::t('El banco ya lo tiene'), $result['later_total']];
        yield [$summary, null, self::t('Menos: líneas que no corresponden'), null, $result['ignored_total']];
        yield [$summary, null, self::t('Debería dar el sistema'), null, $result['bank'] + $result['transit_total'] - $result['later_total'] - $result['ignored_total']];
        yield [$summary, null, self::t('Saldo en el sistema'), $result['system'] === null ? self::t('La cuenta no tiene saldo inicial') : $to, $result['system']];
        yield [$summary, null, self::t('Diferencia'), $result['unresolved'] > 0 ? self::choice('{1} Queda una línea por revisar|[2,*] Quedan :count líneas por revisar', $result['unresolved'], ['count' => $result['unresolved']]) : null, $result['difference']];

        foreach ([[self::t('En tránsito'), $result['transit']], [self::t('Registrado después'), $result['later']], [self::t('No corresponde'), $result['ignored']]] as [$section, $items]) {
            foreach ($items as $item) {
                yield [$section, $item['date'], $item['label'], $item['detail'], $item['amount']];
            }
        }

        $movements = collect(StatementMovements::all($this->statement->treasury))->keyBy(fn (array $movement): string => StatementMovements::key($movement['type'], $movement['id']));
        $status = ['pending' => self::t('Por revisar'), 'proposed' => self::t('Propuesta'), 'matched' => self::t('Conciliada'), 'registered' => self::t('Registrada'), 'ignored' => self::t('No corresponde')];

        foreach ($this->statement->lines()->with('matches')->orderBy('posted_on')->orderBy('row')->get() as $line) {
            /** @var BankStatementLine $line */
            $explained = $line->matches->map(fn (BankStatementMatch $match): string => $movements->get(StatementMovements::key($match->movement_type, $match->movement_id))['label'] ?? '—')->implode('; ');
            $detail = trim(($status[$line->status] ?? $line->status).($explained !== '' ? ': '.$explained : '').($line->note !== null ? ' · '.$line->note : ''));

            yield [self::t('Extracto'), $line->posted_on->toDateString(), $line->description, $detail, $line->amount];
        }
    }

    /** @param  array<string, mixed>  $replace */
    private static function t(string $key, array $replace = []): string
    {
        return (string) __($key, $replace);
    }

    /** @param  array<string, mixed>  $replace */
    private static function choice(string $key, int $count, array $replace = []): string
    {
        return trans_choice($key, $count, $replace);
    }
}
