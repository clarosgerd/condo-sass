<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessPoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia el nombre de un punto de acceso o lo activa y desactiva (ACC-01). Portería necesita
 * siempre uno activo: el último no se desactiva.
 */
final class UpdateAccessPoint
{
    /**
     * @param  array{name: string, is_active?: bool}  $data
     */
    public function handle(AccessPoint $point, array $data): AccessPoint
    {
        return DB::transaction(function () use ($point, $data): AccessPoint {
            $deactivating = $point->is_active && ($data['is_active'] ?? true) === false;

            if ($deactivating) {
                // Bloquea los activos para que dos desactivaciones a la vez no dejen cero.
                $active = AccessPoint::query()->where('is_active', true)->lockForUpdate()->pluck('id');

                if ($active->diff([$point->id])->isEmpty()) {
                    throw ValidationException::withMessages([
                        'is_active' => __('Portería necesita al menos un punto de acceso activo.'),
                    ]);
                }
            }

            $point->update($data);

            return $point;
        });
    }
}
