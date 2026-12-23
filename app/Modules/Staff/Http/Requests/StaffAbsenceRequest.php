<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\StaffAbsenceKind;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PE2: una ausencia. Desde el condominio llega también la persona (staff_member_id) y, si ya se sabe,
 * quién la cubre.
 */
final class StaffAbsenceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fromCondominium = $this->routeIs('condominium.*');

        return [
            'staff_member_id' => [$fromCondominium ? 'required' : 'exclude', 'integer'],
            'replacement_id' => [$fromCondominium ? 'nullable' : 'exclude', 'integer'],
            'kind' => ['required', Rule::enum(StaffAbsenceKind::class)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:2100-12-31'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['staff_member_id' => __('persona'), 'replacement_id' => __('reemplazo'), 'kind' => __('motivo'), 'starts_on' => __('desde'), 'ends_on' => __('hasta'), 'notes' => __('notas')];
    }

    /** @return array{kind: StaffAbsenceKind, starts_on: CarbonImmutable, ends_on: CarbonImmutable, notes: ?string} */
    public function absenceData(): array
    {
        $notes = trim((string) $this->input('notes'));

        return [
            'kind' => StaffAbsenceKind::from((string) $this->input('kind')),
            'starts_on' => CarbonImmutable::parse((string) $this->input('starts_on')),
            'ends_on' => CarbonImmutable::parse((string) $this->input('ends_on')),
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    public function replacementId(): ?int
    {
        return $this->filled('replacement_id') ? $this->integer('replacement_id') : null;
    }
}
