<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RD1 (ACC-17): un punto de control. La autorización la hace la ruta.
 */
final class RoundCheckpointRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active', true)]);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'hint' => ['nullable', 'string', 'max:160'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, hint?: string|null, is_active?: bool}
     */
    public function checkpointData(): array
    {
        /** @var array{name: string, hint?: string|null, is_active?: bool} */
        return $this->validated();
    }
}
