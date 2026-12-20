<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Listeners;

use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tenancy\Events\CondominiumCreated;

/**
 * Un condominio nuevo nace con sus categorías y ubicaciones. Corre dentro de la transacción del alta.
 */
final class CreateDefaultCatalogs
{
    public function __construct(private readonly EnsureDefaultCatalogs $ensure) {}

    public function handle(CondominiumCreated $event): void
    {
        $this->ensure->handle($event->condominiumId);
    }
}
