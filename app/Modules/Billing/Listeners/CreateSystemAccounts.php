<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Tenancy\Events\CondominiumCreated;

/**
 * Un condominio nuevo nace con sus cuentas de sistema. Corre en el momento (no en cola), dentro
 * de la transacción del alta.
 */
final class CreateSystemAccounts
{
    public function __construct(private readonly EnsureSystemAccounts $ensure) {}

    public function handle(CondominiumCreated $event): void
    {
        $this->ensure->handle($event->condominiumId);
    }
}
