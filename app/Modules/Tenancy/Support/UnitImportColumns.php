<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Enums\UnitType;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * C5/C6: columnas de la plantilla de viviendas y residentes, y cómo se leen sus valores. La
 * plantilla, el importador y el reporte de errores salen de acá, así no se desalinean.
 *
 * Una fila por residente; una vivienda sin residentes va en una fila con las columnas del
 * residente vacías. Si una vivienda aparece en varias filas, sus datos se toman de la primera.
 *
 * @internal
 */
final class UnitImportColumns
{
    /** Clave interna → encabezado de la plantilla. */
    public const array COLUMNS = [
        'code' => 'Código',
        'block' => 'Bloque',
        'floor' => 'Piso',
        'type' => 'Tipo',
        'aliquot' => 'Alícuota',
        'area_m2' => 'Superficie m2',
        'is_active' => 'Activa',
        'resident_name' => 'Residente nombre',
        'resident_email' => 'Residente correo',
        'relation' => 'Relación',
        'is_primary' => 'Principal',
        'is_billing_contact' => 'Contacto facturación',
        'since' => 'Desde',
    ];

    /** Otros encabezados que se aceptan (ya normalizados). */
    private const array ALIASES = [
        'codigo_de_vivienda' => 'code',
        'vivienda' => 'code',
        'superficie' => 'area_m2',
        'nombre' => 'resident_name',
        'correo' => 'resident_email',
        'email' => 'resident_email',
        'facturacion' => 'is_billing_contact',
    ];

    /** Clave interna de un encabezado, o null si no es una columna conocida. */
    public static function keyFor(mixed $heading): ?string
    {
        $normalized = Str::slug(trim(str_replace('*', '', (string) $heading)), '_');

        foreach (self::COLUMNS as $key => $label) {
            if (Str::slug($label, '_') === $normalized) {
                return $key;
            }
        }

        return self::ALIASES[$normalized] ?? null;
    }

    /** Texto de una celda: recortado, null si está vacía. */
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

    /** Tipo de unidad por valor o por nombre ("Vivienda", "Área común"…); si no lo reconoce, lo deja como vino. */
    public static function type(?string $value): ?string
    {
        return self::fromLabels($value, array_map(
            fn (UnitType $type) => [$type->value, $type->label()],
            UnitType::cases(),
        ));
    }

    public static function relation(?string $value): ?string
    {
        return self::fromLabels($value, array_map(
            fn (ResidentRelation $relation) => [$relation->value, $relation->label()],
            ResidentRelation::cases(),
        ));
    }

    /** Sí/No, X, 1/0, verdadero/falso. Vacío es null; lo que no reconoce queda como vino. */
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

    /**
     * Fecha como AAAA-MM-DD. Acepta la fecha de Excel (número), AAAA-MM-DD y DD/MM/AAAA; lo que no
     * reconoce queda como vino para que la validación lo marque.
     */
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
     * @param  list<array{0: string, 1: string}>  $options  [valor, nombre]
     */
    private static function fromLabels(?string $value, array $options): ?string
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
}
