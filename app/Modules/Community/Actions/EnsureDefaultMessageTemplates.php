<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Support\DefaultMessageTemplates;
use App\Shared\Tenancy\TenantContext;

/**
 * Deja en el condominio los mensajes de arranque si todavía no tiene ninguno, y el recordatorio de
 * deuda (WP1) si le falta. Idempotente.
 */
final class EnsureDefaultMessageTemplates
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(int $condominiumId): void
    {
        $this->tenant->run($condominiumId, function (): void {
            if (! MessageTemplate::query()->exists()) {
                foreach (DefaultMessageTemplates::all() as $template) {
                    MessageTemplate::query()->create($template);
                }
            }

            if (! MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->exists()) {
                MessageTemplate::query()->create(DefaultMessageTemplates::debtReminder());
            }
        });
    }
}
