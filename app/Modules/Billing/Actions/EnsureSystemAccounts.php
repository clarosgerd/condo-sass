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
                    // PL2: la de sistema que siempre existe es la cuota ordinaria (EXPEN).
                    $account->fill(['name' => __($name), 'type' => AccountType::Income, 'is_active' => true, 'is_ordinary' => true]);
                }

                $account->is_system = true;
                $account->save();
            }
        });
    }

    /**
     * RP2: una de las cuentas de sistema que se crean cuando se usan (SystemAccounts::ON_DEMAND), en el
     * condominio activo. Si ya hay una cuenta con ese código, pasa a ser de sistema.
     */
    public function onDemand(string $code): Account
    {
        [$name, $type] = SystemAccounts::ON_DEMAND[$code] ?? throw new \InvalidArgumentException("No hay una cuenta de sistema {$code}.");
        $account = Account::query()->firstOrNew(['code' => $code]);

        if (! $account->exists) {
            $account->fill(['name' => __($name), 'type' => $type, 'is_active' => true]);
        }

        $account->is_system = true;
        $account->is_active = true;
        $account->save();

        return $account;
    }
}
