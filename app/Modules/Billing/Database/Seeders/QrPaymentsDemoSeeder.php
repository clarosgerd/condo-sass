<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Models\User;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Support\PayableCharges;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Actions\SettleIntent;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Support\DemoSeeding;
use Illuminate\Database\Seeder;

/**
 * W2: un pago por QR en revisión (inquilino@ pagó de más), donde el simulador está encendido. Corre
 * después de PaymentsDemoSeeder. Idempotente: si ya hubo alguno en revisión, no hace nada.
 */
final class QrPaymentsDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, FindPaymentAccount $accounts, QueryIntents $intents, ListResidentUnits $units, StartQrPayment $start, SettleIntent $settle): void
    {
        $user = User::query()->where('email', DemoSeeding::email('inquilino'))->first();

        $forEach->handle(function () use ($user, $accounts, $intents, $units, $start, $settle): void {
            $unitId = $user === null ? null : ($units->handle($user->id)[0]['id'] ?? null);

            if ($user === null || $unitId === null || $accounts->handle() === null
                || $intents->handle(StartQrPayment::PURPOSE)->whereNotNull('review_reason')->exists()) {
                return;
            }

            $charge = PayableCharges::forUnit($unitId)[0] ?? null;

            if ($charge !== null) {
                $intent = $start->handle($user->id, $unitId, $charge['id']);
                SimulatedProvider::put($intent, 'paid', $intent->amount + 5_000);
                $settle->handle($intent->id);
            }
        });
    }
}
