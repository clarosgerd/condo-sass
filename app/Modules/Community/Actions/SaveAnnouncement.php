<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Models\Announcement;
use App\Modules\Tenancy\Actions\ListBlocks;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use Illuminate\Validation\ValidationException;

/**
 * I2: crea o edita un comunicado. La audiencia se elige en el borrador: una vez publicado ya le llegó
 * a esas personas, así que solo cambian el título y el texto.
 */
final class SaveAnnouncement
{
    public function __construct(private readonly ListBlocks $blocks) {}

    /**
     * @param  array{title: string, body: string, audience: AnnouncementAudience, audience_value: string|null}  $data
     */
    public function handle(?Announcement $announcement, array $data, ?int $authorId = null): Announcement
    {
        $announcement ??= new Announcement(['author_id' => $authorId]);

        if ($announcement->isPublished()) {
            $announcement->fill(['title' => $data['title'], 'body' => $data['body']])->save();

            return $announcement;
        }

        $value = match ($data['audience']) {
            AnnouncementAudience::All => null,
            AnnouncementAudience::Block => $this->block($data['audience_value']),
            AnnouncementAudience::Role => $this->role($data['audience_value']),
        };

        $announcement->fill([
            'title' => $data['title'],
            'body' => $data['body'],
            'audience' => $data['audience'],
            'audience_value' => $value,
        ])->save();

        return $announcement;
    }

    private function block(?string $block): string
    {
        if ($block === null || ! in_array($block, $this->blocks->handle(), true)) {
            throw ValidationException::withMessages(['audience_value' => __('Elegí un bloque del condominio.')]);
        }

        return $block;
    }

    private function role(?string $role): string
    {
        $value = CondominiumRole::tryFrom((string) $role);

        if ($value === null || $value === CondominiumRole::Maintenance) {
            throw ValidationException::withMessages(['audience_value' => __('Elegí un rol.')]);
        }

        return $value->value;
    }
}
