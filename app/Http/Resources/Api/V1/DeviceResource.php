<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\DeviceToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D5: el token push no se devuelve: la app ya lo tiene y no hace falta que viaje de vuelta.
 *
 * @mixin DeviceToken
 */
final class DeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'last_seen_at' => $this->last_seen_at->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
