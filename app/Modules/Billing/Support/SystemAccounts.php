<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

/**
 * Cuentas que todo condominio tiene desde su alta (BIL-01). No se borran, no cambian de código ni
 * de tipo y no se desactivan; el nombre sí se puede ajustar.
 *
 * @internal
 */
final class SystemAccounts
{
    /** @var array<string, string> código => nombre */
    public const array ACCOUNTS = [
        'EXPEN' => 'Expensas',
    ];

    /** G1: cuenta donde se asienta lo que una vivienda tiene a favor hasta que cubra un cargo. */
    public const string CREDIT = 'EXPEN';
}
