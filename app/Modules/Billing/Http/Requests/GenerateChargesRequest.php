<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Account;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F2: confirmar la generación de cargos de una cuenta (del condominio activo) para un mes (Y-m). Las
 * reglas de negocio (tarifa, cuenta activa, hasta qué mes) las controla GenerateCharges.
 */
final class GenerateChargesRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())],
            'period' => ['required', 'date_format:Y-m'],
        ];
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->integer('account_id'));
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('period')->toString().'-01');
    }
}
