<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Models\AmenityBlock;

/**
 * RS2: quita un bloqueo; el horario vuelve a estar disponible.
 */
final class DeleteAmenityBlock
{
    public function handle(AmenityBlock $block): void
    {
        $block->delete();
    }
}
