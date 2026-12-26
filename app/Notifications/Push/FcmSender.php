<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * J2: Firebase Cloud Messaging, API HTTP v1, con la cuenta de servicio del proyecto (sin SDK). El
 * token de acceso de Google se pide firmando un JWT con la clave de la cuenta y se guarda en caché
 * hasta poco antes de vencer.
 */
final class FcmSender implements PushSender
{
    private const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $credentials
     */
    public function __construct(private readonly array $credentials) {}

    /**
     * Las credenciales de un archivo de cuenta de servicio, o null si falta o no sirve.
     *
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    public static function credentials(?string $path): ?array
    {
        if ($path === null || $path === '' || ! is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json)) {
            return null;
        }

        foreach (['project_id', 'client_email', 'private_key'] as $key) {
            if (! isset($json[$key]) || ! is_string($json[$key]) || $json[$key] === '') {
                return null;
            }
        }

        return [
            'project_id' => $json['project_id'],
            'client_email' => $json['client_email'],
            'private_key' => $json['private_key'],
            'token_uri' => isset($json['token_uri']) && is_string($json['token_uri']) ? $json['token_uri'] : 'https://oauth2.googleapis.com/token',
        ];
    }

    public function enabled(): bool
    {
        return true;
    }

    public function send(string $token, PushMessage $message): PushResult
    {
        $payload = [
            'token' => $token,
            'notification' => ['title' => $message->title, 'body' => $message->body],
        ];
        $data = array_filter(
            ['link' => $message->link, 'url' => $message->url, 'tag' => $message->collapseKey],
            fn (?string $value) => $value !== null,
        );

        // Vacío no se manda: PHP lo escribiría como lista y FCM rechaza el mensaje.
        if ($data !== []) {
            $payload['data'] = $data;
        }

        if ($message->collapseKey !== null) {
            $payload['android'] = ['collapse_key' => $message->collapseKey];
            $payload['apns'] = ['headers' => ['apns-collapse-id' => mb_substr($message->collapseKey, 0, 64)]];
            $payload['webpush'] = ['headers' => ['Topic' => mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '-', $message->collapseKey) ?? 'aviso', 0, 32)]];
        }

        // AL1: la alarma despierta al teléfono en reposo.
        if ($message->urgent) {
            $payload['android'] = [...($payload['android'] ?? []), 'priority' => 'HIGH'];
            $payload['apns'] = ['headers' => [...($payload['apns']['headers'] ?? []), 'apns-priority' => '10']];
            $payload['webpush'] = ['headers' => [...($payload['webpush']['headers'] ?? []), 'Urgency' => 'high']];
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(10)
            ->post('https://fcm.googleapis.com/v1/projects/'.$this->credentials['project_id'].'/messages:send', ['message' => $payload]);

        if ($response->successful()) {
            return PushResult::Sent;
        }

        if ($response->status() === 429 || $response->serverError()) {
            return PushResult::Retry;
        }

        $error = $response->json('error');
        $codes = collect(is_array($error) && is_array($error['details'] ?? null) ? $error['details'] : [])
            ->map(fn ($detail) => is_array($detail) ? ($detail['errorCode'] ?? null) : null);

        if ($response->status() === 404 || $codes->contains('UNREGISTERED')
            || ($codes->contains('INVALID_ARGUMENT') && str_contains((string) $response->json('error.message'), 'registration token'))) {
            return PushResult::InvalidToken;
        }

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());
        }

        Log::warning('FCM no entregó un push.', ['status' => $response->status(), 'error' => $response->json('error.message')]);

        return PushResult::Failed;
    }

    private function accessToken(): string
    {
        $token = Cache::remember($this->cacheKey(), now()->addMinutes(50), function (): string {
            $now = time();
            $segments = [
                self::base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                self::base64url((string) json_encode([
                    'iss' => $this->credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => $this->credentials['token_uri'],
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];

            if (! openssl_sign(implode('.', $segments), $signature, $this->credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('No se pudo firmar el pedido de acceso a FCM: revisá la clave de la cuenta de servicio.');
            }

            $response = Http::asForm()->timeout(10)->post($this->credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', $segments).'.'.self::base64url($signature),
            ]);

            $access = $response->json('access_token');

            if (! $response->successful() || ! is_string($access)) {
                throw new RuntimeException('Google no dio acceso a FCM (HTTP '.$response->status().').');
            }

            return $access;
        });

        return $token;
    }

    private function cacheKey(): string
    {
        return 'fcm.access-token.'.md5($this->credentials['client_email']);
    }

    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
