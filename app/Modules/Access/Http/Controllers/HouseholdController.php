<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Actions\RemovePet;
use App\Modules\Access\Actions\RemoveVehicle;
use App\Modules\Access\Actions\SavePet;
use App\Modules\Access\Actions\SaveVehicle;
use App\Modules\Access\Enums\PetSpecies;
use App\Modules\Access\Enums\VehicleKind;
use App\Modules\Access\Http\Requests\PetRequest;
use App\Modules\Access\Http\Requests\VehicleRequest;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Support\HouseholdUnits;
use App\Modules\Access\Support\HouseholdView;
use App\Modules\Access\Support\PrivatePhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PV1 (ACC-20): mascotas y vehículos por vivienda. Un residente ve y carga los de su vivienda;
 * portería busca entre todos; la administración, además, carga o corrige los de cualquiera. La
 * autorización va en cada ruta (`can:`).
 */
final class HouseholdController extends Controller
{
    public function index(Request $request, HouseholdView $view, HouseholdUnits $units): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $search = is_string($request->query('buscar')) ? $request->query('buscar') : null;
        $unitId = is_numeric($request->query('vivienda')) ? (int) $request->query('vivienda') : null;
        $found = $view->find($user, $search, $unitId);

        return Inertia::render('condominium/household/index', [
            'pets' => $view->pets($found['pets'], $user, fn (UnitPet $pet): string => route('condominium.household.pets.photo', ['unitPet' => $pet->id, 'v' => $pet->updated_at?->getTimestamp()])),
            'vehicles' => $view->vehicles($found['vehicles'], $user),
            'units' => array_map(fn (array $unit): array => ['value' => (string) $unit['id'], 'label' => $unit['code']], $units->assignable($user)),
            'species' => PetSpecies::options(),
            'kinds' => VehicleKind::options(),
            'filters' => ['search' => $search, 'unit' => $unitId],
            'limit' => HouseholdView::LIMIT,
            'photo_max_kb' => PrivatePhotos::MAX_KB,
            'can' => [
                'create' => Gate::allows('create', UnitPet::class),
                'view_all' => Gate::allows('viewAll', UnitPet::class),
                'report_lost' => Gate::allows('create', LostFoundPost::class),
            ],
        ]);
    }

    public function storePet(PetRequest $request, SavePet $save): RedirectResponse
    {
        $pet = $save->handle($this->user($request), null, $request->petData(), $request->photo(), $request->photoExtension());

        return $this->saved(__('Mascota :name cargada.', ['name' => $pet->name]));
    }

    public function updatePet(PetRequest $request, UnitPet $unitPet, SavePet $save): RedirectResponse
    {
        $save->handle($this->user($request), $unitPet, $request->petData(), $request->photo(), $request->photoExtension());

        return $this->saved(__('Mascota :name guardada.', ['name' => $unitPet->name]));
    }

    public function destroyPet(UnitPet $unitPet, RemovePet $remove): RedirectResponse
    {
        $remove->handle($unitPet);

        return $this->saved(__('Mascota :name borrada.', ['name' => $unitPet->name]));
    }

    public function petPhoto(UnitPet $unitPet): StreamedResponse
    {
        return PrivatePhotos::stream($unitPet->photo_path);
    }

    public function storeVehicle(VehicleRequest $request, SaveVehicle $save): RedirectResponse
    {
        $vehicle = $save->handle($this->user($request), null, $request->vehicleData());

        return $this->saved(__('Vehículo :plate cargado.', ['plate' => $vehicle->plate]));
    }

    public function updateVehicle(VehicleRequest $request, UnitVehicle $unitVehicle, SaveVehicle $save): RedirectResponse
    {
        $vehicle = $save->handle($this->user($request), $unitVehicle, $request->vehicleData());

        return $this->saved(__('Vehículo :plate guardado.', ['plate' => $vehicle->plate]));
    }

    public function destroyVehicle(UnitVehicle $unitVehicle, RemoveVehicle $remove): RedirectResponse
    {
        $remove->handle($unitVehicle);

        return $this->saved(__('Vehículo :plate borrado.', ['plate' => $unitVehicle->plate]));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(fallback: route('condominium.household.index'));
    }
}
