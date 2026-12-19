<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Http\Listing;

/**
 * @internal J1: cómo se leen los filtros de un listado de cobranza en el archivo exportado.
 */
final class ListFilters
{
    /**
     * Los filtros que aplican (los null se saltan), más la búsqueda si hay.
     *
     * @param  list<mixed>  $parts
     * @return list<string>
     */
    public static function of(Listing $listing, array $parts): array
    {
        $parts[] = $listing->search !== '' ? __('Búsqueda: «:q»', ['q' => $listing->search]) : null;

        return array_values(array_filter($parts, fn (mixed $part): bool => is_string($part) && $part !== ''));
    }

    public static function account(?int $accountId): ?string
    {
        if ($accountId === null) {
            return null;
        }

        $account = Account::query()->find($accountId, ['id', 'code', 'name']);

        return __('Cuenta: :account', ['account' => $account !== null ? $account->code.' · '.$account->name : '#'.$accountId]);
    }

    public static function unit(?int $unitId): ?string
    {
        if ($unitId === null) {
            return null;
        }

        return __('Unidad: :unit', ['unit' => app(DescribeUnits::class)->handle([$unitId])[$unitId]['code'] ?? '#'.$unitId]);
    }

    /**
     * Los códigos de unidad de un grupo de filas, de una sola vez.
     *
     * @param  list<int>  $unitIds
     * @return array<int, string>
     */
    public static function unitCodes(array $unitIds): array
    {
        return array_map(fn (array $unit) => $unit['code'], app(DescribeUnits::class)->handle(array_values(array_unique($unitIds))));
    }
}
