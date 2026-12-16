<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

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
        ];
    }

    /**
     * @return array{name: string, country: string, plan_id?: int|null, contact_email?: string|null}
     */
    public function organizationData(): array
    {
        /** @var array{name: string, country: string, plan_id?: int|string|null, contact_email?: string|null} $data */
        $data = $this->validated();
        $data['plan_id'] = isset($data['plan_id']) ? (int) $data['plan_id'] : null;

        return $data;
    }
}
