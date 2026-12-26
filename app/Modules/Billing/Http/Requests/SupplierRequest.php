<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\SupplierCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'category' => $text('category'),
            'recommended' => $this->boolean('recommended'),
            'public_note' => $text('public_note'),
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
            'phone' => ['nullable', 'required_if_accepted:recommended', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            // SD1: un recomendado lo ven los residentes, con rubro y teléfono.
            'category' => ['nullable', 'required_if_accepted:recommended', Rule::enum(SupplierCategory::class)],
            'recommended' => ['boolean'],
            'public_note' => ['nullable', 'string', 'max:300'],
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
            'category' => __('rubro'),
            'public_note' => __('nota para los residentes'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nit.regex' => __('El NIT lleva solo números.'),
            'phone.required_if_accepted' => __('Para recomendarlo hace falta el teléfono.'),
            'category.required_if_accepted' => __('Para recomendarlo elegí el rubro.'),
        ];
    }

    /**
     * @return array{name: string, nit: string|null, contact_name: string|null, phone: string|null, email: string|null, notes: string|null, is_active: bool, category: SupplierCategory|null, recommended: bool, public_note: string|null}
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
            'category' => SupplierCategory::tryFrom((string) $this->input('category')),
            'recommended' => $this->boolean('recommended'),
            'public_note' => $text('public_note'),
        ];
    }
}
