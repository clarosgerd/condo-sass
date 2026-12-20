<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * R2: el estado nuevo. Quien la tiene asignada solo puede poner los de TaskStatus::forWorker().
 */
final class TaskStatusRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $task = $this->route('task');
        $manages = $task instanceof Task && ($this->user()?->can('update', $task) ?? false);

        return ['status' => ['required', Rule::enum(TaskStatus::class)->only($manages ? TaskStatus::cases() : TaskStatus::forWorker())]];
    }

    public function status(): TaskStatus
    {
        return TaskStatus::from($this->string('status')->toString());
    }
}
