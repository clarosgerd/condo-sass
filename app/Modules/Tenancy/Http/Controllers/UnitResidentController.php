<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\RemoveResident;
use App\Modules\Tenancy\Actions\UpdateResident;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Http\Requests\ResidentRequest;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C4: residentes de una vivienda. Las rutas usan scopeBindings: el residente tiene que ser de esa
 * vivienda. La autorización va en cada ruta (`can:`).
 */
final class UnitResidentController extends Controller
{
    public function create(Unit $unit): Response
    {
        return Inertia::render('condominium/residents/create', [
            'unit' => ['id' => $unit->id, 'code' => $unit->code],
            'relations' => self::relations(),
        ]);
    }

    public function store(ResidentRequest $request, Unit $unit, AddResident $add): RedirectResponse
    {
        $add->handle($unit, $request->newResidentData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Residente agregado.')]);

        return to_route('condominium.units.show', $unit);
    }

    public function edit(Unit $unit, UnitResident $resident): Response
    {
        return Inertia::render('condominium/residents/edit', [
            'unit' => ['id' => $unit->id, 'code' => $unit->code],
            'resident' => self::present($resident),
            'relations' => self::relations(),
        ]);
    }

    public function update(ResidentRequest $request, Unit $unit, UnitResident $resident, UpdateResident $update): RedirectResponse
    {
        $update->handle($resident, $request->residentData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Residente actualizado.')]);

        return to_route('condominium.units.show', $unit);
    }

    public function destroy(Unit $unit, UnitResident $resident, RemoveResident $remove): RedirectResponse
    {
        $remove->handle($resident);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Residente quitado de la unidad.')]);

        return to_route('condominium.units.show', $unit);
    }

    /**
     * @return array{id: int, name: string, email: string, phone: string|null, relation: string, relation_label: string, is_primary: bool, is_billing_contact: bool, since: string|null, until: string|null}
     */
    public static function present(UnitResident $resident): array
    {
        return [
            'id' => $resident->id,
            'name' => $resident->user->name,
            'email' => $resident->user->email,
            'phone' => $resident->user->phone,
            'relation' => $resident->relation->value,
            'relation_label' => $resident->relation->label(),
            'is_primary' => $resident->is_primary,
            'is_billing_contact' => $resident->is_billing_contact,
            'since' => $resident->since?->toDateString(),
            'until' => $resident->until?->toDateString(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function relations(): array
    {
        return array_map(
            fn (ResidentRelation $relation) => ['value' => $relation->value, 'label' => $relation->label()],
            ResidentRelation::cases(),
        );
    }
}
