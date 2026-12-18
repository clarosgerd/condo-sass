<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessPoint;

/**
 * Alta de un punto de acceso en el condominio activo (ACC-01). El nombre ya llega validado como
 * único.
 */
final class CreateAccessPoint
{
    /**
     * @param  array{name: string, is_active?: bool}  $data
     */
    public function handle(array $data): AccessPoint
    {
        return AccessPoint::query()->create($data);
    }
}
