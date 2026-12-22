<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Resources;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * T4: una tarea, para quien trabaja en ella. Las solicitudes unidas van sin decir quién las envió.
 *
 * @mixin Task
 */
final class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->toDateString();

        return [
            'id' => $this->id,
            'number' => $this->label(),
            'title' => $this->title,
            'description' => $this->description,
            'notes' => $this->notes,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'priority' => ['value' => $this->priority->value, 'label' => $this->priority->label()],
            'category' => $this->category?->name,
            'location' => $this->location?->name,
            'assignee' => $this->assignee?->name,
            'due_date' => $this->due_date?->toDateString(),
            'overdue' => $this->isOverdue($today),
            'due_soon' => $this->isDueSoon($today),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            /** Los estados que puede poner quien pregunta. */
            'statuses' => array_map(fn (TaskStatus $status): array => ['value' => $status->value, 'label' => $status->label()], $this->allowedStatuses()),
            'can_attach' => Gate::allows('attach', $this->resource),
            'attachments' => AttachmentResource::collection($this->attachments),
            'comments' => $this->comments->map(fn (TaskComment $comment): array => [
                'id' => $comment->id,
                'body' => $comment->body,
                'user' => $comment->user?->name,
                'created_at' => $comment->created_at?->toIso8601String(),
            ])->values()->all(),
            'requests' => $this->requests->map(fn (ResidentRequest $own): array => [
                'id' => $own->id,
                'title' => $own->title,
                'description' => $own->description,
                'created_at' => $own->created_at?->toIso8601String(),
                'attachments' => AttachmentResource::collection($own->attachments),
            ])->values()->all(),
        ];
    }

    /**
     * @return list<TaskStatus>
     */
    private function allowedStatuses(): array
    {
        return match (true) {
            ! Gate::allows('changeStatus', $this->resource) => [],
            Gate::allows('update', $this->resource) => TaskStatus::cases(),
            default => TaskStatus::forWorker(),
        };
    }
}
