<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\SaveAuthorizedVisitor;
use App\Modules\Access\Enums\AuthorizedVisitorType;
use App\Modules\Access\Http\Requests\AuthorizedVisitorRequest;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Support\AuthorizedVisitorView;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * P1 (ACC-11): el personal doméstico y las visitas frecuentes que cargó el residente, en las
 * unidades donde vive hoy. La autorización va en cada ruta (`can:`).
 */
final class AuthorizedVisitorController extends Controller
{
    public function index(Request $request, ListResidentUnits $residentUnits): Response
    {
        $userId = (int) $request->user()?->id;
        $codes = array_column($residentUnits->handle($userId), 'code', 'id');
        $visitors = AuthorizedVisitor::query()->hostedBy($userId)->whereIn('unit_id', array_keys($codes))
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get();

        return Inertia::render('condominium/access/frequent/mine', [
            'visitors' => $visitors->map(fn (AuthorizedVisitor $visitor) => AuthorizedVisitorView::row($visitor, $codes[$visitor->unit_id] ?? null))->values(),
            'units' => array_map(fn (int $id, string $code) => ['value' => $id, 'label' => $code], array_keys($codes), $codes),
            'types' => AuthorizedVisitorType::options(),
        ]);
    }

    public function store(AuthorizedVisitorRequest $request, SaveAuthorizedVisitor $save): RedirectResponse
    {
        $visitor = $save->handle(null, $request->visitorData(), [
            'unit_id' => $request->integer('unit_id'), 'host_id' => (int) $request->user()?->id, 'by_administration' => false,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name quedó en la lista.', ['name' => $visitor->name])]);

        return to_route('condominium.access.frequent.mine.index');
    }

    public function update(AuthorizedVisitorRequest $request, AuthorizedVisitor $authorizedVisitor, SaveAuthorizedVisitor $save): RedirectResponse
    {
        $save->handle($authorizedVisitor, $request->visitorData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cambios guardados.')]);

        return to_route('condominium.access.frequent.mine.index');
    }
}
