<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\VisitInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * N3: una invitación para quien la hizo.
 *
 * @mixin VisitInvitation
 */
final class VisitInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status();

        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'type' => $this->type->value,
            'name' => $this->name,
            'document' => $this->document,
            'plate' => $this->plate,
            'instructions' => $this->instructions,
            'valid_from' => $this->valid_from->toIso8601String(),
            'valid_until' => $this->valid_until->toIso8601String(),
            'max_uses' => $this->max_uses,
            'uses' => $this->uses,
            'status' => $status->value,
            // Lo que se comparte; null si ya no sirve. El QR es la `url` tal cual.
            'share' => $status->isOpen() ? [
                'url' => route('visits.invitation', $this->token()),
                'code' => $this->formattedCode(),
            ] : null,
        ];
    }
}
