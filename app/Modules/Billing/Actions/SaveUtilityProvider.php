<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Models\UtilityProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SC2 (doc 23): el superadmin da de alta o edita una empresa del catálogo. La unidad sale del servicio.
 * El slug se arma del nombre al crearla y después no cambia (lo usan los datos de ejemplo).
 */
final class SaveUtilityProvider
{
    /**
     * @param  array{name: string, legal_name: string, nit: string|null, city: string, service_type: ServiceType, supply_label: string, keywords: list<string>, is_active: bool}  $data
     */
    public function handle(UtilityProvider $provider, array $data): UtilityProvider
    {
        $unit = UtilityProvider::UNITS[$data['service_type']->value] ?? null;

        if ($unit === null) {
            throw ValidationException::withMessages(['service_type' => __('Una empresa del catálogo da luz, agua o gas.')]);
        }

        if (! $provider->exists) {
            $provider->slug = self::slug($data['name']);
        }

        $provider->fill([...$data, 'unit' => $unit])->save();

        return $provider;
    }

    private static function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 36, '') ?: 'empresa';
        $slug = $base;

        for ($i = 2; UtilityProvider::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
