<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\MessageTemplate;

/**
 * Crea o edita un mensaje común.
 */
final class SaveMessageTemplate
{
    /**
     * @param  array{topic: string, title: string, body: string}  $data
     */
    public function handle(?MessageTemplate $template, array $data): MessageTemplate
    {
        $template ??= new MessageTemplate;
        $template->fill($data)->save();

        return $template;
    }
}
