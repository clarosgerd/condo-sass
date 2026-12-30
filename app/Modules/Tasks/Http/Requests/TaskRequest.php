<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use App\Modules\Tasks\Enums\TaskPriority;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * R2: los datos de una tarea. Que la categoría, la ubicación y el responsable sirvan lo controla
 * SaveTask. La fecha puede ser pasada: a veces se carga algo que ya venció.
 */
final class TaskRequest extends FormRequest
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
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['boolean'],
            // TV1 (TAR-13): quién más la ve si es privada.
            'staff_ids' => ['array'],
            'staff_ids.*' => ['integer'],
            'unit_ids' => ['array'],
            'unit_ids.*' => ['integer'],
            // T2: la solicitud que se convierte; solo al crear.
            'request_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('título'),
            'description' => __('descripción'),
            'priority' => __('prioridad'),
            'category_id' => __('categoría'),
            'location_id' => __('ubicación'),
            'assignee_id' => __('responsable'),
            'due_date' => __('fecha'),
            'notes' => __('observaciones'),
        ];
    }

    /**
     * @return array{title: string, description: string|null, priority: TaskPriority, category_id: int, location_id: int|null, assignee_id: int|null, due_date: CarbonImmutable|null, notes: string|null, is_public: bool, staff_ids: list<int>, unit_ids: list<int>}
     */
    public function taskData(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'description' => $this->input('description'),
            'priority' => TaskPriority::from($this->string('priority')->toString()),
            'category_id' => $this->integer('category_id'),
            'location_id' => $this->integer('location_id') ?: null,
            'assignee_id' => $this->integer('assignee_id') ?: null,
            'due_date' => $this->filled('due_date') ? CarbonImmutable::parse($this->string('due_date')->toString()) : null,
            'notes' => $this->input('notes'),
            'is_public' => $this->boolean('is_public'),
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
