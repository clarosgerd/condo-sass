<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\DeletePlan;
use App\Modules\Tenancy\Actions\SavePlan;
use App\Modules\Tenancy\Http\Requests\PlanRequest;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\UsageRate;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D8: planes de la plataforma, solo superadmin. La autorización va en cada ruta (`can:`).
 */
final class PlanController extends Controller
{
    public function index(): Response
    {
        $plans = Plan::query()->withCount('organizations')
            ->orderBy('is_demo')->orderByRaw('max_units is null')->orderBy('max_units')->orderBy('name')
            ->get()
            ->map(fn (Plan $plan) => [...self::present($plan), 'organizations_count' => $plan->organizations_count ?? 0]);

        return Inertia::render('platform/plans/index', ['plans' => $plans]);
    }

    public function create(): Response
    {
        return Inertia::render('platform/plans/create');
    }

    public function store(PlanRequest $request, SavePlan $save): RedirectResponse
    {
        $save->handle(new Plan, $request->planData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan creado.')]);

        return to_route('platform.plans.index');
    }

    public function edit(Plan $plan): Response
    {
        return Inertia::render('platform/plans/edit', [
            'plan' => self::present($plan),
            'organizations_count' => $plan->organizations()->count(),
        ]);
    }

    public function update(PlanRequest $request, Plan $plan, SavePlan $save): RedirectResponse
    {
        $save->handle($plan, $request->planData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan actualizado.')]);

        return to_route('platform.plans.index');
    }

    public function destroy(Plan $plan, DeletePlan $delete): RedirectResponse
    {
        $delete->handle($plan);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan borrado.')]);

        return to_route('platform.plans.index');
    }

    /**
     * @return array{id: int, name: string, max_units: int|null, min_units: int|null, monthly_price: array{amount: int, currency: string}|null, monthly_price_input: string, unit_price: array{amount: int, currency: string}|null, unit_price_input: string, usage_rate: string, usage_rate_input: string, features: list<string>, is_demo: bool, is_active: bool}
     */
    public static function present(Plan $plan): array
    {
        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'max_units' => $plan->max_units,
            'min_units' => $plan->min_units,
            'monthly_price' => $plan->monthly_price === null ? null : ['amount' => $plan->monthly_price, 'currency' => $plan->currency],
            // Para el formulario: en bolivianos, con punto decimal.
            'monthly_price_input' => self::input($plan->monthly_price),
            // SP1: precio por vivienda facturable al mes.
            'unit_price' => $plan->unit_price === null ? null : ['amount' => $plan->unit_price, 'currency' => $plan->currency],
            'unit_price_input' => self::input($plan->unit_price),
            // PL2/SP2: el porcentaje por uso, sobre lo recaudado.
            'usage_rate' => UsageRate::label($plan->usage_rate),
            'usage_rate_input' => UsageRate::toInput($plan->usage_rate),
            'features' => $plan->features,
            'is_demo' => $plan->is_demo,
            'is_active' => $plan->is_active,
        ];
    }

    private static function input(?int $minor): string
    {
        return $minor === null ? '' : sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }
}
