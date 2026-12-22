<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Providers\SipProvider;
use Illuminate\Validation\ValidationException;

/**
 * Y2: prueba la cuenta activa pidiendo un token nuevo. No genera cobros.
 */
final class TestPaymentAccount
{
    public function __construct(
        private readonly FindPaymentAccount $find,
        private readonly SipProvider $sip,
    ) {}

    /** @return string lo que se le muestra a quien probó */
    public function handle(bool $platform = false): string
    {
        $account = $this->find->handle($platform)
            ?? throw ValidationException::withMessages(['test' => __('No hay una cuenta de cobro por QR activa.')]);

        if ($account->provider !== ProviderKey::Sip) {
            return __('El simulador no se conecta con nadie: no hace falta probarlo.');
        }

        try {
            $this->sip->freshToken($account);
        } catch (ProviderUnavailable $e) {
            throw ValidationException::withMessages(['test' => __('No se pudo conectar: :reason', ['reason' => $e->getMessage()])]);
        }

        return __('Conexión correcta: SIP entregó un token.');
    }
}
