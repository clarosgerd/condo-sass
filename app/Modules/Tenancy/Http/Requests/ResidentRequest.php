<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Enums\ResidentRelation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agregar (POST) y editar (PUT) un residente (C4). Al agregar se indica la persona por nombre y
 * correo; al editar, la persona no cambia. La autorización la hace la ruta (`can:`).
 */
final class ResidentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_primary' => $this->boolean('is_primary'),
            'is_billing_contact' => $this->boolean('is_billing_contact'),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $rules = [
            'relation' => ['required', Rule::enum(ResidentRelation::class)],
            'is_primary' => ['boolean'],
            'is_billing_contact' => ['boolean'],
            'since' => ['nullable', 'date'],
        ];

        if ($this->isMethod('POST')) {
            return [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email', 'max:255'],
                ...$rules,
            ];
        }

        return [...$rules, 'until' => ['nullable', 'date', 'after_or_equal:since']];
    }

    /**
     * @return array{name: string, email: string, relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null}
     */
    public function newResidentData(): array
    {
        /** @var array{name: string, email: string, relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null} */
        return $this->validated();
    }

    /**
     * @return array{relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, until?: string|null}
     */
    public function residentData(): array
    {
        /** @var array{relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, until?: string|null} */
        return $this->validated();
    }
}
