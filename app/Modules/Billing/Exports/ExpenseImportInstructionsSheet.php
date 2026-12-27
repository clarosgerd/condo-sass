<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ExpenseImportColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * EG2: hoja de instrucciones de la plantilla de egresos, con las cuentas de egreso y los proveedores
 * del condominio, para copiarlos tal cual. No se importa.
 */
final class ExpenseImportInstructionsSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /** @var list<int> filas en negrita (los títulos) */
    private array $bold = [1];

    public function array(): array
    {
        $c = ExpenseImportColumns::COLUMNS;
        $rows = [
            [__('Columna'), __('Obligatoria'), __('Qué va')],
            [$c['spent_on'], __('Sí'), __('Día del gasto, como 05/12/2026. No puede ser futuro.')],
            [$c['account'], __('Sí'), __('Código de una cuenta de egreso activa (abajo están las del condominio).')],
            [$c['description'], __('Sí'), __('Qué se pagó, por ejemplo Luz de áreas comunes de noviembre.')],
            [$c['amount'], __('Sí'), __('Mayor que cero, con punto o coma para los centavos: 385.50.')],
            [$c['method'], __('Sí'), __('Efectivo, Transferencia, Cheque o QR.')],
            [$c['supplier'], __('No'), __('Nombre de un proveedor activo, tal como está cargado (abajo). Vacío: sin proveedor.')],
            [$c['reference'], __('No'), __('N.º de transacción o de cheque.')],
            [$c['invoice_number'], __('No'), __('Para el libro de compras. Solo números, sin letras ni guiones.')],
            [$c['invoice_nit'], __('No'), __('NIT del proveedor en la factura, solo números.')],
            [$c['invoice_authorization'], __('Si hay factura'), __('Código de autorización o CUF de la factura. Obligatorio si cargás el N.º de factura.')],
            [],
            [__('Cómo se carga')],
            [__('Una fila por egreso. Cada fila se registra por separado: las que tienen error vuelven en un archivo para corregir y subir de nuevo.')],
            [__('Una fila igual a un egreso ya registrado (fecha, cuenta, monto y detalle) no se carga dos veces.')],
            [],
            [__('Cuentas de egreso')],
        ];
        $this->bold = [1, 13, 17];

        foreach (Account::query()->where('type', AccountType::Expense)->where('is_active', true)->orderBy('code')->get(['code', 'name']) as $account) {
            $rows[] = [$account->code, $account->name];
        }

        $rows[] = [];
        $rows[] = [__('Proveedores')];
        $this->bold[] = count($rows);

        foreach (Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name') as $name) {
            $rows[] = [$name];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return array_fill_keys($this->bold, ['font' => ['bold' => true]]);
    }

    public function title(): string
    {
        return __('Instrucciones');
    }
}
