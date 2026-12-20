<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Exceptions\NoPaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\Providers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * V1 (PAY-02): genera un cobro por QR. El monto lo calcula quien llama, en el servidor; nunca viene
 * del navegador ni de la app.
 */
final class CreateIntent
{
    public function __construct(private readonly FindPaymentAccount $accounts, private readonly Providers $providers) {}

    /**
     * @param  array{purpose: string, subject: array<string, mixed>, description: string, amount: int, expires_at: CarbonImmutable, currency?: string, created_by?: int|null}  $data
     */
    public function handle(array $data, bool $platform = false): PaymentIntent
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto de un cobro tiene que ser positivo.');
        }

        $account = $this->accounts->handle($platform) ?? throw new NoPaymentAccount('No hay una cuenta de cobro por QR activa.');

        $intent = new PaymentIntent([...$data, 'description' => Str::limit($data['description'], 30, ''), 'currency' => $data['currency'] ?? 'BOB']);
        $intent->is_platform = $platform;
        $intent->account_id = $account->id;
        // Aleatoria: no lleva unidad ni período, que son datos de quien paga.
        $intent->reference = 'CO-'.Str::upper(Str::random(20));
        $intent->status = IntentStatus::Created;
        $intent->save();

        // Fuera de una transacción: la llamada puede tardar.
        try {
            $qr = $this->providers->for($account->provider)->create($account, $intent);
        } catch (Throwable $e) {
            // Nadie llegó a ver este QR.
            $intent->forceFill(['status' => IntentStatus::Cancelled])->save();

            throw $e;
        }

        $intent->forceFill(['status' => IntentStatus::Pending, 'provider_id' => $qr->providerId, 'qr_image' => $qr->image])->save();

        return $intent;
    }
}
