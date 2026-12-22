<?php

declare(strict_types=1);

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Contracts\PaymentProvider;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Enums\RemoteState;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\CreatedQr;
use App\Modules\Payments\Support\RemoteStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Y1: el servicio SIP de MC4 (especificación SIP v1.2.7, la misma que usa eventos). Se reescribió con
 * el cliente HTTP de Laravel; no se copió la librería.
 *
 * - Token: `generarToken` con usuario, contraseña y `apikey`. Se guarda cifrado en caché por cuenta
 *   hasta que vence (claim `exp` del JWT, con un minuto de margen) y se renueva una vez ante un 401.
 * - El resto va con `apikeyServicio` y el token. Responde `codigo` "0000" y los datos en `objeto`.
 * - Nada de lo que se loguea o se lanza lleva credenciales ni el cuerpo de la respuesta.
 *
 * Credenciales de la cuenta: `username`, `password`, `apikey`, `apikey_service`, y `notice_user` y
 * `notice_password` para el aviso de pago.
 */
final class SipProvider implements PaymentProvider
{
    /** Las credenciales que necesita una cuenta SIP. */
    public const array CREDENTIALS = ['username', 'password', 'apikey', 'apikey_service', 'notice_user', 'notice_password'];

    /** Zona en la que SIP cuenta el día de vencimiento. */
    private const string TIMEZONE = 'America/La_Paz';

    public static function configured(): bool
    {
        return filled(config('payments.sip.auth_url')) && filled(config('payments.sip.api_url'));
    }

    public function create(PaymentAccount $account, PaymentIntent $intent): CreatedQr
    {
        $qr = $this->call($account, 'generaQr', [
            'alias' => $intent->reference,
            'callback' => route('payments.webhook', ProviderKey::Sip->value),
            'detalleGlosa' => mb_substr($intent->description, 0, 30),
            'monto' => round($intent->amount / 100, 2),
            'moneda' => $intent->currency,
            // SIP vence por día; si el cobro vence antes, se inhabilita al cerrarlo.
            'fechaVencimiento' => $intent->expires_at->setTimezone(self::TIMEZONE)->format('d/m/Y'),
            'tipoSolicitud' => 'API',
            'unicoUso' => 'true',
        ]);

        $image = is_string($qr['imagenQr'] ?? null) ? $qr['imagenQr'] : '';
        $id = $qr['idQr'] ?? null;

        if ($image === '' || ! is_scalar($id)) {
            throw $this->unavailable('generaQr', 'SIP respondió sin el QR.');
        }

        return new CreatedQr((string) $id, str_starts_with($image, 'data:') ? $image : 'data:image/png;base64,'.$image);
    }

    public function status(PaymentAccount $account, PaymentIntent $intent): RemoteStatus
    {
        $status = $this->call($account, 'estadoTransaccion', ['alias' => $intent->reference]);
        $state = is_string($status['estadoActual'] ?? null) ? mb_strtoupper($status['estadoActual']) : '';

        return match ($state) {
            'PAGADO' => RemoteStatus::paid(self::minorUnits($status['monto'] ?? null), self::paidAt($status['fechaProcesamiento'] ?? null)),
            'PENDIENTE' => RemoteStatus::unpaid(RemoteState::Pending),
            'EXPIRADO' => RemoteStatus::unpaid(RemoteState::Expired),
            'INHABILITADO' => RemoteStatus::unpaid(RemoteState::Cancelled),
            // ERROR o algo desconocido: no se da nada por hecho y se vuelve a consultar.
            default => throw $this->unavailable('estadoTransaccion', 'SIP informó un estado sin resolver: '.($state === '' ? '—' : $state).'.'),
        };
    }

    public function cancel(PaymentAccount $account, PaymentIntent $intent): void
    {
        $this->call($account, 'inhabilitarPago', ['alias' => $intent->reference]);
    }

    public function referenceFrom(array $body): ?string
    {
        $reference = $body['alias'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    public function authenticates(PaymentAccount $account, ?string $user, ?string $password): bool
    {
        $expectedUser = $account->credentials['notice_user'] ?? '';
        $expectedPassword = $account->credentials['notice_password'] ?? '';

        return $expectedUser !== '' && $expectedPassword !== ''
            && hash_equals($expectedUser, (string) $user)
            && hash_equals($expectedPassword, (string) $password);
    }

    public function acknowledgement(): array
    {
        return ['codigo' => '0000', 'mensaje' => 'Registro Exitoso'];
    }

    /**
     * Pide un token nuevo, sin usar el guardado. Sirve también para probar la conexión.
     *
     * @throws ProviderUnavailable
     */
    public function freshToken(PaymentAccount $account): string
    {
        $credentials = $account->credentials;
        $response = $this->send('generarToken', fn () => Http::baseUrl(self::base('auth_url'))
            ->timeout((int) config('payments.sip.timeout', 15))
            ->acceptJson()
            ->withHeaders(['apikey' => $credentials['apikey'] ?? ''])
            ->post('generarToken', ['username' => $credentials['username'] ?? '', 'password' => $credentials['password'] ?? '']));

        $token = $response->json('objeto.token');

        if (! $response->ok() || $response->json('codigo') !== 'OK' || ! is_string($token) || trim($token) === '') {
            throw $this->failed('generarToken', $response);
        }

        $token = trim($token);

        // Y2: al probar credenciales que todavía no se guardaron, el token no se guarda.
        if ($account->exists) {
            Cache::put(self::tokenKey($account), Crypt::encryptString($token), self::tokenTtl($token));
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed> el `objeto` de la respuesta
     */
    private function call(PaymentAccount $account, string $endpoint, array $payload): array
    {
        $response = $this->authenticated($account, $endpoint, $payload, $this->token($account));

        if ($response->status() === 401) {
            Log::warning('payments.sip', ['endpoint' => $endpoint, 'event' => 'token_renewed']);
            $response = $this->authenticated($account, $endpoint, $payload, $this->freshToken($account));
        }

        if (! $response->ok() || $response->json('codigo') !== '0000') {
            throw $this->failed($endpoint, $response);
        }

        $object = $response->json('objeto');

        return is_array($object) ? $object : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function authenticated(PaymentAccount $account, string $endpoint, array $payload, string $token): Response
    {
        return $this->send($endpoint, fn () => Http::baseUrl(self::base('api_url'))
            ->timeout((int) config('payments.sip.timeout', 15))
            ->acceptJson()
            ->withToken($token)
            ->withHeaders(['apikeyServicio' => $account->credentials['apikey_service'] ?? ''])
            ->post($endpoint, $payload));
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(string $endpoint, callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw $this->unavailable($endpoint, 'SIP no responde.');
        }
    }

    private function token(PaymentAccount $account): string
    {
        $cached = Cache::get(self::tokenKey($account));

        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget(self::tokenKey($account));
            }
        }

        return $this->freshToken($account);
    }

    private function failed(string $endpoint, Response $response): ProviderUnavailable
    {
        $code = $response->json('codigo');

        return $this->unavailable($endpoint, "SIP respondió con error en {$endpoint}: HTTP {$response->status()}".(is_scalar($code) ? ", código {$code}." : '.'), $response->status(), is_scalar($code) ? (string) $code : null);
    }

    private function unavailable(string $endpoint, string $message, ?int $status = null, ?string $code = null): ProviderUnavailable
    {
        Log::warning('payments.sip', ['endpoint' => $endpoint, 'status' => $status, 'codigo' => $code]);

        return new ProviderUnavailable($message);
    }

    private static function base(string $key): string
    {
        return rtrim((string) config("payments.sip.{$key}"), '/').'/';
    }

    /** Por cuenta y por credenciales: si se cambian, el token viejo no sirve. */
    private static function tokenKey(PaymentAccount $account): string
    {
        return 'payments.sip.token.'.$account->id.'.'.hash('sha256', ($account->credentials['username'] ?? '').'|'.($account->credentials['apikey'] ?? ''));
    }

    /** Hasta un minuto antes del `exp` del JWT; sin `exp`, una hora. */
    private static function tokenTtl(string $token): int
    {
        $parts = explode('.', $token);
        $claims = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true) : null;
        $expires = is_array($claims) && is_numeric($claims['exp'] ?? null) ? (int) $claims['exp'] : now()->addHour()->getTimestamp();

        return max(1, $expires - now()->getTimestamp() - 60);
    }

    private static function minorUnits(mixed $amount): int
    {
        return is_numeric($amount) ? (int) round(((float) $amount) * 100) : 0;
    }

    private static function paidAt(mixed $value): CarbonImmutable
    {
        if (is_string($value) && $value !== '') {
            foreach (['d/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s'] as $format) {
                $parsed = rescue(fn () => CarbonImmutable::createFromFormat($format, $value, self::TIMEZONE), null, false);

                if ($parsed instanceof CarbonImmutable) {
                    return $parsed->utc();
                }
            }
        }

        return CarbonImmutable::now();
    }
}
