<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Shared\Import\Cells;

/**
 * E2: columnas de la plantilla de cuentas. La plantilla, el importador y el reporte de errores
 * salen de acá, así no se desalinean.
 *
 * @internal
 */
final class AccountImportColumns
{
    public const int MAX_ROWS = 500;

    /** Clave interna → encabezado de la plantilla. */
    public const array COLUMNS = [
        'code' => 'Código',
        'name' => 'Nombre',
        'type' => 'Tipo',
        'is_active' => 'Activa',
    ];

    /** Otros encabezados que se aceptan (ya normalizados). */
    private const array ALIASES = [
        'codigo_de_cuenta' => 'code',
        'cuenta' => 'code',
        'nombre_de_cuenta' => 'name',
        'activo' => 'is_active',
    ];

    public static function keyFor(mixed $heading): ?string
    {
        return Cells::heading($heading, self::COLUMNS, self::ALIASES);
    }

    /** Ingreso o Egreso, por valor o por nombre; si no lo reconoce, lo deja como vino. */
    public static function type(?string $value): ?string
    {
        return Cells::option($value, array_map(
            fn (AccountType $type) => [$type->value, $type->label()],
            AccountType::cases(),
        ));
    }
}
