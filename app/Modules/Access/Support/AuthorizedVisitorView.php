<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\AuthorizedVisitor;

/**
 * P1: una visita frecuente como la muestran y editan las dos pantallas (residente y administración).
 */
final class AuthorizedVisitorView
{
    /**
     * @return array{id: int, type: string, type_label: string, name: string, document: string, plate: string|null, unit: string|null, days: list<int>, starts_at: string|null, ends_at: string|null, schedule: string, is_active: bool}
     */
    public static function row(AuthorizedVisitor $visitor, ?string $unit): array
    {
        return [
            'id' => $visitor->id,
            'type' => $visitor->type->value,
            'type_label' => $visitor->type->label(),
            'name' => $visitor->name,
            'document' => $visitor->document,
            'plate' => $visitor->plate,
            'unit' => $unit,
            'days' => $visitor->days,
            'starts_at' => $visitor->startTime(),
            'ends_at' => $visitor->endTime(),
            'schedule' => $visitor->scheduleLabel(),
            'is_active' => $visitor->is_active,
        ];
    }
}
