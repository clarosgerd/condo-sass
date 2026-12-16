<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Facades\Excel;

/**
 * C5: lee la primera hoja del archivo (xlsx, xls o csv). La primera fila son los encabezados; se
 * reconocen por nombre (ver UnitImportColumns) y las columnas que no conoce se ignoran, así el
 * reporte de errores (con "Fila" y "Errores") se puede corregir y volver a subir.
 *
 * @internal
 */
final class UnitImportReader
{
    public const int MAX_ROWS = 2000;

    /**
     * @return list<array{row: int, values: array<string, mixed>}>
     */
    public function read(UploadedFile $file): array
    {
        $import = new class implements Import, WithCalculatedFormulas {};
        $sheets = Excel::toArray($import, $file);
        $rows = array_values($sheets)[0] ?? [];
        $headings = array_shift($rows) ?? [];

        $keys = [];

        foreach ($headings as $index => $heading) {
            $key = UnitImportColumns::keyFor($heading);

            if ($key !== null && ! in_array($key, $keys, true)) {
                $keys[$index] = $key;
            }
        }

        if (! in_array('code', $keys, true)) {
            throw ValidationException::withMessages([
                'file' => __('El archivo no tiene la columna «Código». Usá la plantilla.'),
            ]);
        }

        $result = [];

        foreach ($rows as $offset => $row) {
            $values = [];

            foreach ($keys as $index => $key) {
                $values[$key] = $row[$index] ?? null;
            }

            $empty = array_filter($values, fn (mixed $value) => UnitImportColumns::text($value) !== null) === [];

            if (! $empty) {
                // Fila 1: encabezados.
                $result[] = ['row' => $offset + 2, 'values' => $values];
            }
        }

        if ($result === []) {
            throw ValidationException::withMessages(['file' => __('El archivo no tiene filas para importar.')]);
        }

        if (count($result) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => __('El archivo tiene más de :max filas. Dividilo en partes.', ['max' => self::MAX_ROWS]),
            ]);
        }

        return $result;
    }
}
