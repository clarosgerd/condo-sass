<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta y edición de una administradora (C1). La autorización la hace la ruta (`can:`).
 */
final class OrganizationRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'plan' => ['nullable', 'string', 'max:60'],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array{name: string, country: string, plan?: string|null, contact_email?: string|null}
     */
    public function organizationData(): array
    {
        /** @var array{name: string, country: string, plan?: string|null, contact_email?: string|null} */
        return $this->validated();
    }
}
