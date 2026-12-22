<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Dashboard\Dashboard;
use App\Shared\Dashboard\Indicator;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D1: el inicio, con accesos a lo que el usuario puede abrir. RE1 (REP-01, REP-02): los indicadores del
 * condominio activo que puede ver y, si trabaja en más de un condominio, una fila por cada uno con la
 * cobranza, la deuda vencida y lo pendiente. El resumen llega después (prop diferida): recorre los
 * condominios uno por uno, cada uno en su contexto y con sus permisos.
 */
final class DashboardController extends Controller
{
    private const array GROUPS = ['money' => 'Cobranza', 'today' => 'Hoy', 'pending' => 'Pendientes'];

    public function __invoke(Request $request, Dashboard $dashboard, TenantContext $tenant): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('dashboard', [
            'indicators' => $tenant->has() ? $this->grouped($dashboard->for($user)) : [],
            'summary' => Inertia::defer(fn (): array => $this->summary($user, $dashboard, $tenant)),
        ]);
    }

    /**
     * @param  list<Indicator>  $indicators
     * @return list<array{key: string, label: string, items: list<array<string, mixed>>}>
     */
    private function grouped(array $indicators): array
    {
        $groups = [];

        foreach (self::GROUPS as $key => $label) {
            $items = array_values(array_map(
                fn (Indicator $indicator): array => $indicator->toArray(),
                array_filter($indicators, fn (Indicator $indicator): bool => $indicator->group === $key),
            ));

            if ($items !== []) {
                $groups[] = ['key' => $key, 'label' => __($label), 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * Una fila por condominio en el que ve algún indicador; vacío si es uno solo.
     *
     * @return list<array{id: int, name: string, organization: string, currency: string, active: bool, collection_rate: int|null, overdue_amount: int|null, overdue_hint: string|null, pending: int|null}>
     */
    private function summary(User $user, Dashboard $dashboard, TenantContext $tenant): array
    {
        $rows = [];
        $memberships = Membership::query()->usable()->where('memberships.user_id', $user->id)->with('condominium.organization')->get();

        foreach ($memberships as $membership) {
            $condominium = $membership->condominium;
            $indicators = $tenant->run($condominium->id, fn (): array => $dashboard->for($user));

            if ($indicators === []) {
                continue;
            }

            $byKey = [];

            foreach ($indicators as $indicator) {
                $byKey[$indicator->key] = $indicator;
            }

            $pending = array_filter($indicators, fn (Indicator $indicator): bool => $indicator->group === 'pending');

            $rows[] = [
                'id' => $condominium->id,
                'name' => $condominium->name,
                'organization' => $condominium->organization->name,
                'currency' => $condominium->currency,
                'active' => $tenant->id() === $condominium->id,
                'collection_rate' => isset($byKey['collection_rate']) ? $byKey['collection_rate']->value : null,
                'overdue_amount' => isset($byKey['overdue_amount']) ? $byKey['overdue_amount']->value : null,
                'overdue_hint' => isset($byKey['overdue_amount']) ? $byKey['overdue_amount']->hint : null,
                'pending' => $pending === [] ? null : array_sum(array_map(fn (Indicator $indicator): int => $indicator->value ?? 0, $pending)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return count($rows) > 1 ? $rows : [];
    }
}
