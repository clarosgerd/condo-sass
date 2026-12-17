<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * G3: la cuenta bancaria del condominio: banco, número y titular; el resto es opcional.
 */
final class BankAccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn (mixed $value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value,
            $this->only(['bank_name', 'account_type', 'account_number', 'holder_name', 'holder_document', 'instructions']),
        ));
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_type' => ['nullable', 'string', 'max:50'],
            'account_number' => ['required', 'string', 'max:50'],
            'holder_name' => ['required', 'string', 'max:150'],
            'holder_document' => ['nullable', 'string', 'max:30'],
            'instructions' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'bank_name' => __('banco'),
            'account_type' => __('tipo de cuenta'),
            'account_number' => __('número de cuenta'),
            'holder_name' => __('titular'),
            'holder_document' => __('NIT o CI del titular'),
            'instructions' => __('indicaciones'),
        ];
    }

    /**
     * @return array{bank_name: string, account_type: string|null, account_number: string, holder_name: string, holder_document: string|null, instructions: string|null}
     */
    public function accountData(): array
    {
        return [
            'bank_name' => $this->string('bank_name')->toString(),
            'account_type' => $this->input('account_type'),
            'account_number' => $this->string('account_number')->toString(),
            'holder_name' => $this->string('holder_name')->toString(),
            'holder_document' => $this->input('holder_document'),
            'instructions' => $this->input('instructions'),
        ];
    }
}
