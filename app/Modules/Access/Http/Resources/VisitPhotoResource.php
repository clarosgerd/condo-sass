<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Http\Controllers\SignedVisitPhotoController;
use App\Modules\Access\Models\VisitPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FV1 (ACC-16): una foto de una visita para la app del guardia; url firmada, vence en 10 minutos.
 *
 * @mixin VisitPhoto
 */
final class VisitPhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'visit_id' => $this->visit_id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'url' => SignedVisitPhotoController::url($this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
