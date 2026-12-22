<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Resources;

use App\Modules\Tasks\Models\TaskAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * T4: un archivo de una tarea o de una solicitud. Se pide aparte (`/task-attachments/{id}/download`,
 * URL firmada).
 *
 * @mixin TaskAttachment
 */
final class AttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_name' => $this->file_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
