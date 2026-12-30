<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Account;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SP5: los medidores de una cuenta de servicio (una fila por vivienda).
 */
final class UtilityMetersRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())->whereNotNull('service_type')],
            'meters' => ['required', 'array', 'max:2000'],
            'meters.*.unit_id' => ['required', 'integer', 'distinct'],
            'meters.*.utility_provider_id' => ['nullable', 'integer'],
            'meters.*.supply_number' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['account_id' => __('cuenta'), 'meters.*.supply_number' => __('número de suministro')];
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->integer('account_id'));
    }

    /**
     * @return list<array{unit_id: int, utility_provider_id: int|null, supply_number: string|null}>
     */
    public function meters(): array
    {
        /** @var list<array{unit_id: int|string, utility_provider_id?: int|string|null, supply_number?: string|null}> $meters */
        $meters = $this->validated('meters');

        return array_map(fn (array $meter): array => [
            'unit_id' => (int) $meter['unit_id'],
            'utility_provider_id' => isset($meter['utility_provider_id']) && $meter['utility_provider_id'] !== '' ? (int) $meter['utility_provider_id'] : null,
            'supply_number' => $meter['supply_number'] ?? null,
        ], $meters);
    }
}
