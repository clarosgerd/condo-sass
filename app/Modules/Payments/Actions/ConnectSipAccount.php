<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Providers\SipProvider;
use Illuminate\Validation\ValidationException;

/**
 * Y2: conecta la cuenta SIP del condominio activo o, con `platform`, la de la plataforma. Antes de
 * guardar pide un token: unas credenciales que no sirven no reemplazan a las que andan. No genera
 * ningún cobro.
 */
final class ConnectSipAccount
{
    public function __construct(
        private readonly SipProvider $sip,
        private readonly SavePaymentAccount $save,
    ) {}

    /**
     * @param  array<string, string>  $credentials  las de SipProvider::CREDENTIALS
     */
    public function handle(array $credentials, bool $platform = false): PaymentAccount
    {
        if (! SipProvider::configured()) {
            throw ValidationException::withMessages(['username' => __('SIP no está configurado en este servidor.')]);
        }

        $credentials = array_map(trim(...), array_intersect_key($credentials, array_flip(SipProvider::CREDENTIALS)));

        try {
            $this->sip->freshToken(new PaymentAccount(['provider' => ProviderKey::Sip, 'credentials' => $credentials]));
        } catch (ProviderUnavailable $e) {
            throw ValidationException::withMessages(['username' => __('No se pudo conectar: :reason', ['reason' => $e->getMessage()])]);
        }

        return $this->save->handle(ProviderKey::Sip, $credentials, $platform);
    }
}
