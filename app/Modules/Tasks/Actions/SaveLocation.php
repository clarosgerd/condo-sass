<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Location;

/**
 * R1: crea o edita una ubicación.
 */
final class SaveLocation
{
    /**
     * @param  array{name: string, is_active: bool}  $data
     */
    public function handle(?Location $location, array $data): Location
    {
        $location ??= new Location;
        $location->fill($data)->save();

        return $location;
    }
}
