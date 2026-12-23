<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use Carbon\CarbonImmutable;

/**
 * RE1 (REP-01): la portería de hoy para el panel: cuántos entraron (y cuántos siguen adentro) y si
 * apareció alguien de la lista de restringidos. "Hoy" es el día del condominio.
 */
final class AccessIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function handle(): array
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
        $visits = Visit::query()->where('entered_at', '>=', $today->utc())->where('entered_at', '<', $today->addDay()->utc());
        $entered = (clone $visits)->count();
        $inside = (clone $visits)->whereNull('exited_at')->count();
        $restricted = (clone $visits)->whereNotNull('restricted_person_id')->count();
        $day = ['from' => $today->toDateString(), 'to' => $today->toDateString()];

        return [
            new Indicator('visits_today', 'today', __('Ingresos de hoy'), $entered, 'count',
                trans_choice('{0} Nadie adentro|{1} 1 sigue adentro|[2,*] :count siguen adentro', $inside, ['count' => $inside]),
                route('condominium.access.log', $day), order: 40),
            new Indicator('restricted_today', 'today', __('Restringidos detectados hoy'), $restricted, 'count', null,
                route('condominium.access.log', $day), $restricted > 0 ? 'danger' : 'neutral', order: 45),
        ];
    }
}
