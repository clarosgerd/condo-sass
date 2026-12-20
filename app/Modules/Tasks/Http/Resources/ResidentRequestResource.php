<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Resources;

use App\Modules\Tasks\Models\ResidentRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * T4: una solicitud, para quien la envió.
 *
 * @mixin ResidentRequest
 */
final class ResidentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category?->name,
            'location' => $this->location?->name,
            'status' => ['value' => $this->status()->value, 'label' => $this->status()->label()],
            'archive_reason' => $this->archive_reason,
            'can_attach' => $this->isPending(),
            'attachments' => AttachmentResource::collection($this->attachments),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
