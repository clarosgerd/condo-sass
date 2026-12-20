<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\CancelPlanChange;
use App\Modules\Tenancy\Actions\SchedulePlanChange;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * X6: quien responde por la administradora pide otro plan, o cancela el pedido.
 */
final class PlanChangeController extends Controller
{
    public function store(Request $request, Organization $organization, SchedulePlanChange $schedule): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']], attributes: ['plan_id' => __('plan')]);
        $changed = $schedule->handle($organization, (int) $data['plan_id']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Listo: desde el :date pasás a :plan.', [
            'date' => $changed->next_plan_from?->format('d/m/Y'),
            'plan' => $changed->nextPlan->name ?? '',
        ])]);

        return back();
    }

    public function destroy(Organization $organization, CancelPlanChange $cancel): RedirectResponse
    {
        $cancel->handle($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cambio de plan cancelado: seguís con el tuyo.')]);

        return back();
    }
}
