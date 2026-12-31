<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * Normaliza los datos de un condominio que comparten el alta y la edición.
 *
 * @internal
 */
final class CondominiumData
{
    /**
     * @param  array{name: string, country: string, currency: string, timezone: string, unit_label: string, address?: string|null, city?: string|null}  $data
     * @return array{name: string, country: string, currency: string, timezone: string, unit_label: string, address: string|null, city?: string|null}
     */
    public static function from(array $data): array
    {
        $address = isset($data['address']) ? trim($data['address']) : '';

        return [
            'name' => trim($data['name']),
            'country' => strtoupper($data['country']),
            'currency' => strtoupper($data['currency']),
            'timezone' => $data['timezone'],
            'unit_label' => $data['unit_label'],
            'address' => $address === '' ? null : $address,
            // SC1: sin la clave (un llamado que no la conoce) no se toca; vacía, queda sin ciudad.
            ...(array_key_exists('city', $data) ? ['city' => ($data['city'] ?? '') === '' ? null : $data['city']] : []),
        ];
    }
}
