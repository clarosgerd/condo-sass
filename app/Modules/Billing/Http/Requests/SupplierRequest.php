<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * EG1 (ACC-21): alta y edición de un proveedor. Solo el nombre es obligatorio. Que no se repita lo
 * controla SaveSupplier.
 */
final class SupplierRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $text = fn (string $key): ?string => trim((string) $this->input($key)) ?: null;

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'nit' => $text('nit'),
            'contact_name' => $text('contact_name'),
            'phone' => $text('phone'),
            'email' => $text('email'),
            'notes' => $text('notes'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'nit' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('nombre'),
            'nit' => __('NIT'),
            'contact_name' => __('contacto'),
            'phone' => __('teléfono'),
            'email' => __('correo'),
            'notes' => __('notas'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['nit.regex' => __('El NIT lleva solo números.')];
    }

    /**
     * @return array{name: string, nit: string|null, contact_name: string|null, phone: string|null, email: string|null, notes: string|null, is_active: bool}
     */
    public function supplierData(): array
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;

        return [
            'name' => $this->string('name')->toString(),
            'nit' => $text('nit'),
            'contact_name' => $text('contact_name'),
            'phone' => $text('phone'),
            'email' => $text('email'),
            'notes' => $text('notes'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
