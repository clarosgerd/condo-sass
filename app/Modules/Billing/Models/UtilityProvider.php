<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\ServiceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SP5 (doc 22): una empresa de luz, agua o gas del catálogo de la plataforma (no es de un
 * condominio). La siembra la migración 100106.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $legal_name
 * @property string|null $nit
 * @property string $city LPZ, CBBA, SCZ o NATIONAL
 * @property ServiceType $service_type
 * @property string $unit kWh o m3
 * @property string $supply_label cómo llama la empresa al número de suministro
 * @property list<string> $keywords
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UtilityProvider extends Model
{
    public const array CITIES = ['LPZ' => 'La Paz', 'CBBA' => 'Cochabamba', 'SCZ' => 'Santa Cruz', 'NATIONAL' => 'Nacional'];

    protected $fillable = ['slug', 'name', 'legal_name', 'nit', 'city', 'service_type', 'unit', 'supply_label', 'keywords', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_type' => ServiceType::class,
            'keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Las activas de un servicio, para elegir en un medidor.
     *
     * @return list<array{value: int, label: string, supply_label: string}>
     */
    public static function options(?ServiceType $service = null): array
    {
        return array_values(self::query()
            ->where('is_active', true)
            ->when($service !== null && $service !== ServiceType::Other, fn (Builder $query) => $query->where('service_type', $service?->value))
            ->orderBy('name')
            ->get()
            ->map(fn (self $provider): array => [
                'value' => $provider->id,
                'label' => $provider->name.' · '.(self::CITIES[$provider->city] ?? $provider->city),
                'supply_label' => $provider->supply_label,
            ])
            ->all());
    }
}
