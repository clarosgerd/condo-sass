<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Models\UtilityProvider;
use App\Shared\Geography\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\Unique;

/**
 * SC2 (doc 23): alta y edición de una empresa del catálogo. El nombre es único porque la lectura con
 * IA devuelve la empresa por su nombre; el NIT, entre las activas.
 */
final class UtilityProviderRequest extends FormRequest
{
    /**
     * @return array<string, list<string|In|Unique>>
     */
    public function rules(): array
    {
        $provider = $this->route('provider');
        $id = $provider instanceof UtilityProvider ? $provider->id : null;

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('utility_providers', 'name')->ignore($id)],
            'legal_name' => ['required', 'string', 'max:150'],
            'nit' => ['nullable', 'string', 'regex:/^\d{5,20}$/', Rule::unique('utility_providers', 'nit')->where('is_active', true)->ignore($id)],
            'city' => ['required', 'string', Rule::in([...array_column(Department::cases(), 'value'), Department::NATIONAL])],
            'service_type' => ['required', 'string', Rule::in(array_keys(UtilityProvider::UNITS))],
            'supply_label' => ['required', 'string', 'max:60'],
            'keywords' => ['nullable', 'string', 'max:600'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('nombre'), 'legal_name' => __('razón social'), 'city' => __('ciudad'), 'service_type' => __('servicio'),
            'supply_label' => __('nombre del número de suministro'), 'keywords' => __('palabras clave'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nit.regex' => __('El NIT lleva solo dígitos.'),
            'nit.unique' => __('Ya hay una empresa activa con ese NIT.'),
            'name.unique' => __('Ya hay una empresa con ese nombre.'),
        ];
    }

    /**
     * @return array{name: string, legal_name: string, nit: string|null, city: string, service_type: ServiceType, supply_label: string, keywords: list<string>, is_active: bool}
     */
    public function providerData(): array
    {
        $name = trim($this->string('name')->toString());
        $legal = trim($this->string('legal_name')->toString());

        return [
            'name' => $name,
            'legal_name' => $legal,
            'nit' => $this->filled('nit') ? $this->string('nit')->toString() : null,
            'city' => $this->string('city')->toString(),
            'service_type' => ServiceType::from($this->string('service_type')->toString()),
            'supply_label' => trim($this->string('supply_label')->toString()),
            'keywords' => UtilityProvider::keywordsFrom($this->string('keywords')->toString(), $name, $legal),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
