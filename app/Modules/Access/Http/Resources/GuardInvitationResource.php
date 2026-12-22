<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\VisitInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O2: una invitación para la app del guardia.
 *
 * @mixin VisitInvitation
 */
final class GuardInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->formattedCode(),
            // SHA-256 del token del QR (lo que sigue a `/visita/` en la URL), para reconocerlo sin conexión.
            'token_hash' => hash('sha256', $this->token()),
            'type' => $this->type->value,
            'name' => $this->name,
            'document' => $this->document,
            'plate' => $this->plate,
            'unit_id' => $this->unit_id,
            'host' => $this->hostLabel(),
            'instructions' => $this->instructions,
            'valid_from' => $this->valid_from->toIso8601String(),
            'valid_until' => $this->valid_until->toIso8601String(),
            'max_uses' => $this->max_uses,
            'uses' => $this->uses,
        ];
    }
}
