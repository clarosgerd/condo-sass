<?php

declare(strict_types=1);

namespace App\Modules\Community\Listeners;

use App\Modules\Community\Actions\EnsureDefaultMessageTemplates;
use App\Modules\Tenancy\Events\CondominiumCreated;

/**
 * Un condominio nuevo nace con los mensajes comunes. Corre dentro de la transacción del alta.
 */
final class CreateDefaultMessageTemplates
{
    public function __construct(private readonly EnsureDefaultMessageTemplates $ensure) {}

    public function handle(CondominiumCreated $event): void
    {
        $this->ensure->handle($event->condominiumId);
    }
}
