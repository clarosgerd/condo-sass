<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Resources;

use App\Modules\Community\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * I2: un comunicado publicado para la app. `read` viene de withExists en el listado.
 *
 * @mixin Announcement
 */
final class AnnouncementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'audience' => ['value' => $this->audience->value, 'label' => $this->audienceLabel()],
            'published_at' => $this->published_at?->toIso8601String(),
            'read' => (bool) ($this->getAttribute('read') ?? true),
        ];
    }
}
