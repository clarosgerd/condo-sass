<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de una vivienda (C3). El código es único dentro del condominio. La unidad
 * "Administración" no cambia de tipo ni se desactiva. La autorización la hace la ruta (`can:`).
 */
final class UnitRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $unit = $this->route('unit');
        $unit = $unit instanceof Unit ? $unit : null;
        $isAdministration = $unit?->isAdministration() ?? false;

        return [
            'code' => [
                'required', 'string', 'max:30',
                Rule::unique('units', 'code')
                    ->where('condominium_id', app(TenantContext::class)->idOrFail())
                    ->ignore($unit?->id),
            ],
            'block' => ['nullable', 'string', 'max:30'],
            'floor' => ['nullable', 'string', 'max:10'],
            'type' => $isAdministration
                ? ['nullable']
                : ['required', Rule::enum(UnitType::class)->only(UnitType::selectable())],
            'aliquot' => ['nullable', 'numeric', 'decimal:0,5', 'min:0', 'max:100'],
            'area_m2' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.unique' => __('Ya hay una unidad con ese código en este condominio.')];
    }

    /**
     * @return array{code: string, block?: string|null, floor?: string|null, type: string, aliquot?: string|float|int|null, area_m2?: string|float|int|null, is_active?: bool}
     */
    public function unitData(): array
    {
        /** @var array{code: string, block?: string|null, floor?: string|null, type: string, aliquot?: string|float|int|null, area_m2?: string|float|int|null, is_active?: bool} */
        return $this->validated();
    }
}
