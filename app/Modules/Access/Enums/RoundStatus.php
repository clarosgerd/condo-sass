<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * RD1 (ACC-17): cómo quedó una ronda. En curso solo existe en pantalla, mientras no terminó.
 */
enum RoundStatus: string
{
    case Complete = 'complete';
    case Incomplete = 'incomplete';
    case Missed = 'missed';
    case InProgress = 'in_progress';

    public function label(): string
    {
        return match ($this) {
            self::Complete => __('Completa'),
            self::Incomplete => __('Incompleta'),
            self::Missed => __('No se hizo'),
            self::InProgress => __('En curso'),
        };
    }

    /** Por cuántos de cuántos puntos se pasó. */
    public static function of(int $done, int $expected): self
    {
        return match (true) {
            $done === 0 => self::Missed,
            $done >= $expected => self::Complete,
            default => self::Incomplete,
        };
    }
}
