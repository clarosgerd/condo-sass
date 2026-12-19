<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\SystemAccounts;
use App\Shared\Tenancy\TenantContext;

/**
 * Deja en el condominio sus cuentas de sistema (BIL-01). Idempotente: una que ya existe con ese
 * código pasa a ser de sistema y conserva su nombre.
 */
final class EnsureSystemAccounts
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(int $condominiumId): void
    {
        $this->tenant->run($condominiumId, function (): void {
            foreach (SystemAccounts::ACCOUNTS as $code => $name) {
                $account = Account::query()->firstOrNew(['code' => $code]);

                if (! $account->exists) {
                    $account->fill(['name' => __($name), 'type' => AccountType::Income, 'is_active' => true]);
                }

                $account->is_system = true;
                $account->save();
            }
        });
    }
}
