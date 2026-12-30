<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Gate;

/**
 * PV1 (ACC-20): las mascotas y los vehículos que ve cada uno. Un residente, los de sus viviendas;
 * portería y la administración, los de todas, con un buscador por placa, nombre de la mascota o
 * vivienda.
 */
final class HouseholdView
{
    public const int LIMIT = 100;

    /** Vehículos que se mandan a portería para avisar la placa mientras se escribe. */
    public const int GATE_LIMIT = 3000;

    public function __construct(
        private readonly ListResidentUnits $resident,
        private readonly ListActiveUnits $active,
        private readonly DescribeUnits $describe,
    ) {}

    /**
     * @return array{pets: EloquentCollection<int, UnitPet>, vehicles: EloquentCollection<int, UnitVehicle>}
     */
    public function find(User $viewer, ?string $search = null, ?int $unitId = null): array
    {
        $all = Gate::forUser($viewer)->allows('viewAll', UnitPet::class);
        $search = $search === null || trim($search) === '' ? null : trim($search);
        $plate = $search === null ? null : self::plate($search);
        $own = $all ? null : array_column($this->resident->handle($viewer->id), 'id');
        $matchingUnits = $search === null ? [] : array_column(array_filter(
            $this->active->handle(),
            fn (array $unit): bool => mb_stripos($unit['code'], $search) !== false,
        ), 'id');

        $pets = UnitPet::query();
        $vehicles = UnitVehicle::query();
        $this->scope($pets, $own, $unitId, $search === null ? null : $matchingUnits, fn ($query) => $query->whereLike('name', '%'.$search.'%'));
        $this->scope($vehicles, $own, $unitId, $search === null ? null : $matchingUnits, fn ($query) => $query->whereLike('plate', '%'.$plate.'%')->orWhereLike('description', '%'.$search.'%'));

        return ['pets' => $pets->get(), 'vehicles' => $vehicles->get()];
    }

    /**
     * @param  Builder<UnitPet>|Builder<UnitVehicle>  $query
     * @param  list<int>|null  $own  las viviendas del residente; null si ve todas
     * @param  list<int>|null  $matchingUnits  las viviendas cuyo código coincide con la búsqueda; null sin búsqueda
     */
    private function scope(Builder $query, ?array $own, ?int $unitId, ?array $matchingUnits, Closure $matches): void
    {
        $query
            ->when($own !== null, fn ($query) => $query->whereIn('unit_id', $own))
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->when($matchingUnits !== null, fn ($query) => $query->where(fn ($query) => $matches($query)->orWhereIn('unit_id', $matchingUnits)))
            ->orderBy('unit_id')->orderBy('id')->limit(self::LIMIT);
    }

    /**
     * @param  iterable<UnitPet>  $pets
     * @param  Closure(UnitPet): string  $photoUrl
     * @return list<array{id: int, unit_id: int, unit: string|null, name: string, species: string, species_label: string, description: string|null, photo_url: string|null, can: array{update: bool, delete: bool}}>
     */
    public function pets(iterable $pets, User $viewer, Closure $photoUrl): array
    {
        $pets = collect($pets);
        $units = $this->describe->handle(array_values(array_unique($pets->pluck('unit_id')->all())));

        return array_values($pets->map(fn (UnitPet $pet): array => [
            'id' => $pet->id,
            'unit_id' => $pet->unit_id,
            'unit' => $units[$pet->unit_id]['code'] ?? null,
            'name' => $pet->name,
            'species' => $pet->species->value,
            'species_label' => $pet->species->label(),
            'description' => $pet->description,
            'photo_url' => $pet->photo_path === null ? null : $photoUrl($pet),
            'can' => $this->can($viewer, $pet),
        ])->all());
    }

    /**
     * @param  iterable<UnitVehicle>  $vehicles
     * @return list<array{id: int, unit_id: int, unit: string|null, plate: string, kind: string, kind_label: string, description: string|null, can: array{update: bool, delete: bool}}>
     */
    public function vehicles(iterable $vehicles, User $viewer): array
    {
        $vehicles = collect($vehicles);
        $units = $this->describe->handle(array_values(array_unique($vehicles->pluck('unit_id')->all())));

        return array_values($vehicles->map(fn (UnitVehicle $vehicle): array => [
            'id' => $vehicle->id,
            'unit_id' => $vehicle->unit_id,
            'unit' => $units[$vehicle->unit_id]['code'] ?? null,
            'plate' => $vehicle->plate,
            'kind' => $vehicle->kind->value,
            'kind_label' => $vehicle->kind->label(),
            'description' => $vehicle->description,
            'can' => $this->can($viewer, $vehicle),
        ])->all());
    }

    /**
     * Para portería: todas las placas con su vivienda, para avisar mientras se escribe (también sin
     * conexión, con la copia de la página). Vacío si no puede verlas.
     *
     * @return list<array{plate: string, unit: string|null, kind_label: string, description: string|null}>
     */
    public function gatePlates(User $viewer): array
    {
        if (! Gate::forUser($viewer)->allows('viewAll', UnitPet::class)) {
            return [];
        }

        $vehicles = UnitVehicle::query()->orderBy('plate')->limit(self::GATE_LIMIT)->get();
        $units = $this->describe->handle(array_values(array_unique($vehicles->pluck('unit_id')->all())));

        return array_values($vehicles->map(fn (UnitVehicle $vehicle): array => [
            'plate' => $vehicle->plate,
            'unit' => $units[$vehicle->unit_id]['code'] ?? null,
            'kind_label' => $vehicle->kind->label(),
            'description' => $vehicle->description,
        ])->all());
    }

    /** La placa como se guarda: mayúsculas, sin espacios (igual que en las visitas). */
    public static function plate(string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $value) ?? '');
    }

    /**
     * @return array{update: bool, delete: bool}
     */
    private function can(User $viewer, UnitPet|UnitVehicle $item): array
    {
        return [
            'update' => Gate::forUser($viewer)->allows('update', $item),
            'delete' => Gate::forUser($viewer)->allows('delete', $item),
        ];
    }
}
