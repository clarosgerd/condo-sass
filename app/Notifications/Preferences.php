<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;

/**
 * J2: las preferencias de aviso de una persona. Sin fila, correo y push están prendidos.
 */
final class Preferences
{
    /**
     * @return array<string, array{mail: bool, push: bool}> por tipo
     */
    public static function of(User $user): array
    {
        $saved = NotificationPreference::query()->where('user_id', $user->id)->get()->keyBy(fn (NotificationPreference $row) => $row->type->value);

        $all = [];
        foreach (NotificationType::cases() as $type) {
            $row = $saved->get($type->value);
            $all[$type->value] = ['mail' => $row->mail ?? true, 'push' => $row->push ?? true];
        }

        return $all;
    }

    public static function wants(User $user, NotificationType $type, string $channel): bool
    {
        $row = NotificationPreference::query()->where('user_id', $user->id)->where('type', $type->value)->first();

        return $row === null || ($channel === 'push' ? $row->push : $row->mail);
    }

    /**
     * @param  array<string, array{mail: bool, push: bool}>  $preferences  por tipo; los que faltan no cambian
     */
    public static function save(User $user, array $preferences): void
    {
        foreach (NotificationType::cases() as $type) {
            if (! isset($preferences[$type->value])) {
                continue;
            }

            NotificationPreference::query()->updateOrCreate(
                ['user_id' => $user->id, 'type' => $type->value],
                ['mail' => $preferences[$type->value]['mail'], 'push' => $preferences[$type->value]['push']],
            );
        }
    }
}
