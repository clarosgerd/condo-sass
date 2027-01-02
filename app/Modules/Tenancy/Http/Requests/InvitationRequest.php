<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Rules\DemoOnlyEmail;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * C7: invitar. Propietario e inquilino llevan vivienda (activa, del condominio activo); el personal
 * no. La autorización la hace la ruta (`can:`).
 */
final class InvitationRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $resident = CondominiumRole::tryFrom((string) $this->input('role'))?->isResident() ?? false;

        return [
            'email' => ['required', 'string', 'email', 'max:255', new DemoOnlyEmail],
            'role' => ['required', Rule::enum(CondominiumRole::class)],
            'unit_id' => $resident
                ? ['required', 'integer', Rule::exists('units', 'id')
                    ->where('condominium_id', app(TenantContext::class)->idOrFail())
                    ->where('is_active', true)
                    ->whereNot('type', UnitType::Administration->value)]
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.required' => __('Elegí la unidad del propietario o inquilino.'),
            'unit_id.exists' => __('Esa unidad no está disponible.'),
            'unit_id.prohibited' => __('El personal se invita sin unidad.'),
        ];
    }

    /**
     * @return array{email: string, role: string, unit_id?: int|string|null}
     */
    public function invitationData(): array
    {
        /** @var array{email: string, role: string, unit_id?: int|string|null} */
        return $this->validated();
    }
}
