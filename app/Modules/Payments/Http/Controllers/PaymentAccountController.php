<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\ConnectSipAccount;
use App\Modules\Payments\Actions\DisablePaymentAccount;
use App\Modules\Payments\Actions\TestPaymentAccount;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Providers\SipProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Y2: la cuenta de cobro por QR del condominio activo o de la plataforma. Las credenciales se cargan
 * enteras y nunca vuelven a la pantalla.
 */
final class PaymentAccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $platform = self::platform($request);
        $account = ($platform ? PaymentAccount::platform() : PaymentAccount::query())->where('is_active', true)->latest('id')->first();
        $prefix = $platform ? 'platform.payment-account.' : 'condominium.payment-account.';

        return Inertia::render('payments/account', [
            'platform' => $platform,
            'sip_available' => SipProvider::configured(),
            'callback_url' => route('payments.webhook', ProviderKey::Sip->value),
            'account' => $account === null ? null : [
                'provider' => $account->provider->value,
                'provider_label' => $account->provider->label(),
                'since' => $account->created_at?->toIso8601String(),
                'notice_user' => $account->provider === ProviderKey::Sip ? ($account->credentials['notice_user'] ?? null) : null,
            ],
            'urls' => [
                'store' => route($prefix.'store'),
                'test' => route($prefix.'test'),
                'destroy' => route($prefix.'destroy'),
            ],
        ]);
    }

    public function store(Request $request, ConnectSipAccount $connect): RedirectResponse
    {
        $rules = array_fill_keys(SipProvider::CREDENTIALS, ['required', 'string', 'max:500']);
        /** @var array<string, string> $credentials */
        $credentials = $request->validate($rules, attributes: [
            'username' => __('usuario'), 'password' => __('contraseña'), 'apikey' => 'apikey', 'apikey_service' => 'apikeyServicio',
            'notice_user' => __('usuario del aviso'), 'notice_password' => __('clave del aviso'),
        ]);
        $connect->handle($credentials, self::platform($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('SIP conectado: los QR ya salen con esta cuenta.')]);

        return back();
    }

    public function test(Request $request, TestPaymentAccount $test): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $test->handle(self::platform($request))]);

        return back();
    }

    public function destroy(Request $request, DisablePaymentAccount $disable): RedirectResponse
    {
        $disable->handle(self::platform($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cobro por QR automático desactivado.')]);

        return back();
    }

    private static function platform(Request $request): bool
    {
        return $request->routeIs('platform.*');
    }
}
