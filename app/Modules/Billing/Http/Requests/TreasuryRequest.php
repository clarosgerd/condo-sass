<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * CJ1: una caja (cuenta bancaria nueva o una que ya está): nombre, si está activa y el saldo inicial
 * con su fecha. Sin fecha, sin saldo inicial. El saldo puede ser negativo (un sobregiro).
 */
final class TreasuryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Sin nombre en el pedido, el nombre no cambia (la cuenta de cobro lleva el del banco).
        if ($this->has('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }

        $this->merge([
            'opening_balance' => str_replace(',', '.', trim((string) $this->input('opening_balance'))),
            'opening_on' => trim((string) $this->input('opening_on')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'opening_on' => ['nullable', 'date_format:Y-m-d'],
            'opening_balance' => ['nullable', 'required_with:opening_on', 'regex:/^-?\d{1,9}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('nombre'), 'opening_on' => __('fecha del saldo inicial'), 'opening_balance' => __('saldo inicial')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['opening_balance.regex' => __('Un monto como 1500 o 1500.50 (con un menos adelante si está en negativo).')];
    }

    /**
     * @return array{name?: string|null, is_active?: bool, opening_balance?: int, opening_on?: CarbonImmutable|null}
     */
    public function treasuryData(): array
    {
        $balance = $this->string('opening_balance')->toString();
        $negative = str_starts_with($balance, '-');
        $on = $this->input('opening_on');
        $data = [
            'opening_on' => is_string($on) ? (CarbonImmutable::createFromFormat('!Y-m-d', $on) ?: null) : null,
            'opening_balance' => $balance === '' ? 0 : ($negative ? -1 : 1) * Money::toMinor(ltrim($balance, '-')),
        ];

        if ($this->has('name')) {
            $data['name'] = $this->string('name')->toString();
        }

        if ($this->has('is_active')) {
            $data['is_active'] = $this->boolean('is_active');
        }

        return $data;
    }
}
