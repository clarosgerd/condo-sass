<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * X3: el registro de una administradora. Que el plan esté a la venta lo controla RegisterOrganization.
 */
final class OrganizationSignupRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tax_id' => trim((string) $this->input('tax_id')) ?: null,
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'organization' => ['required', 'string', 'max:120'],
            'tax_id' => ['nullable', 'regex:/^\d{5,15}$/'],
            'phone' => ['required', 'string', 'regex:/^[+\d][\d\s-]{6,24}$/'],
            'plan_id' => ['required', 'integer'],
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['organization' => __('nombre de la administradora'), 'tax_id' => __('NIT'), 'phone' => __('teléfono'), 'plan_id' => __('plan'), 'name' => __('tu nombre')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tax_id.regex' => __('El NIT va solo con números.'), 'phone.regex' => __('Un teléfono como 70012345.')];
    }

    /**
     * @return array{organization: string, tax_id: string|null, phone: string, plan_id: int, name: string, email: string, password: string}
     */
    public function signupData(): array
    {
        $taxId = $this->input('tax_id');

        return [
            'organization' => $this->string('organization')->toString(),
            'tax_id' => is_string($taxId) ? $taxId : null,
            'phone' => $this->string('phone')->toString(),
            'plan_id' => $this->integer('plan_id'),
            'name' => $this->string('name')->toString(),
            'email' => $this->string('email')->toString(),
            'password' => $this->string('password')->toString(),
        ];
    }
}
