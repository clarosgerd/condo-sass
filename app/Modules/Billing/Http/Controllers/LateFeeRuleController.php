<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveLateFeeRule;
use App\Modules\Billing\Http\Requests\LateFeeRuleRequest;
use App\Modules\Billing\Models\Account;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * H2: guarda la regla de mora de una cuenta, desde su pantalla de edición. Para dejar de cobrar
 * multas se desactiva (las ya cargadas quedan).
 */
final class LateFeeRuleController extends Controller
{
    public function update(Account $account, LateFeeRuleRequest $request, SaveLateFeeRule $save): RedirectResponse
    {
        $rule = $save->handle($account, $request->ruleData());

        Inertia::flash('toast', ['type' => 'success', 'message' => $rule->is_active
            ? __('Regla de mora guardada: el proceso de cada mañana la aplica.')
            : __('Regla de mora desactivada: no se cargan multas nuevas.')]);

        return back();
    }
}
