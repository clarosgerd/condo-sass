<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\MessageTemplate;

/**
 * Borra un mensaje común (queda en la auditoría).
 */
final class DeleteMessageTemplate
{
    public function handle(MessageTemplate $template): void
    {
        $template->delete();
    }
}
