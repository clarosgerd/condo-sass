<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Support\PayableCharges;
use App\Modules\Payments\Actions\CancelOwnIntents;
use App\Modules\Payments\Actions\CreateIntent;
use App\Modules\Payments\Exceptions\NoPaymentAccount;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * W1 (PAY-02): genera el QR para pagar una unidad, desde su cargo más antiguo hasta el elegido. El monto
 * sale de acá, nunca de quien llama. Reemplaza al QR que la misma persona tenía sin pagar.
 */
final class StartQrPayment
{
    public const string PURPOSE = 'charges';

    private const int HOURS = 24;

    public function __construct(
        private readonly ListResidentUnits $residentUnits,
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
        private readonly CancelOwnIntents $cancel,
        private readonly CreateIntent $create,
    ) {}

    public function handle(int $userId, int $unitId, int $lastChargeId): PaymentIntent
    {
        if (! $this->residentUnits->includes($userId, $unitId)) {
            throw ValidationException::withMessages(['last_charge_id' => __('Solo podés pagar tus unidades.')]);
        }

        try {
            // Antes de sumar: si el anterior ya estaba pagado, sus cargos dejan de deberse.
            $this->cancel->handle($userId, self::PURPOSE, ['unit_id' => $unitId]);

            $charges = PayableCharges::forUnit($unitId);
            $position = array_search($lastChargeId, array_column($charges, 'id'), true);

            if ($position === false) {
                throw ValidationException::withMessages(['last_charge_id' => __('Ese cargo ya no está pendiente. Volvé a elegir qué pagar.')]);
            }

            $code = $this->units->handle([$unitId])[$unitId]['code'] ?? '';

            return $this->create->handle([
                'purpose' => self::PURPOSE,
                'subject' => ['unit_id' => $unitId, 'charge_ids' => array_column(array_slice($charges, 0, $position + 1), 'id')],
                'description' => __('Expensas :unit', ['unit' => $code]),
                'amount' => $charges[$position]['total'],
                'currency' => $this->condominium->handle()['currency'],
                'expires_at' => CarbonImmutable::now()->addHours(self::HOURS),
                'created_by' => $userId,
            ]);
        } catch (NoPaymentAccount) {
            throw ValidationException::withMessages(['last_charge_id' => __('Este condominio no tiene el pago automático por QR.')]);
        } catch (ProviderUnavailable) {
            throw ValidationException::withMessages(['last_charge_id' => __('El banco no responde. Probá de nuevo en unos minutos.')]);
        }
    }
}
