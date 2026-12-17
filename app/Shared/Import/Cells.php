<?php

declare(strict_types=1);

namespace App\Shared\Import;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Cómo se leen las celdas de una planilla importada (C5, E2, F4). Lo que no reconoce queda como
 * vino, para que la validación de la fila lo marque con su motivo.
 */
final class Cells
{
    /** Texto de una celda: recortado, null si está vacía. Un 101.0 de Excel se lee 101. */
    public static function text(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int) $value;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** Sí/No, X, 1/0, verdadero/falso. Vacío es null. */
    public static function boolean(?string $value): bool|string|null
    {
        if ($value === null) {
            return null;
        }

        return match (Str::lower(Str::ascii($value))) {
            'si', 's', 'x', '1', 'true', 'verdadero', 'yes' => true,
            'no', 'n', '0', 'false', 'falso' => false,
            default => $value,
        };
    }

    /** Fecha como AAAA-MM-DD. Acepta la fecha de Excel (número), AAAA-MM-DD y DD/MM/AAAA. */
    public static function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            try {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject($value))->toDateString();
            } catch (Throwable) {
                return (string) $value;
            }
        }

        $text = self::text($value);

        if ($text === null) {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);

            // Que la fecha exista: 31/02 no pasa.
            if ($date !== false && $date->format($format) === $text) {
                return $date->format('Y-m-d');
            }
        }

        return $text;
    }

    /**
     * Un valor de una lista por su valor o por su nombre ("Ingreso", "Área común"…), sin importar
     * mayúsculas ni tildes.
     *
     * @param  list<array{0: string, 1: string}>  $options  [valor, nombre]
     */
    public static function option(?string $value, array $options): ?string
    {
        if ($value === null) {
            return null;
        }

        $wanted = Str::lower(Str::ascii($value));

        foreach ($options as [$option, $label]) {
            if ($wanted === $option || $wanted === Str::lower(Str::ascii($label))) {
                return $option;
            }
        }

        return $value;
    }

    /**
     * Clave interna de un encabezado según las columnas (clave → encabezado) y sus alias (ya
     * normalizados), o null si no es una columna conocida. Ignora mayúsculas, tildes y el «*».
     *
     * @param  array<string, string>  $columns
     * @param  array<string, string>  $aliases
     */
    public static function heading(mixed $heading, array $columns, array $aliases = []): ?string
    {
        $normalized = Str::slug(trim(str_replace('*', '', (string) $heading)), '_');

        foreach ($columns as $key => $label) {
            if (Str::slug($label, '_') === $normalized) {
                return $key;
            }
        }

        return $aliases[$normalized] ?? null;
    }
}
