<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Support\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * RC1 (TAR-12): los datos de una tarea recurrente. Lo que se copia a cada tarea se valida como en
 * TaskRequest; que la regla tenga sus días lo controla SaveRecurringTask.
 */
final class RecurringTaskRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->string('title')),
            'description' => trim((string) $this->string('description')) ?: null,
            'notes' => trim((string) $this->string('notes')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'category_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['boolean'],
            // TV1 (TAR-13): quién más la ve si es privada.
            'staff_ids' => ['array'],
            'staff_ids.*' => ['integer'],
            'unit_ids' => ['array'],
            'unit_ids.*' => ['integer'],
            'frequency' => ['required', Rule::enum(RecurrenceFrequency::class)],
            // Diaria: solo de lunes a viernes.
            'workdays' => ['boolean'],
            'interval' => ['required', 'integer', 'between:1,'.Recurrence::MAX_INTERVAL],
            'weekdays' => ['array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'month_day' => ['nullable', 'integer', 'between:1,31'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'lead_days' => ['required', 'integer', 'between:0,'.RecurringTask::MAX_LEAD_DAYS],
        ];
    }

    /**
     * @return array{title: string, description: string|null, priority: TaskPriority, category_id: int, location_id: int|null, assignee_id: int|null, notes: string|null, is_public: bool, frequency: RecurrenceFrequency, interval: int, weekdays: list<int>, month_day: int|null, starts_on: CarbonImmutable, ends_on: CarbonImmutable|null, lead_days: int, staff_ids: list<int>, unit_ids: list<int>}
     */
    public function recurringData(): array
    {
        $frequency = RecurrenceFrequency::from($this->string('frequency')->toString());

        return [
            'title' => $this->string('title')->toString(),
            'description' => $this->input('description'),
            'priority' => TaskPriority::from($this->string('priority')->toString()),
            'category_id' => $this->integer('category_id'),
            'location_id' => $this->integer('location_id') ?: null,
            'assignee_id' => $this->integer('assignee_id') ?: null,
            'notes' => $this->input('notes'),
            'is_public' => $this->boolean('is_public'),
            'frequency' => $frequency,
            'interval' => $this->integer('interval', 1),
            'weekdays' => $frequency === RecurrenceFrequency::Daily
                ? ($this->boolean('workdays') ? Recurrence::WORKDAYS : [])
                : array_values(array_map(fn (mixed $day): int => is_numeric($day) ? (int) $day : 0, $this->array('weekdays'))),
            'month_day' => $this->filled('month_day') ? $this->integer('month_day') : null,
            'starts_on' => CarbonImmutable::parse($this->string('starts_on')->toString()),
            'ends_on' => $this->filled('ends_on') ? CarbonImmutable::parse($this->string('ends_on')->toString()) : null,
            'lead_days' => $this->integer('lead_days'),
            'staff_ids' => self::ids($this->array('staff_ids')),
            'unit_ids' => self::ids($this->array('unit_ids')),
        ];
    }

    /**
     * @param  array<mixed>  $values
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        return array_values(array_unique(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $values)));
    }
}
