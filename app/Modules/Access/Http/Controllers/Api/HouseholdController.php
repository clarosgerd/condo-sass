<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Actions\RemovePet;
use App\Modules\Access\Actions\RemoveVehicle;
use App\Modules\Access\Actions\SavePet;
use App\Modules\Access\Actions\SaveVehicle;
use App\Modules\Access\Http\Controllers\SignedPetPhotoController;
use App\Modules\Access\Http\Requests\PetRequest;
use App\Modules\Access\Http\Requests\VehicleRequest;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Support\HouseholdView;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PV1 (ACC-20): mascotas y vehículos desde la app. La foto de la mascota va por URL firmada, que
 * vence a los 10 minutos.
 */
#[Group('Mascotas y vehículos', weight: 4)]
final class HouseholdController extends Controller
{
    /**
     * Las mascotas y los vehículos que ve el usuario: un residente, los de sus viviendas; portería y la
     * administración, los de todas (hasta 100 de cada uno).
     */
    #[QueryParameter('q', description: 'Placa, nombre de la mascota o código de vivienda.', type: 'string')]
    #[QueryParameter('unit_id', description: 'Solo los de esa vivienda.', type: 'integer')]
    public function index(Request $request, HouseholdView $view): JsonResponse
    {
        $user = $this->user($request);
        $found = $view->find($user, is_string($request->query('q')) ? $request->query('q') : null, is_numeric($request->query('unit_id')) ? (int) $request->query('unit_id') : null);

        return response()->json(['data' => [
            'pets' => $view->pets($found['pets'], $user, fn (UnitPet $pet): string => (string) SignedPetPhotoController::url($pet)),
            'vehicles' => $view->vehicles($found['vehicles'], $user),
        ]]);
    }

    /**
     * Cargar una mascota (multipart, con `photo` opcional). Sin `unit_id`, va a la única vivienda del
     * residente.
     */
    public function storePet(PetRequest $request, SavePet $save, HouseholdView $view): JsonResponse
    {
        $pet = $save->handle($this->user($request), null, $request->petData(), $request->photo(), $request->photoExtension());

        return response()->json(['data' => $this->pet($view, $pet, $request)], 201);
    }

    /**
     * Corregir una mascota (multipart). `remove_photo` saca la foto.
     */
    public function updatePet(PetRequest $request, UnitPet $unitPet, SavePet $save, HouseholdView $view): JsonResponse
    {
        $pet = $save->handle($this->user($request), $unitPet, $request->petData(), $request->photo(), $request->photoExtension());

        return response()->json(['data' => $this->pet($view, $pet, $request)]);
    }

    /**
     * Borrar una mascota y su foto.
     */
    public function destroyPet(UnitPet $unitPet, RemovePet $remove): Response
    {
        $remove->handle($unitPet);

        return response()->noContent();
    }

    /**
     * Cargar un vehículo. La placa es única en el condominio.
     */
    public function storeVehicle(VehicleRequest $request, SaveVehicle $save, HouseholdView $view): JsonResponse
    {
        $vehicle = $save->handle($this->user($request), null, $request->vehicleData());

        return response()->json(['data' => $view->vehicles([$vehicle], $this->user($request))[0]], 201);
    }

    /**
     * Corregir un vehículo.
     */
    public function updateVehicle(VehicleRequest $request, UnitVehicle $unitVehicle, SaveVehicle $save, HouseholdView $view): JsonResponse
    {
        $vehicle = $save->handle($this->user($request), $unitVehicle, $request->vehicleData());

        return response()->json(['data' => $view->vehicles([$vehicle], $this->user($request))[0]]);
    }

    /**
     * Borrar un vehículo.
     */
    public function destroyVehicle(UnitVehicle $unitVehicle, RemoveVehicle $remove): Response
    {
        $remove->handle($unitVehicle);

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function pet(HouseholdView $view, UnitPet $pet, Request $request): array
    {
        return $view->pets([$pet], $this->user($request), fn (UnitPet $pet): string => (string) SignedPetPhotoController::url($pet))[0];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
