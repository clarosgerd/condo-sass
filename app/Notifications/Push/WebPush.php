<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * Push web: lo que el navegador necesita para registrarse en Firebase. Son datos públicos (viajan a la
 * página); la clave privada es la de FCM_CREDENTIALS. El proyecto sale de ahí, para que el navegador
 * no se registre en un proyecto distinto al que manda los avisos.
 */
final class WebPush
{
    /**
     * @return array{apiKey: string, appId: string, messagingSenderId: string, projectId: string, vapidKey: string}|null null si falta configurar algo
     */
    public static function config(): ?array
    {
        $path = config('services.fcm.credentials');
        $credentials = FcmSender::credentials(is_string($path) ? $path : null);
        $web = [];

        foreach (['apiKey' => 'api_key', 'appId' => 'app_id', 'messagingSenderId' => 'sender_id', 'vapidKey' => 'vapid_key'] as $name => $key) {
            $value = config('services.fcm.web.'.$key);
            $web[$name] = is_scalar($value) ? (string) $value : '';
        }

        if ($credentials === null || in_array('', $web, true)) {
            return null;
        }

        return [
            'apiKey' => $web['apiKey'],
            'appId' => $web['appId'],
            'messagingSenderId' => $web['messagingSenderId'],
            'projectId' => $credentials['project_id'],
            'vapidKey' => $web['vapidKey'],
        ];
    }
}
