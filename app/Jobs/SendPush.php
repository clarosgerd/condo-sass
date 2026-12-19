<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushResult;
use App\Notifications\Push\PushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * J2: manda un push a los dispositivos de una persona (04-api-movil §8.1). Los tokens que FCM da
 * por inválidos se borran; ante cuota (429) o error pasajero, vuelve a la cola para esos
 * dispositivos con espera progresiva. No es de un condominio: el aviso ya viene armado.
 */
final class SendPush implements ShouldQueue
{
    use Queueable;

    /** Esperas entre reintentos, en segundos. */
    public const array BACKOFF = [30, 120, 600, 1800];

    /**
     * @param  array{title: string, body: string, link: string|null, collapse_key: string|null, url?: string|null}  $message
     * @param  list<int>|null  $tokenIds  solo esos dispositivos (en un reintento); null: todos
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $message,
        public readonly ?array $tokenIds = null,
        public readonly int $attempt = 0,
    ) {}

    public function handle(PushSender $sender): void
    {
        if (! $sender->enabled()) {
            return;
        }

        $message = PushMessage::fromArray($this->message);
        $retry = [];

        DeviceToken::query()
            ->where('user_id', $this->userId)
            ->when($this->tokenIds !== null, fn ($query) => $query->whereKey($this->tokenIds))
            ->orderBy('id')
            ->each(function (DeviceToken $device) use ($sender, $message, &$retry): void {
                match ($sender->send($device->token, $message)) {
                    PushResult::InvalidToken => $device->delete(),
                    PushResult::Retry => $retry[] = $device->id,
                    PushResult::Sent, PushResult::Failed => null,
                };
            });

        if ($retry !== [] && $this->attempt < count(self::BACKOFF)) {
            dispatch(new self($this->userId, $this->message, $retry, $this->attempt + 1))
                ->delay(now()->addSeconds(self::BACKOFF[$this->attempt]));
        }
    }
}
