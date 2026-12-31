<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Geography\Department;
use DateTimeZone;

/**
 * Datos del formulario de condominio que comparten la plataforma y los ajustes del condominio.
 *
 * @internal
 */
final class CondominiumOptions
{
    /**
     * @return array{currencies: list<string>, unit_labels: list<string>, timezones: list<string>, departments: list<array{value: string, label: string}>}
     */
    public static function all(): array
    {
        return [
            'currencies' => Condominium::CURRENCIES,
            'unit_labels' => Condominium::UNIT_LABELS,
            'timezones' => DateTimeZone::listIdentifiers(DateTimeZone::AMERICA),
            'departments' => Department::options(),
        ];
    }

    /**
     * @return array{id: int, name: string, country: string, currency: string, timezone: string, unit_label: string, address: string|null, city: string|null}
     */
    public static function present(Condominium $condominium): array
    {
        return [
            'id' => $condominium->id,
            'name' => $condominium->name,
            'country' => $condominium->country,
            'currency' => $condominium->currency,
            'timezone' => $condominium->timezone,
            'unit_label' => $condominium->unit_label,
            'address' => $condominium->address,
            'city' => $condominium->city,
        ];
    }
}
