<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\AlarmType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * AL1 (ACC-18): activar la alarma, desde la web o la app. La vivienda la revisa RaiseAlarm.
 */
final class RaiseAlarmRequest extends FormRequest
{
    public const int NOTE_MAX = 200;

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        if (is_string($note)) {
            $this->merge(['note' => trim($note) === '' ? null : trim($note)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(AlarmType::class)],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
            'unit_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => __('tipo'), 'note' => __('nota'), 'unit_id' => __('vivienda')];
    }

    /**
     * @return array{type: AlarmType, note: string|null, unit_id: int|null, client_uuid: string|null}
     */
    public function alarmData(): array
    {
        $note = $this->validated('note');
        $uuid = $this->validated('client_uuid');

        return [
            'type' => AlarmType::from((string) $this->validated('type')),
            'note' => is_string($note) ? $note : null,
            'unit_id' => $this->filled('unit_id') ? $this->integer('unit_id') : null,
            'client_uuid' => is_string($uuid) ? mb_strtolower($uuid) : null,
        ];
    }
}
