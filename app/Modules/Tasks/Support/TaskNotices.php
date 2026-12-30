<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Tasks\Enums\RequestStatus;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tasks\Notifications\TaskNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * @internal T3 (TAR-11): a quién se le avisa y con qué palabras. Nadie recibe aviso de lo que hizo él
 * mismo, ni quien ya dejó el condominio o el puesto. El aviso de una solicitud nunca dice quién la
 * envió.
 */
final class TaskNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListMembersWithPermission $members,
    ) {}

    /** A quien le asignaron la tarea. */
    public function assigned(Task $task, ?int $actorId): void
    {
        $this->send($this->assignee($task), $actorId, __('te asignaron una tarea'), [
            $this->name($task),
            $task->due_date === null ? null : __('Para el :date.', ['date' => $task->due_date->format('d/m/Y')]),
        ], __('Ver la tarea'), route('condominium.tasks.show', $task));
    }

    /** A la administración: la terminaron y falta revisarla. */
    public function inReview(Task $task, ?int $actorId): void
    {
        $this->send($this->managers(), $actorId, __('una tarea espera tu revisión'), [
            $this->name($task),
            __('Revisala para finalizarla.'),
        ], __('Ver la tarea'), route('condominium.tasks.show', $task));
    }

    /** A la administración, a quien tiene la tarea y al personal sumado a ella (TV1). */
    public function commented(Task $task, TaskComment $comment): void
    {
        $this->send($this->managers()->merge($this->assignee($task))->merge($this->staff($task)), $comment->user_id, __('comentario en la tarea :number', ['number' => $task->label()]), [
            $task->title,
            __(':name: «:body»', [
                'name' => User::query()->find($comment->user_id)->name ?? __('Alguien'),
                'body' => mb_strimwidth($comment->body, 0, 300, '…'),
            ]),
        ], __('Ver la tarea'), route('condominium.tasks.show', $task));
    }

    /**
     * Las que vencen o vencieron: a quien las tiene o, sin responsable, a la administración. Un aviso
     * por persona, con todas las suyas.
     *
     * @param  Collection<int, Task>  $tasks
     */
    public function due(Collection $tasks, string $today): void
    {
        $byUser = [];

        foreach ($tasks as $task) {
            $assignee = $this->assignee($task);

            foreach ($assignee->isEmpty() ? $this->managers() : $assignee as $user) {
                $byUser[$user->id] ??= ['user' => $user, 'lines' => [], 'task' => $task];
                $byUser[$user->id]['lines'][] = __($task->isOverdue($today) ? ':task Venció el :date.' : ':task Vence el :date.', [
                    'task' => $this->name($task), 'date' => $task->due_date?->format('d/m/Y'),
                ]);
            }
        }

        foreach ($byUser as ['user' => $user, 'lines' => $lines, 'task' => $task]) {
            $one = count($lines) === 1;
            $this->send(collect([$user]), null, $one ? __('una tarea por vencer') : __(':count tareas por vencer', ['count' => count($lines)]), $lines,
                $one ? __('Ver la tarea') : __('Ver las tareas'),
                $one ? route('condominium.tasks.show', $task) : route('condominium.tasks.board'));
        }
    }

    /** A la administración: llegó una solicitud. */
    public function requestSent(ResidentRequest $request): void
    {
        $this->send($this->managers(), $request->user_id, __('solicitud nueva'), [
            __('«:title»', ['title' => $request->title]),
            $request->category === null ? null : __('Categoría: :name.', ['name' => $request->category->name]),
        ], __('Ver la solicitud'), route('condominium.tasks.requests.show', $request));
    }

    /** A quien la envió: la aceptaron, se resolvió, o la cerraron con un motivo. */
    public function requestAnswered(ResidentRequest $request, ?int $actorId): void
    {
        $requester = $request->user_id === null ? collect() : $this->members->handle(Permission::TasksRequest)->whereKey($request->user_id)->get()->toBase();
        [$title, $line] = match (true) {
            $request->archive_reason !== null => [__('respuesta a tu solicitud'), __('Motivo: :reason', ['reason' => $request->archive_reason])],
            $request->status() === RequestStatus::Resolved => [__('se resolvió tu solicitud'), __('La administración dio el trabajo por terminado.')],
            default => [__('aceptaron tu solicitud'), __('Te avisamos cuando se resuelva.')],
        };

        $this->send($requester, $actorId, $title, [__('«:title»', ['title' => $request->title]), $line], __('Ver la solicitud'), route('condominium.requests.show', $request));
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<int, mixed>  $lines
     */
    private function send(Collection $recipients, ?int $actorId, string $title, array $lines, string $action, string $url): void
    {
        $recipients = $recipients->unique('id')->reject(fn (User $user): bool => $user->id === $actorId);

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TaskNotice($this->condominium->handle()['name'], $title, array_values(array_filter($lines, is_string(...))), $action, $url));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function managers(): Collection
    {
        return $this->members->handle(Permission::TasksManage)->get()->toBase();
    }

    /**
     * @return Collection<int, User>
     */
    private function assignee(Task $task): Collection
    {
        return $task->assignee_id === null ? collect() : $this->members->handle(Permission::TasksWork)->whereKey($task->assignee_id)->get()->toBase();
    }

    /**
     * TV1: el personal sumado a una tarea privada que sigue haciendo tareas.
     *
     * @return Collection<int, User>
     */
    private function staff(Task $task): Collection
    {
        $ids = $task->is_public ? [] : TaskViewers::of($task)['staff'];

        return $ids === [] ? collect() : $this->members->handle(Permission::TasksWork)->whereIn('users.id', $ids)->get()->toBase();
    }

    private function name(Task $task): string
    {
        return __('Tarea :number: :title.', ['number' => $task->label(), 'title' => rtrim($task->title, '.')]);
    }
}
