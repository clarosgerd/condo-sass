<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\StaffPosition;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PE1: una asignación a un condominio. Al editar, el condominio no cambia. */
final class StaffAssignmentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'condominium_id' => [$this->isMethod('post') ? 'required' : 'exclude', 'integer'],
            'position' => ['required', Rule::enum(StaffPosition::class)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:2100-12-31'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['condominium_id' => __('condominio'), 'position' => __('puesto'), 'starts_on' => __('desde'), 'ends_on' => __('hasta'), 'notes' => __('notas')];
    }

    /** @return array{condominium_id?: int, position: StaffPosition, starts_on: CarbonImmutable, ends_on: ?CarbonImmutable, notes: ?string} */
    public function assignmentData(): array
    {
        $ends = (string) $this->input('ends_on');
        $notes = trim((string) $this->input('notes'));
        $data = [
            'position' => StaffPosition::from((string) $this->input('position')),
            'starts_on' => CarbonImmutable::parse((string) $this->input('starts_on')),
            'ends_on' => $ends === '' ? null : CarbonImmutable::parse($ends),
            'notes' => $notes === '' ? null : $notes,
        ];

        return $this->isMethod('post') ? ['condominium_id' => $this->integer('condominium_id'), ...$data] : $data;
    }
}
