<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Geography\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;

/**
 * Alta y edición de un condominio (C2). En el alta el superadmin puede indicar el correo de un
 * usuario existente como primer administrador. La autorización la hace la ruta (`can:`).
 */
final class CondominiumRequest extends FormRequest
{
    /**
     * @return array<string, list<string|In|Enum>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'currency' => ['required', 'string', Rule::in(Condominium::CURRENCIES)],
            'timezone' => ['required', 'string', 'timezone:all'],
            'unit_label' => ['required', 'string', Rule::in(Condominium::UNIT_LABELS)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', Rule::enum(Department::class)],
        ];

        if ($this->isMethod('POST')) {
            $rules['admin_email'] = ['nullable', 'string', 'email', 'exists:users,email'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['admin_email.exists' => __('No hay ningún usuario registrado con ese correo.')];
    }

    /**
     * @return array{name: string, country: string, currency: string, timezone: string, unit_label: string, address?: string|null, city?: string|null}
     */
    public function condominiumData(): array
    {
        /** @var array{name: string, country: string, currency: string, timezone: string, unit_label: string, address?: string|null, city?: string|null} */
        return $this->safe()->except('admin_email');
    }
}
