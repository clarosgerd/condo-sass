<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * RS2 (RES-07): bloquea un área en un rango. No anula las reservas que ya estaban: devuelve cuántas
 * toca, para que la administración decida qué hacer con cada una.
 */
final class CreateAmenityBlock
{
    /**
     * @return array{block: AmenityBlock, affected: int}
     */
    public function handle(Amenity $amenity, CarbonImmutable $start, CarbonImmutable $end, string $reason, ?int $createdBy): array
    {
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => __('El bloqueo tiene que terminar después de empezar.')]);
        }

        if ($end->isPast()) {
            throw ValidationException::withMessages(['ends_at' => __('Ese rango ya pasó.')]);
        }

        $block = AmenityBlock::query()->create([
            'amenity_id' => $amenity->id,
            'starts_at' => $start->utc(),
            'ends_at' => $end->utc(),
            'reason' => $reason,
            'created_by' => $createdBy,
        ])->setRelation('amenity', $amenity);

        $affected = Reservation::query()->holding()->where('amenity_id', $amenity->id)->overlapping($start, $end)->count();

        return ['block' => $block, 'affected' => $affected];
    }
}
