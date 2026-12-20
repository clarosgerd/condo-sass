<?php

declare(strict_types=1);

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Contracts\PaymentProvider;
use App\Modules\Payments\Enums\RemoteState;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\CreatedQr;
use App\Modules\Payments\Support\RemoteStatus;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * V2: un banco de mentira, con las mismas respuestas que uno real. Lo que «sabe» está en
 * payment_simulations y lo cambia SimulatePayment. No llama a nadie.
 */
final class SimulatedProvider implements PaymentProvider
{
    /** El banco no responde. */
    public const string DOWN = 'down';

    public function create(PaymentAccount $account, PaymentIntent $intent): CreatedQr
    {
        self::put($intent, RemoteState::Pending->value, $intent->amount);

        // El contenido no es un QR de banco: una app bancaria lo rechaza.
        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd)))
            ->writeString('SIMULADO - NO PAGAR '.$intent->reference);

        return new CreatedQr('SIM-'.$intent->id, 'data:image/svg+xml;base64,'.base64_encode($svg));
    }

    public function status(PaymentAccount $account, PaymentIntent $intent): RemoteStatus
    {
        $row = DB::table('payment_simulations')->where('reference', $intent->reference)->first();

        if ($row === null || $row->state === self::DOWN) {
            throw new ProviderUnavailable('El banco simulado no responde.');
        }

        $state = RemoteState::from((string) $row->state);

        return $state === RemoteState::Paid
            ? RemoteStatus::paid((int) $row->amount, CarbonImmutable::parse((string) $row->paid_at))
            : RemoteStatus::unpaid($state);
    }

    public function cancel(PaymentAccount $account, PaymentIntent $intent): void
    {
        // Como el banco: un QR ya pagado no se cancela.
        if ($this->status($account, $intent)->state === RemoteState::Pending) {
            self::put($intent, RemoteState::Cancelled->value, $intent->amount);
        }
    }

    public function referenceFrom(array $body): ?string
    {
        $reference = $body['alias'] ?? null;

        return is_string($reference) ? $reference : null;
    }

    public function authenticates(PaymentAccount $account, ?string $user, ?string $password): bool
    {
        return hash_equals($account->credentials['notice_user'], (string) $user)
            && hash_equals($account->credentials['notice_password'], (string) $password);
    }

    public function acknowledgement(): array
    {
        return ['codigo' => '0000', 'mensaje' => 'Registro exitoso'];
    }

    public static function put(PaymentIntent $intent, string $state, int $amount): void
    {
        DB::table('payment_simulations')->updateOrInsert(['reference' => $intent->reference], [
            'state' => $state,
            'amount' => $amount,
            'paid_at' => $state === RemoteState::Paid->value ? now() : null,
        ]);
    }
}
