<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\PushSender;

/**
 * J2: lo que muestran la pantalla de ajustes y la API: cada tipo con su descripción y lo elegido, y si
 * el push puede llegar (FCM configurado y al menos un dispositivo registrado).
 */
final class PreferencesView
{
    /**
     * @return array{types: list<array{type: string, label: string, description: string, mail: bool, push: bool, has_push: bool}>, push_enabled: bool, has_devices: bool}
     */
    public static function of(User $user): array
    {
        $chosen = Preferences::of($user);

        return [
            'types' => array_map(fn (NotificationType $type): array => [
                'type' => $type->value,
                'label' => $type->label(),
                'description' => $type->description(),
                'mail' => $chosen[$type->value]['mail'],
                'push' => $chosen[$type->value]['push'],
                'has_push' => $type->hasPush(),
            ], NotificationType::cases()),
            'push_enabled' => app(PushSender::class)->enabled(),
            'has_devices' => $user->deviceTokens()->exists(),
        ];
    }
}
