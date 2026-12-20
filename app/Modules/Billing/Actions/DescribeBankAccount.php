<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankAccount;

/**
 * La cuenta bancaria del condominio activo (o null si no la cargó), para los módulos que la muestran
 * sin leer las tablas de Billing.
 */
final class DescribeBankAccount
{
    /**
     * @return array{bank_name: string, account_type: string|null, account_number: string, holder_name: string, holder_document: string|null, instructions: string|null}|null
     */
    public function handle(): ?array
    {
        return BankAccount::query()->first()?->present();
    }
}
