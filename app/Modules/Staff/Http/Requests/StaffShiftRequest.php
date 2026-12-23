<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** PE2: un turno tipo: días ISO, horario (puede cruzar la medianoche) y tolerancia de llegada. */
final class StaffShiftRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'tolerance_minutes' => ['required', 'integer', 'between:0,120'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['days' => __('días'), 'starts_at' => __('entrada'), 'ends_at' => __('salida'), 'tolerance_minutes' => __('tolerancia')];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'days.required' => __('Elegí al menos un día.'),
            'days.min' => __('Elegí al menos un día.'),
            'ends_at.different' => __('La salida tiene que ser a otra hora que la entrada.'),
        ];
    }

    /** @return array{days: list<int>, starts_at: string, ends_at: string, tolerance_minutes: int} */
    public function shiftData(): array
    {
        $days = $this->input('days');

        return [
            'days' => array_values(array_map('intval', is_array($days) ? $days : [])),
            'starts_at' => (string) $this->input('starts_at'),
            'ends_at' => (string) $this->input('ends_at'),
            'tolerance_minutes' => $this->integer('tolerance_minutes'),
        ];
    }
}
