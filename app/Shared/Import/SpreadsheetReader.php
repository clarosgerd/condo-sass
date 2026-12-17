<?php

declare(strict_types=1);

namespace App\Shared\Import;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Lee la primera hoja de una planilla (xlsx, xls o csv) para importarla. La primera fila son los
 * encabezados; se reconocen por nombre y las columnas que no se conocen se ignoran, así el reporte
 * de errores (con "Fila" y "Errores") se puede corregir y volver a subir.
 */
final class SpreadsheetReader
{
    /**
     * @param  Closure(mixed): ?string  $keyFor  clave interna de un encabezado, o null
     * @param  string  $required  clave de la columna obligatoria
     * @param  string  $requiredLabel  su encabezado, para el mensaje
     * @return list<array{row: int, values: array<string, mixed>}>
     */
    public function read(UploadedFile $file, Closure $keyFor, string $required, string $requiredLabel, int $maxRows): array
    {
        $import = new class implements Import, WithCalculatedFormulas {};
        $sheets = Excel::toArray($import, $file);
        $rows = array_values($sheets)[0] ?? [];
        $headings = array_shift($rows) ?? [];

        $keys = [];

        foreach ($headings as $index => $heading) {
            $key = $keyFor($heading);

            if ($key !== null && ! in_array($key, $keys, true)) {
                $keys[$index] = $key;
            }
        }

        if (! in_array($required, $keys, true)) {
            throw ValidationException::withMessages([
                'file' => __('El archivo no tiene la columna «:column». Usá la plantilla.', ['column' => $requiredLabel]),
            ]);
        }

        $result = [];

        foreach ($rows as $offset => $row) {
            $values = [];

            foreach ($keys as $index => $key) {
                $values[$key] = $row[$index] ?? null;
            }

            $empty = array_filter($values, fn (mixed $value) => Cells::text($value) !== null) === [];

            if (! $empty) {
                // Fila 1: encabezados.
                $result[] = ['row' => $offset + 2, 'values' => $values];
            }
        }

        if ($result === []) {
            throw ValidationException::withMessages(['file' => __('El archivo no tiene filas para importar.')]);
        }

        if (count($result) > $maxRows) {
            throw ValidationException::withMessages([
                'file' => __('El archivo tiene más de :max filas. Dividilo en partes.', ['max' => $maxRows]),
            ]);
        }

        return $result;
    }
}
