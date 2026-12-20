<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Enums;

/**
 * R2 (TAR-01): en qué está una tarea. Archivarla es aparte del estado.
 */
enum TaskStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::New => __('Nueva'),
            self::InProgress => __('En proceso'),
            self::InReview => __('En revisión'),
            self::Done => __('Finalizada'),
        };
    }

    /**
     * Los que puede poner quien la tiene asignada. Finalizarla es de la administración, después de
     * revisarla.
     *
     * @return list<self>
     */
    public static function forWorker(): array
    {
        return [self::InProgress, self::InReview];
    }
}
