<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\SaveAuthorizedVisitor;
use App\Modules\Access\Enums\AuthorizedVisitorType;
use App\Modules\Access\Http\Requests\AdministrationAuthorizedVisitorRequest;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Support\AuthorizedVisitorView;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * P1 (ACC-11): todas las visitas frecuentes del condominio, para la administración. Las carga para
 * cualquier unidad y puede cambiar o pausar también las de los residentes.
 */
final class AdministrationAuthorizedVisitorController extends Controller
{
    public function index(Request $request, ListActiveUnits $units, DescribeUnits $describe): Response
    {
        $listing = Listing::fromRequest($request, ['name' => 'name', 'document' => 'document'], defaultSort: 'name');
        $unitId = $request->integer('unit') ?: null;
        $status = (string) $request->query('status', '');
        $status = in_array($status, ['active', 'paused'], true) ? $status : null;

        $query = AuthorizedVisitor::query()->with('host:id,name')
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->when($status !== null, fn ($query) => $query->where('is_active', $status === 'active'));
        $listing->search($query, ['name', 'document', 'plate']);
        $listing->sort($query)->orderBy('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (AuthorizedVisitor $visitor): int => $visitor->unit_id)->all()));

        return Inertia::render('condominium/access/frequent/index', [
            'visitors' => $page->through(fn (AuthorizedVisitor $visitor) => [
                ...AuthorizedVisitorView::row($visitor, $described[$visitor->unit_id]['code'] ?? null),
                'host' => $visitor->hostLabel(),
            ]),
            'filters' => [...$listing->filters(), 'unit' => $unitId, 'status' => $status],
            'units' => array_map(fn (array $unit) => [
                'value' => $unit['id'],
                'label' => $unit['resident'] === null ? $unit['code'] : $unit['code'].' · '.$unit['resident'],
            ], $units->handle()),
            'types' => AuthorizedVisitorType::options(),
        ]);
    }

    public function store(AdministrationAuthorizedVisitorRequest $request, SaveAuthorizedVisitor $save): RedirectResponse
    {
        $visitor = $save->handle(null, $request->visitorData(), [
            'unit_id' => $request->integer('unit_id'), 'host_id' => (int) $request->user()?->id, 'by_administration' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name quedó en la lista.', ['name' => $visitor->name])]);

        return to_route('condominium.access.frequent.index');
    }

    public function update(AdministrationAuthorizedVisitorRequest $request, AuthorizedVisitor $authorizedVisitor, SaveAuthorizedVisitor $save): RedirectResponse
    {
        $save->handle($authorizedVisitor, $request->visitorData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cambios guardados.')]);

        return to_route('condominium.access.frequent.index');
    }
}
