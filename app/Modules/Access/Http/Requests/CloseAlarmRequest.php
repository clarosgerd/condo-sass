<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * AL1 (ACC-18): cerrar una alarma con lo que pasó.
 */
final class CloseAlarmRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['resolution' => ['required', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['resolution' => __('qué pasó')];
    }

    public function resolution(): string
    {
        return trim((string) $this->validated('resolution'));
    }
}
