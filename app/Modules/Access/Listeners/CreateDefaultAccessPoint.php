<?php

declare(strict_types=1);

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Tenancy\Events\CondominiumCreated;

/**
 * Un condominio nuevo nace con su punto de acceso "General". Corre en el momento, dentro de la
 * transacción del alta.
 */
final class CreateDefaultAccessPoint
{
    public function __construct(private readonly EnsureDefaultAccessPoint $ensure) {}

    public function handle(CondominiumCreated $event): void
    {
        $this->ensure->handle($event->condominiumId);
    }
}
