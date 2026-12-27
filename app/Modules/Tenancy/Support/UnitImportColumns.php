<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Enums\UnitType;
use App\Shared\Import\Cells;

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
        'resident_phone' => 'Residente celular',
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
        'celular' => 'resident_phone',
        'telefono' => 'resident_phone',
        'whatsapp' => 'resident_phone',
        'residente_telefono' => 'resident_phone',
        'facturacion' => 'is_billing_contact',
    ];

    /** Clave interna de un encabezado, o null si no es una columna conocida. */
    public static function keyFor(mixed $heading): ?string
    {
        return Cells::heading($heading, self::COLUMNS, self::ALIASES);
    }

    /** Texto de una celda: recortado, null si está vacía. */
    public static function text(mixed $value): ?string
    {
        return Cells::text($value);
    }

    /** Tipo de unidad por valor o por nombre ("Vivienda", "Área común"…); si no lo reconoce, lo deja como vino. */
    public static function type(?string $value): ?string
    {
        return Cells::option($value, array_map(
            fn (UnitType $type) => [$type->value, $type->label()],
            UnitType::cases(),
        ));
    }

    public static function relation(?string $value): ?string
    {
        return Cells::option($value, array_map(
            fn (ResidentRelation $relation) => [$relation->value, $relation->label()],
            ResidentRelation::cases(),
        ));
    }

    /** Sí/No, X, 1/0, verdadero/falso. Vacío es null; lo que no reconoce queda como vino. */
    public static function boolean(?string $value): bool|string|null
    {
        return Cells::boolean($value);
    }

    /** Fecha como AAAA-MM-DD (ver Cells::date). */
    public static function date(mixed $value): ?string
    {
        return Cells::date($value);
    }
}
