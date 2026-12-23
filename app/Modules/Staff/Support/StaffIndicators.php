<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Shared\Dashboard\Indicator;

/**
 * PE4: en el panel, los turnos de hoy que quedaron sin cubrir, para quien ve la asistencia. Solo si el
 * condominio tiene turnos hoy.
 *
 * @internal
 */
final class StaffIndicators
{
    /** @return list<Indicator> */
    public function handle(): array
    {
        $coverage = StaffCoverage::today();

        if ($coverage['shifts'] === 0) {
            return [];
        }

        $uncovered = count($coverage['uncovered']);

        return [new Indicator(
            'staff_uncovered_today', 'pending', __('Turnos sin cubrir hoy'), $uncovered, 'count',
            __(':covered de :shifts cubiertos', ['covered' => $coverage['covered'], 'shifts' => $coverage['shifts']]),
            route('condominium.staff.attendance'), $uncovered > 0 ? 'danger' : 'good', order: 98,
        )];
    }
}
