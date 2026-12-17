<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Models\Unit;

/**
 * H2: a quién escribirle por la cobranza de cada unidad: su responsable de pago vigente (o, si no
 * hay, el residente principal), el mismo que muestra DescribeUnits. Para que Billing mande avisos
 * sin leer las tablas de Tenancy.
 */
final class ListBillingContacts
{
    /**
     * @param  list<int>  $unitIds
     * @return array<int, User> por unidad; las que no tienen residentes vigentes no aparecen
     */
    public function handle(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $contacts = [];

        $units = Unit::query()->whereKey(array_values(array_unique($unitIds)))
            ->with(['residents' => fn ($query) => $query
                ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', now()->toDateString()))
                ->orderByDesc('is_billing_contact')->orderByDesc('is_primary')->orderBy('id')
                ->with('user')])
            ->get();

        foreach ($units as $unit) {
            $user = $unit->residents->first()?->user;

            if ($user !== null) {
                $contacts[$unit->id] = $user;
            }
        }

        return $contacts;
    }
}
