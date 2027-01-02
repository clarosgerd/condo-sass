<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Rules\DemoOnlyEmail;
use App\Shared\Phone\PhoneNumber;
use App\Shared\Phone\PhoneRule;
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
            // WP1: el celular de la persona, para WhatsApp. Vacío lo borra.
            'phone' => ['nullable', 'string', 'max:30', new PhoneRule],
        ];

        if ($this->isMethod('POST')) {
            return [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email', 'max:255', new DemoOnlyEmail],
                ...$rules,
            ];
        }

        return [...$rules, 'until' => ['nullable', 'date', 'after_or_equal:since']];
    }

    /**
     * @return array{name: string, email: string, relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, phone?: string|null}
     */
    public function newResidentData(): array
    {
        /** @var array{name: string, email: string, relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, phone?: string|null} */
        return $this->withPhone($this->validated());
    }

    /**
     * @return array{relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, until?: string|null, phone?: string|null}
     */
    public function residentData(): array
    {
        /** @var array{relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, until?: string|null, phone?: string|null} */
        return $this->withPhone($this->validated());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withPhone(array $data): array
    {
        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize(is_string($data['phone']) ? $data['phone'] : null);
        }

        return $data;
    }
}
