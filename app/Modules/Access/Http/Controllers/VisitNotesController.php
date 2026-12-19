<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\UpdateVisitNotes;
use App\Modules\Access\Http\Requests\VisitNotesRequest;
use App\Modules\Access\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * M2 (ACC-07): editar las observaciones, desde portería o desde la bitácora. Vuelve a la pantalla
 * de la que vino, con sus filtros. Quién puede está en VisitPolicy::updateNotes.
 */
final class VisitNotesController extends Controller
{
    public function update(VisitNotesRequest $request, Visit $visit, UpdateVisitNotes $update): RedirectResponse
    {
        $update->handle($visit, $request->notes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Observaciones guardadas.')]);

        return back(fallback: route('condominium.access.gate'));
    }
}
