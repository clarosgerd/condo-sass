<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Models\User;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Notifications\ChargesCreated;
use App\Modules\Billing\Notifications\CollectionQrExpiring;
use App\Modules\Billing\Notifications\PaymentRegistered;
use App\Modules\Billing\Notifications\PaymentRequestSubmitted;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillingContacts;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * @internal J2: los avisos de cobranza. Se llaman después de la transacción (lo que avisan ya quedó
 * guardado) y van al responsable de pago de cada unidad (ListBillingContacts) o a quienes cobran.
 */
final class BillingNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
        private readonly ListBillingContacts $contacts,
        private readonly ListMembersWithPermission $members,
    ) {}

    /** Los cargos de una generación o importación: un aviso por persona con todos los suyos. */
    public function chargesOfBatch(int $batchId): void
    {
        $this->charges(Charge::query()->where('charge_batch_id', $batchId));
    }

    public function charge(Charge $charge): void
    {
        $this->charges(Charge::query()->whereKey($charge->id));
    }

    public function paymentRegistered(Payment $payment): void
    {
        $contact = $this->contacts->handle([$payment->unit_id])[$payment->unit_id] ?? null;

        if ($contact === null) {
            return;
        }

        $place = $this->condominium->handle();
        $contact->notify(new PaymentRegistered(
            condominium: $place['name'],
            unit: $this->units->handle([$payment->unit_id])[$payment->unit_id]['code'] ?? '—',
            amount: Money::format($payment->amount, $place['currency']),
            paidOn: $payment->paid_on->format('d/m/Y'),
            receiptNumber: $payment->receiptLabel(),
            url: route('condominium.billing.my-payments.index'),
        ));
    }

    public function paymentRequestSubmitted(PaymentRequest $request): void
    {
        $recipients = $this->members->handle(Permission::BillingManage)->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $place = $this->condominium->handle();
        Notification::send($recipients, new PaymentRequestSubmitted(
            condominium: $place['name'],
            unit: $this->units->handle([$request->unit_id])[$request->unit_id]['code'] ?? '—',
            amount: Money::format($request->amount, $place['currency']),
            submitter: User::query()->find($request->submitted_by)->name ?? __('Un residente'),
            url: route('condominium.billing.payment-requests.show', $request->id),
        ));
    }

    /** Bloque U: a quienes cobran, que el QR del condominio está por vencer o venció. */
    public function collectionQrExpiring(CarbonImmutable $expiresOn, bool $expired): void
    {
        $recipients = $this->members->handle(Permission::BillingManage)->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new CollectionQrExpiring(
            condominium: $this->condominium->handle()['name'],
            expiresOn: $expiresOn->format('d/m/Y'),
            expired: $expired,
            url: route('condominium.billing.bank-account.edit'),
        ));
    }

    /**
     * @param  Builder<Charge>  $query
     */
    private function charges(Builder $query): void
    {
        $charges = $query->orderBy('unit_id')->orderBy('id')->get(['id', 'unit_id', 'concept', 'amount', 'due_date']);

        if ($charges->isEmpty()) {
            return;
        }

        $unitIds = array_values(array_unique($charges->pluck('unit_id')->all()));
        $contacts = $this->contacts->handle($unitIds);
        $codes = $this->units->handle($unitIds);
        $place = $this->condominium->handle();

        $byUser = [];

        foreach ($charges as $charge) {
            $user = $contacts[$charge->unit_id] ?? null;

            if ($user === null) {
                continue;
            }

            $byUser[$user->id] ??= ['user' => $user, 'charges' => [], 'total' => 0];
            $byUser[$user->id]['charges'][] = [
                'unit' => $codes[$charge->unit_id]['code'] ?? '—',
                'concept' => $charge->concept,
                'amount' => Money::format($charge->amount, $place['currency']),
                'due_date' => $charge->due_date->format('d/m/Y'),
            ];
            $byUser[$user->id]['total'] += $charge->amount;
        }

        foreach ($byUser as $notice) {
            $notice['user']->notify(new ChargesCreated(
                condominium: $place['name'],
                charges: $notice['charges'],
                total: Money::format($notice['total'], $place['currency']),
                url: route('condominium.billing.my-payments.index'),
            ));
        }
    }
}
