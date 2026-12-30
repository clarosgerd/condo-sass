<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessSettings;

/**
 * FV1: guarda los ajustes de portería del condominio activo (queda en la auditoría).
 */
final class SaveAccessSettings
{
    /**
     * @param  array{visit_photo_days: int}  $data
     */
    public function handle(array $data): AccessSettings
    {
        $settings = AccessSettings::current();
        $settings->fill($data)->save();

        return $settings;
    }
}
