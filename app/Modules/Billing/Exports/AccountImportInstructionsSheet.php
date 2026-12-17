<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\AccountImportColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * E2: hoja de instrucciones de la plantilla de cuentas. No se importa.
 */
final class AccountImportInstructionsSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function array(): array
    {
        $c = AccountImportColumns::COLUMNS;

        return [
            [__('Columna'), __('Obligatoria'), __('Qué va')],
            [$c['code'], __('Sí'), __('De 2 a 10 letras o números, sin espacios; por ejemplo EXTRA. Es la clave: si ya existe, se actualiza.')],
            [$c['name'], __('Sí'), __('Nombre de la cuenta, por ejemplo Cuotas extraordinarias.')],
            [$c['type'], __('No'), __('Ingreso o Egreso. Vacío: Ingreso (o el que ya tenía).')],
            [$c['is_active'], __('No'), __('Sí o No. Vacío: Sí (o lo que ya tenía).')],
            [],
            [__('Cómo se carga')],
            [__('Una fila por cuenta. Se puede volver a importar el mismo archivo: no duplica, actualiza.')],
            [__('De las cuentas del sistema (EXPEN) solo se cambia el nombre.')],
            [],
            [__('Ejemplo')],
            array_values($c),
            ['EXTRA', __('Cuotas extraordinarias'), __('Ingreso'), __('Sí')],
            ['AGUA', __('Consumo de agua'), __('Ingreso'), __('Sí')],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]], 7 => ['font' => ['bold' => true]], 11 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return __('Instrucciones');
    }
}
