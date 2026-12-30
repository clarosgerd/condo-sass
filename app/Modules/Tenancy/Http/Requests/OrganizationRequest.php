<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Support\UsageRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Alta y edición de una administradora (C1). La autorización la hace la ruta (`can:`).
 */
final class OrganizationRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Exists>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            // PL2/SP1: vacío toma el porcentaje del plan; si no, de 1 % a 3 %.
            'usage_rate' => ['nullable', 'regex:'.UsageRate::INPUT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['usage_rate.regex' => __('Un porcentaje de 1 a 3, como 3 o 2,5.')];
    }

    /**
     * @return array{name: string, country: string, plan_id?: int|null, contact_email?: string|null, usage_rate?: int|null}
     */
    public function organizationData(): array
    {
        /** @var array{name: string, country: string, plan_id?: int|string|null, contact_email?: string|null, usage_rate?: string|null} $data */
        $data = $this->validated();
        $data['plan_id'] = isset($data['plan_id']) ? (int) $data['plan_id'] : null;

        if (array_key_exists('usage_rate', $data)) {
            $data['usage_rate'] = $data['usage_rate'] === null || $data['usage_rate'] === '' ? null : UsageRate::fromInput($data['usage_rate']);
        }

        return $data;
    }
}
