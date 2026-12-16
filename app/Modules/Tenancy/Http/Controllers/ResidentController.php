<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Http\Listing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C8: todos los residentes del condominio activo, con búsqueda por nombre, correo o vivienda. Para
 * editarlos se entra por la vivienda (UnitResidentController).
 */
final class ResidentController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, [
            'name' => 'users.name',
            'unit' => 'units.code',
            'relation' => 'unit_residents.relation',
            'since' => 'unit_residents.since',
        ], defaultSort: 'name');
        $relation = ResidentRelation::tryFrom((string) $request->query('relation', ''));

        // El scope filtra unit_residents por condominio; la FK compuesta garantiza que la
        // vivienda es del mismo condominio.
        $query = UnitResident::query()
            ->select('unit_residents.*')
            ->join('users', 'users.id', '=', 'unit_residents.user_id')
            ->join('units', 'units.id', '=', 'unit_residents.unit_id')
            ->with(['user', 'unit'])
            ->when($relation !== null, fn ($query) => $query->where('unit_residents.relation', $relation));

        $listing->search($query, ['users.name', 'users.email', 'units.code']);
        $listing->sort($query)->orderBy('unit_residents.id');

        $residents = $listing->paginate($query)->through(fn (UnitResident $resident) => [
            ...UnitResidentController::present($resident),
            'unit' => ['id' => $resident->unit->id, 'code' => $resident->unit->code],
        ]);

        return Inertia::render('condominium/residents/index', [
            'residents' => $residents,
            'filters' => [...$listing->filters(), 'relation' => $relation?->value],
            'relations' => UnitResidentController::relations(),
        ]);
    }
}
