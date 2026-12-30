<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\MessageTemplate;

/**
 * Los mensajes para WhatsApp del condominio activo, para los módulos que los ofrecen sin leer las
 * tablas de Community (TW2: compartir una tarea).
 */
final class ListMessageTemplates
{
    /**
     * @param  string|null  $topic  solo los de ese tema (sin distinguir mayúsculas); null, todos
     * @param  bool  $withSystem  también los que usa el sistema (con key, como el recordatorio de deuda)
     * @return list<array{id: int, key: string|null, topic: string, title: string, body: string}>
     */
    public function handle(?string $topic = null, bool $withSystem = false): array
    {
        return array_values(MessageTemplate::query()
            ->when($topic !== null, fn ($query) => $query->whereRaw('lower(topic) = ?', [mb_strtolower((string) $topic)]))
            ->when(! $withSystem, fn ($query) => $query->whereNull('key'))
            ->orderBy('id')->get()
            ->map(fn (MessageTemplate $template): array => [
                'id' => $template->id,
                'key' => $template->key,
                'topic' => $template->topic,
                'title' => $template->title,
                'body' => $template->body,
            ])->all());
    }
}
