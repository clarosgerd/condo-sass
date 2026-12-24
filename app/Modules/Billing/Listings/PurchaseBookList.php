<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Expense;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Reports\ReportRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * RE3 (REP-09): el libro de compras para el contador: los egresos registrados con número de
 * factura en un rango. Sin los anulados.
 *
 * RE6 (D-04): las columnas son las del Registro de Compras del SIAT, en su orden, para copiarlas
 * al Registro Masivo. El egreso no guarda ICE, IEHD, IPJ, tasas, exentos, tasa cero, descuentos
 * ni gift card: van en 0, la base es el total y el crédito fiscal es el 13 % de la base. Al final,
 * fuera del formato, el número de egreso y el detalle para ubicarlo. El PDF, para leerlo, lleva
 * solo las columnas con datos.
 */
final class PurchaseBookList implements Exportable
{
    public readonly ReportRange $range;

    public function __construct(Request $request)
    {
        $this->range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
    }

    /**
     * @return Builder<Expense>
     */
    public function query(): Builder
    {
        return Expense::query()->whereNull('voided_at')->whereNotNull('invoice_number')
            ->whereBetween('spent_on', $this->range->bounds())
            ->with('supplier:id,name,nit')
            ->orderBy('spent_on')->orderBy('number');
    }

    /** Crédito fiscal del IVA sobre la base, en porcentaje. */
    public const CREDIT_RATE = 13;

    public function exportTitle(): string
    {
        return __('Libro de compras');
    }

    public function exportFilters(): array
    {
        return [$this->range->label(), __('Egresos con factura, sin los anulados')];
    }

    public function exportColumns(): array
    {
        $zero = fn (string $label): ExportColumn => ExportColumn::money($label, total: false, pdf: false);

        return [
            new ExportColumn(__('N.º'), ColumnType::Integer),
            (new ExportColumn(__('Especificación'), ColumnType::Integer))->excelOnly(),
            new ExportColumn(__('NIT del proveedor')),
            new ExportColumn(__('Razón social del proveedor')),
            new ExportColumn(__('Código de autorización')),
            new ExportColumn(__('Número de factura')),
            (new ExportColumn(__('Número DUI/DIM')))->excelOnly(),
            new ExportColumn(__('Fecha de la factura'), ColumnType::Date),
            ExportColumn::money(__('Importe total de la compra')),
            $zero(__('Importe ICE')),
            $zero(__('Importe IEHD')),
            $zero(__('Importe IPJ')),
            $zero(__('Tasas')),
            $zero(__('Otros no sujetos a crédito fiscal')),
            $zero(__('Importes exentos')),
            $zero(__('Compras gravadas a tasa cero')),
            ExportColumn::money(__('Subtotal'), pdf: false),
            $zero(__('Descuentos, bonificaciones y rebajas')),
            $zero(__('Importe gift card')),
            ExportColumn::money(__('Importe base para crédito fiscal')),
            ExportColumn::money(__('Crédito fiscal')),
            (new ExportColumn(__('Tipo de compra'), ColumnType::Integer))->excelOnly(),
            (new ExportColumn(__('Código de control')))->excelOnly(),
            new ExportColumn(__('Egreso')),
            (new ExportColumn(__('Detalle')))->excelOnly(),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        $i = 0;

        foreach ($this->query()->lazy(500) as $expense) {
            $base = $expense->amount;

            yield [
                ++$i,
                1,
                $expense->invoice_nit ?? $expense->supplier?->nit,
                $expense->supplier?->name,
                $expense->invoice_authorization,
                $expense->invoice_number,
                '0',
                $expense->spent_on->toDateString(),
                $expense->amount,
                0, 0, 0, 0, 0, 0, 0,
                $base,
                0, 0,
                $base,
                (int) round($base * self::CREDIT_RATE / 100),
                1,
                '0',
                $expense->label(),
                $expense->description,
            ];
        }
    }
}
