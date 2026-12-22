<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Shared\Import\Cells;

/**
 * EG2 (EGR-05): columnas de la plantilla de egresos. La plantilla, el importador y el reporte de
 * errores salen de acá, así no se desalinean.
 *
 * @internal
 */
final class ExpenseImportColumns
{
    public const int MAX_ROWS = 500;

    /** Clave interna → encabezado de la plantilla. */
    public const array COLUMNS = [
        'spent_on' => 'Fecha',
        'account' => 'Cuenta',
        'description' => 'Detalle',
        'amount' => 'Monto',
        'method' => 'Forma de pago',
        'supplier' => 'Proveedor',
        'reference' => 'Referencia',
        'invoice_number' => 'N.º de factura',
        'invoice_nit' => 'NIT',
        'invoice_authorization' => 'Autorización o CUF',
    ];

    /** Las que van como texto en la planilla (no se vuelven números). */
    public const array TEXT_COLUMNS = ['account', 'reference', 'invoice_number', 'invoice_nit', 'invoice_authorization'];

    /** Otros encabezados que se aceptan (ya normalizados). */
    private const array ALIASES = [
        'codigo_de_cuenta' => 'account',
        'concepto' => 'description',
        'forma' => 'method',
        'medio_de_pago' => 'method',
        'factura' => 'invoice_number',
        'no_de_factura' => 'invoice_number',
        'nit_del_proveedor' => 'invoice_nit',
        'autorizacion' => 'invoice_authorization',
        'cuf' => 'invoice_authorization',
    ];

    public static function keyFor(mixed $heading): ?string
    {
        return Cells::heading($heading, self::COLUMNS, self::ALIASES);
    }

    /** Efectivo, Transferencia, Cheque o QR, por valor o por nombre; si no lo reconoce, lo deja como vino. */
    public static function method(?string $value): ?string
    {
        return Cells::option($value, array_map(
            fn (ExpenseMethod $method) => [$method->value, $method->label()],
            ExpenseMethod::cases(),
        ));
    }
}
