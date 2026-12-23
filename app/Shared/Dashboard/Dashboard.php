<?php

declare(strict_types=1);

namespace App\Shared\Dashboard;

use App\Models\User;
use Closure;

/**
 * RE1 (REP-01): los indicadores del panel. Cada módulo registra los suyos en su provider, con quién los
 * puede ver: la misma habilidad que el listado al que llevan. Se calculan en el condominio activo.
 *
 *     $dashboard->register(
 *         fn (User $user) => $user->can('viewAny', Payment::class),
 *         fn () => app(BillingIndicators::class)->handle());
 */
final class Dashboard
{
    /** @var list<array{authorize: Closure(User): bool, indicators: Closure(): list<Indicator>}> */
    private array $providers = [];

    /**
     * @param  Closure(User): bool  $authorize
     * @param  Closure(): list<Indicator>  $indicators
     */
    public function register(Closure $authorize, Closure $indicators): void
    {
        $this->providers[] = ['authorize' => $authorize, 'indicators' => $indicators];
    }

    /**
     * Los que puede ver en el condominio activo, en orden.
     *
     * @return list<Indicator>
     */
    public function for(User $user): array
    {
        $result = [];

        foreach ($this->providers as $provider) {
            if (($provider['authorize'])($user)) {
                array_push($result, ...($provider['indicators'])());
            }
        }

        usort($result, fn (Indicator $a, Indicator $b): int => $a->order <=> $b->order);

        return $result;
    }
}
