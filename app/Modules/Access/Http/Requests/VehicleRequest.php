<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\VehicleKind;
use App\Modules\Access\Support\HouseholdView;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PV1 (ACC-20): cargar o corregir un vehículo. La placa se normaliza como en las visitas; la
 * vivienda y que no se repita los revisa SaveVehicle.
 */
final class VehicleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate');
        $description = $this->input('description');

        $this->merge([
            'plate' => is_string($plate) ? HouseholdView::plate($plate) : $plate,
            'description' => is_string($description) && trim($description) !== '' ? trim($description) : null,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['nullable', 'integer'],
            'plate' => ['required', 'string', 'max:12', 'regex:/^[0-9A-Z-]+$/'],
            'kind' => ['required', Rule::enum(VehicleKind::class)],
            'description' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['unit_id' => __('vivienda'), 'plate' => __('placa'), 'kind' => __('qué es'), 'description' => __('descripción')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['plate.regex' => __('La placa lleva solo números, letras y guion.')];
    }

    /**
     * @return array{unit_id: int|null, plate: string, kind: VehicleKind, description: string|null}
     */
    public function vehicleData(): array
    {
        $description = $this->validated('description');

        return [
            'unit_id' => $this->filled('unit_id') ? $this->integer('unit_id') : null,
            'plate' => (string) $this->validated('plate'),
            'kind' => VehicleKind::from((string) $this->validated('kind')),
            'description' => is_string($description) ? $description : null,
        ];
    }
}
