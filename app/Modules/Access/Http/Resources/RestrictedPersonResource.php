<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\RestrictedPerson;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * M3: una persona restringida, con lo que el guardia necesita para la alerta.
 *
 * @mixin RestrictedPerson
 */
final class RestrictedPersonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document' => $this->document,
            'name' => $this->name,
            'reason' => $this->reason,
            'unit_id' => $this->unit_id,
        ];
    }
}
