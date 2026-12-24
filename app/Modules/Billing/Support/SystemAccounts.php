<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;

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

    /** RP2: reserva y saldo del uso de las áreas comunes. */
    public const string RESERVATIONS = 'RESER';

    /** RP2: garantías de las reservas, en custodia hasta que se devuelven o se retienen. */
    public const string DEPOSITS = 'GARAN';

    /** CO3: comisiones, ITF y mantenimiento de cuenta que el banco cobra, cargados desde el extracto. */
    public const string BANK_FEES = 'BANC';

    /**
     * RP2: cuentas de sistema que se crean recién cuando se usan, así un condominio sin áreas pagas no las ve.
     *
     * @var array<string, array{0: string, 1: AccountType}> código => [nombre, tipo]
     */
    public const array ON_DEMAND = [
        self::RESERVATIONS => ['Reservas de áreas', AccountType::Income],
        self::DEPOSITS => ['Garantías de reservas', AccountType::Custody],
        self::BANK_FEES => ['Gastos bancarios', AccountType::Expense],
    ];
}
