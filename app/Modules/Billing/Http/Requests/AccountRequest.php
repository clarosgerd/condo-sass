<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Models\Account;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de una cuenta (E1). El código es único en el condominio, en mayúsculas, sin
 * espacios. En una cuenta de sistema solo se validan el nombre y el día de vencimiento (UpdateAccount
 * ignora el resto).
 */
final class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
        ]);

        // SP5: vacío es "no es un servicio"; si no viene, editar la cuenta no lo cambia.
        if ($this->has('service_type')) {
            $this->merge(['service_type' => $this->input('service_type') ?: null]);
        }

        // SP2: la pantalla ya no manda la marca de cuota ordinaria (el cobro de la plataforma toma lo
        // recaudado); si no viene, editar una cuenta no la cambia.
        if ($this->has('is_ordinary')) {
            $this->merge(['is_ordinary' => $this->boolean('is_ordinary')]);
        }
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $account = $this->route('account');
        $account = $account instanceof Account ? $account : null;

        if ($account?->is_system) {
            return ['name' => ['required', 'string', 'max:100'], 'due_day' => ['sometimes', 'required', 'integer', 'between:1,31'], 'is_ordinary' => ['boolean']];
        }

        return [
            'code' => [
                'required', 'string', 'min:2', 'max:10', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('accounts', 'code')
                    ->where('condominium_id', app(TenantContext::class)->idOrFail())
                    ->ignore($account?->id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'is_active' => ['boolean'],
            'is_ordinary' => ['boolean'],
            'due_day' => ['sometimes', 'required', 'integer', 'between:1,31'],
            // SP5: el servicio que cobra (solo una cuenta de ingreso).
            'service_type' => ['nullable', Rule::enum(ServiceType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['due_day' => __('día de vencimiento')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => __('Ya hay una cuenta con ese código en este condominio.'),
            'code.regex' => __('El código lleva solo letras, números, guion o guion bajo, sin espacios.'),
        ];
    }

    /**
     * @return array{code: string, name: string, type: string, is_active?: bool, due_day?: int, is_ordinary?: bool, service_type?: string|null}
     */
    public function accountData(): array
    {
        /** @var array{code: string, name: string, type: string, is_active?: bool, due_day?: int, is_ordinary?: bool, service_type?: string|null} */
        return $this->validated();
    }
}
