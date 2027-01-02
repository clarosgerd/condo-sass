<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Modules\Tenancy\Support\PublicDemo;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionReceiptFiles;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * X3: la administradora avisa una transferencia con el comprobante. Queda por revisar.
 */
final class SubmitSubscriptionReceipt
{
    /**
     * @param  array{amount: int, paid_on: CarbonImmutable, reference?: string|null, receipt: SplFileInfo, receipt_name: string}  $data
     */
    public function handle(Organization $organization, array $data, int $userId): SubscriptionReceipt
    {
        // LP2: la Demo no paga el plan ni le escribe a la plataforma.
        if (PublicDemo::isDemoOrganization($organization->id)) {
            throw ValidationException::withMessages(['receipt' => __('La demo no paga el plan.')]);
        }

        // X4: una solicitud rechazada ya no recibe pagos.
        if ($organization->status === OrganizationStatus::Rejected) {
            throw ValidationException::withMessages(['receipt' => __('Esta solicitud fue rechazada.')]);
        }

        $path = SubscriptionReceiptFiles::store($data['receipt'], $data['receipt_name'], $organization->id);

        try {
            $receipt = SubscriptionReceipt::query()->create([
                'organization_id' => $organization->id,
                'amount' => $data['amount'],
                'currency' => SubscriptionAccount::CURRENCY,
                'paid_on' => $data['paid_on']->toDateString(),
                'reference' => $data['reference'] ?? null,
                'receipt_path' => $path,
                'receipt_name' => $data['receipt_name'],
                'submitted_by' => $userId,
            ]);
        } catch (Throwable $e) {
            SubscriptionReceiptFiles::delete($path);

            throw $e;
        }

        Notification::send(User::query()->where('is_superadmin', true)->get(), new SubscriptionNotice(
            __(':organization avisó un pago del plan', ['organization' => $organization->name]),
            [__('Transferencia de :amount del :date. Revisá el comprobante.', ['amount' => Money::format($receipt->amount, $receipt->currency), 'date' => $receipt->paid_on->format('d/m/Y')])],
            __('Revisar el comprobante'),
            route('platform.subscriptions.show', $organization),
        ));

        return $receipt;
    }
}
