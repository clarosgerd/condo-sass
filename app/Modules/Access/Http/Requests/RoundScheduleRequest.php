<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RD1 (ACC-17): una ronda con horario. Si termina antes de empezar, cruza la medianoche. La
 * autorización la hace la ruta.
 */
final class RoundScheduleRequest extends FormRequest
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
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'every_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'checkpoint_ids' => ['required', 'array', 'min:1'],
            'checkpoint_ids.*' => ['integer'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_at.different' => __('La ronda tiene que terminar a otra hora.'),
            'days.required' => __('Elegí al menos un día.'),
            'checkpoint_ids.required' => __('Elegí al menos un punto.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['starts_at' => __('desde'), 'ends_at' => __('hasta'), 'every_minutes' => __('cada cuántos minutos')];
    }

    /**
     * @return array{name: string, starts_at: string, ends_at: string, every_minutes: int, days: list<int>, checkpoint_ids: list<int>, is_active?: bool}
     */
    public function scheduleData(): array
    {
        $data = $this->validated();

        return [
            'name' => (string) $data['name'],
            'starts_at' => (string) $data['starts_at'],
            'ends_at' => (string) $data['ends_at'],
            'every_minutes' => (int) $data['every_minutes'],
            'days' => array_values(array_map('intval', (array) $data['days'])),
            'checkpoint_ids' => array_values(array_map('intval', (array) $data['checkpoint_ids'])),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
