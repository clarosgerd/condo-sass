<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\NoticeResult;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Jobs\ProcessNotice;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Models\WebhookNotice;
use App\Modules\Payments\Support\Providers;

/**
 * V3 (PAY-03): recibe un aviso de pago. Lo guarda y lo deja en la cola; no confirma nada por sí solo.
 * Devuelve false si no es de un cobro nuestro o si las credenciales no son las de su cuenta.
 */
final class ReceiveNotice
{
    public function __construct(private readonly Providers $providers) {}

    /**
     * @param  array<array-key, mixed>  $body
     */
    public function handle(ProviderKey $key, array $body, ?string $user, ?string $password): bool
    {
        $provider = $this->providers->for($key);
        $reference = $provider->referenceFrom($body);
        $intent = $reference === null ? null : PaymentIntent::anyOwner()->where('reference', $reference)->first();

        if ($intent === null || $intent->account->provider !== $key) {
            return false;
        }

        $valid = $provider->authenticates($intent->account, $user, $password);

        $notice = WebhookNotice::query()->create([
            'provider' => $key,
            'intent_id' => $intent->id,
            'body' => $body,
            'result' => $valid ? NoticeResult::Received : NoticeResult::Rejected,
        ]);

        if ($valid) {
            ProcessNotice::dispatch($notice->id)->afterCommit();
        }

        return $valid;
    }
}
