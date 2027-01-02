<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Payments\Actions\CancelOwnIntents;
use App\Modules\Payments\Actions\CreateIntent;
use App\Modules\Payments\Exceptions\NoPaymentAccount;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\PublicDemo;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * X2: genera el QR para pagar todo lo que una administradora le debe a la plataforma. Cobra la cuenta
 * de la plataforma, nunca la de un condominio. Reemplaza al QR que la misma persona tenía sin pagar.
 */
final class StartSubscriptionPayment
{
    public const string PURPOSE = 'subscription';

    private const int HOURS = 24;

    public function __construct(private readonly CancelOwnIntents $cancel, private readonly CreateIntent $create) {}

    public function handle(Organization $organization, int $userId): PaymentIntent
    {
        // LP2: la Demo no paga el plan (y con un pago, el reinicio diario se negaría a borrarla).
        if (PublicDemo::isDemoOrganization($organization->id)) {
            throw ValidationException::withMessages(['payment' => __('La demo no paga el plan.')]);
        }

        $subject = ['organization_id' => $organization->id];

        try {
            // Antes de mirar el saldo: si el anterior ya estaba pagado, se registra.
            $this->cancel->handle($userId, self::PURPOSE, $subject, platform: true);
            $balance = SubscriptionAccount::of([$organization->id])[$organization->id]['balance'];

            if ($balance <= 0) {
                throw ValidationException::withMessages(['payment' => __('No hay nada pendiente de pago.')]);
            }

            return $this->create->handle([
                'purpose' => self::PURPOSE,
                'subject' => $subject,
                'description' => __('Plan :organization', ['organization' => $organization->name]),
                'amount' => $balance,
                'currency' => SubscriptionAccount::CURRENCY,
                'expires_at' => CarbonImmutable::now()->addHours(self::HOURS),
                'created_by' => $userId,
            ], platform: true);
        } catch (NoPaymentAccount) {
            throw ValidationException::withMessages(['payment' => __('El pago por QR no está disponible por ahora.')]);
        } catch (ProviderUnavailable) {
            throw ValidationException::withMessages(['payment' => __('El banco no responde. Probá de nuevo en unos minutos.')]);
        }
    }
}
