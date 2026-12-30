<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Community\Actions\DescribeMessageData;
use App\Modules\Community\Actions\ListMessageTemplates;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;

/**
 * TW2 (TAR-14): compartir una tarea pública por WhatsApp. Se ofrecen los mensajes de «Arreglos» del
 * condominio, se propone el que va con el estado y el enlace lleva a «Lo que se está atendiendo»,
 * con la tarea resaltada. Como un mensaje del WA1, va a un grupo: nada de quién avisó ni de quién la
 * tiene.
 */
final class TaskShare
{
    public const string TOPIC = 'Arreglos';

    /** El dato de los mensajes de «Arreglos» que se completa con la tarea. */
    public const string SUBJECT = 'equipo o lugar';

    public function __construct(
        private readonly ListMessageTemplates $templates,
        private readonly DescribeMessageData $data,
    ) {}

    /**
     * @return array{url: string, templates: list<array{id: int, key: string|null, topic: string, title: string, body: string}>, suggested: int|null, known: array<string, string>}
     */
    public function of(Task $task): array
    {
        $templates = $this->templates->handle(self::TOPIC);
        $title = mb_strtolower(self::suggestedTitle($task->status));
        $suggested = array_values(array_filter($templates, fn (array $template): bool => mb_strtolower($template['title']) === $title));

        return [
            'url' => route('condominium.requests.index', ['tarea' => $task->id]),
            'templates' => $templates,
            'suggested' => $suggested[0]['id'] ?? $templates[0]['id'] ?? null,
            'known' => [...$this->data->handle(), self::SUBJECT => $task->title],
        ];
    }

    /** El título del mensaje de arranque que corresponde a cada estado. */
    public static function suggestedTitle(TaskStatus $status): string
    {
        return match ($status) {
            TaskStatus::New => 'Fuera de servicio',
            TaskStatus::InProgress, TaskStatus::InReview => 'Avance',
            TaskStatus::Done => 'Solucionado',
        };
    }
}
