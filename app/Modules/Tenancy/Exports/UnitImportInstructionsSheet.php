<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exports;

use App\Modules\Tenancy\Support\UnitImportColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * C6: hoja de instrucciones de la plantilla. No se importa.
 */
final class UnitImportInstructionsSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function array(): array
    {
        $c = UnitImportColumns::COLUMNS;

        return [
            [__('Columna'), __('Obligatoria'), __('Qué va')],
            [$c['code'], __('Sí'), __('Código de la vivienda, por ejemplo A-101. Es la clave: si ya existe, se actualiza.')],
            [$c['block'], __('No'), __('Bloque o torre.')],
            [$c['floor'], __('No'), __('Piso.')],
            [$c['type'], __('No'), __('Vivienda, Área común o Comercial. Vacío: Vivienda (o el que ya tenía).')],
            [$c['aliquot'], __('No'), __('Porcentaje de participación en las expensas, de 0 a 100.')],
            [$c['area_m2'], __('No'), __('Superficie en metros cuadrados.')],
            [$c['is_active'], __('No'), __('Sí o No. Vacío: Sí (o lo que ya tenía).')],
            [$c['resident_name'], __('Con correo'), __('Nombre y apellido del residente.')],
            [$c['resident_email'], __('No'), __('Correo del residente. Vacío: la fila solo carga la vivienda.')],
            [$c['resident_phone'], __('No'), __('Celular para WhatsApp: 8 dígitos para Bolivia, o con el código de país. Vacío: no cambia el que tenga.')],
            [$c['relation'], __('Con correo'), __('Propietario, Inquilino o Familiar.')],
            [$c['is_primary'], __('No'), __('Sí si es el residente principal de la vivienda.')],
            [$c['is_billing_contact'], __('No'), __('Sí si recibe los avisos de cobro.')],
            [$c['since'], __('No'), __('Fecha desde la que vive o es dueño (DD/MM/AAAA).')],
            [],
            [__('Cómo se carga')],
            [__('Una fila por residente. Una vivienda con dos residentes va en dos filas con el mismo código; sus datos se toman de la primera.')],
            [__('Una vivienda sin residentes va en una fila con las columnas del residente vacías.')],
            [__('Se puede volver a importar el mismo archivo: no duplica viviendas ni residentes, los actualiza.')],
            [__('Importar no manda correos. Para que un residente entre al sistema, invitalo desde Invitaciones.')],
            [],
            [__('Ejemplo')],
            array_values($c),
            ['A-101', 'A', '1', __('Vivienda'), '1.25', '85.5', __('Sí'), 'Ana Pérez', 'ana@ejemplo.bo', '71234567', __('Propietario'), __('Sí'), __('Sí'), '01/03/2024'],
            ['A-101', '', '', '', '', '', '', 'Luis Pérez', 'luis@ejemplo.bo', '', __('Familiar'), __('No'), __('No'), ''],
            ['L-1', '', 'PB', __('Comercial'), '0.8', '40', __('Sí'), '', '', '', '', '', '', ''],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]], 17 => ['font' => ['bold' => true]], 23 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return __('Instrucciones');
    }
}
