<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exports;

use App\Modules\Billing\Support\ConsumptionImportColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * F4: hoja de instrucciones de la plantilla de consumos. No se importa.
 */
final class ConsumptionImportInstructionsSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(private readonly string $account, private readonly string $month) {}

    public function array(): array
    {
        $c = ConsumptionImportColumns::COLUMNS;

        return [
            [__('Consumos de :account de :month', ['account' => $this->account, 'month' => $this->month])],
            [],
            [__('Columna'), __('Obligatoria'), __('Qué va')],
            [$c['unit'], __('Sí'), __('El código de la unidad, por ejemplo A-101. La plantilla ya trae las que reciben cargos.')],
            [$c['previous'], __('Con lecturas'), __('Lectura del mes anterior. La plantilla la trae de la última carga, si hubo.')],
            [$c['current'], __('Con lecturas'), __('Lectura de este mes; no puede ser menor que la anterior. Hasta 3 decimales.')],
            [$c['amount'], __('Sin lecturas'), __('Monto a cobrar, por ejemplo 85.50. Si está, se usa este y no el cálculo por lecturas.')],
            [],
            [__('Cómo se calcula')],
            [__('Con lecturas: (actual − anterior) × el precio por unidad de consumo que se indica al subir el archivo.')],
            [__('Una unidad con consumo 0 no recibe cargo, pero su lectura se guarda para el mes siguiente.')],
            [__('Una fila sin datos se ignora. Las filas con errores no se importan y se pueden bajar para corregirlas.')],
            [__('Volver a subir el archivo no duplica: una unidad que ya tiene el cargo del mes da error.')],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]], 3 => ['font' => ['bold' => true]], 9 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return __('Instrucciones');
    }
}
