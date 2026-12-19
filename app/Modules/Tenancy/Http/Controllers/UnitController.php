<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\CreateUnit;
use App\Modules\Tenancy\Actions\DeleteUnit;
use App\Modules\Tenancy\Actions\UpdateUnit;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Requests\UnitRequest;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Shared\Http\Listing;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C3: viviendas del condominio activo. Las consultas ya van filtradas por el condominio (scope); la
 * autorización va en cada ruta (`can:`).
 */
final class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, [
            'code' => 'code',
            'block' => 'block',
            'type' => 'type',
            'residents' => 'residents_count',
        ], defaultSort: 'code');
        $type = UnitType::tryFrom((string) $request->query('type', ''));

        $query = Unit::query()
            ->withCount('residents')
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            // La de administración va siempre primero.
            ->orderByRaw("type = 'administration' desc");

        $listing->search($query, ['code', 'block']);
        $listing->sort($query)->orderBy('id');

        $units = $listing->paginate($query)
            ->through(fn (Unit $unit) => [...$this->present($unit), 'residents_count' => $unit->residents_count]);

        return Inertia::render('condominium/units/index', [
            'units' => $units,
            'filters' => [...$listing->filters(), 'type' => $type?->value],
            'types' => $this->types(UnitType::cases()),
            'can' => ['create' => Gate::allows('create', Unit::class), 'import' => Gate::allows('import', Unit::class)],
            // D8: solo quien da de alta viviendas ve el aviso de plan superado.
            'plan_notice' => Gate::allows('create', Unit::class) ? $this->planNotice() : null,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/units/create', ['types' => $this->types(UnitType::selectable())]);
    }

    public function store(UnitRequest $request, CreateUnit $create): RedirectResponse
    {
        $unit = $create->handle($request->unitData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unidad :code creada.', ['code' => $unit->code])]);

        return to_route('condominium.units.show', $unit);
    }

    public function show(Unit $unit): Response
    {
        $canSeeResidents = Gate::allows('viewResidents', $unit);

        return Inertia::render('condominium/units/show', [
            'unit' => $this->present($unit),
            'residents' => $canSeeResidents
                ? $unit->residents()->with('user')->orderByDesc('is_primary')->orderBy('id')->get()
                    ->map(fn (UnitResident $resident) => UnitResidentController::present($resident))
                : [],
            'relations' => UnitResidentController::relations(),
            'can' => [
                'update' => Gate::allows('update', $unit),
                'delete' => Gate::allows('delete', $unit),
                'viewResidents' => $canSeeResidents,
                'manageResidents' => Gate::allows('addResident', $unit),
            ],
        ]);
    }

    public function edit(Unit $unit): Response
    {
        return Inertia::render('condominium/units/edit', [
            'unit' => $this->present($unit),
            'types' => $this->types(UnitType::selectable()),
        ]);
    }

    public function update(UnitRequest $request, Unit $unit, UpdateUnit $update): RedirectResponse
    {
        $update->handle($unit, $request->unitData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unidad actualizada.')]);

        return to_route('condominium.units.show', $unit);
    }

    public function destroy(Unit $unit, DeleteUnit $delete): RedirectResponse
    {
        $delete->handle($unit);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unidad :code borrada.', ['code' => $unit->code])]);

        return to_route('condominium.units.index');
    }

    /**
     * @return array{id: int, code: string, block: string|null, floor: string|null, type: string, type_label: string, aliquot: string|null, area_m2: string|null, is_active: bool, is_administration: bool}
     */
    private function present(Unit $unit): array
    {
        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'block' => $unit->block,
            'floor' => $unit->floor,
            'type' => $unit->type->value,
            'type_label' => $unit->type->label(),
            'aliquot' => $unit->aliquot,
            'area_m2' => $unit->area_m2,
            'is_active' => $unit->is_active,
            'is_administration' => $unit->isAdministration(),
        ];
    }

    /**
     * @param  list<UnitType>  $types
     * @return list<array{value: string, label: string}>
     */
    private function types(array $types): array
    {
        return array_map(fn (UnitType $type) => ['value' => $type->value, 'label' => $type->label()], $types);
    }

    /**
     * @return array{plan: string, units: int, max_units: int}|null
     */
    private function planNotice(): ?array
    {
        $organization = Condominium::query()->with('organization.plan')->find(app(TenantContext::class)->idOrFail())?->organization;

        return $organization === null ? null : OrganizationUsage::exceededNotice($organization);
    }
}
