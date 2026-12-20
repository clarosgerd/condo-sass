<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\RemoveCollectionQr;
use App\Modules\Billing\Actions\SaveBankAccount;
use App\Modules\Billing\Actions\SaveCollectionQr;
use App\Modules\Billing\Http\Requests\BankAccountRequest;
use App\Modules\Billing\Http\Requests\CollectionQrRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Support\CollectionQr;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * G3: la cuenta bancaria del condominio, la que ven los residentes en "Mis pagos" para transferir.
 */
final class BankAccountController extends Controller
{
    public function edit(CollectionQr $qr): Response
    {
        $account = BankAccount::query()->first();

        return Inertia::render('condominium/billing/bank-account/edit', [
            'account' => $account?->present(),
            'qr' => $account?->qr_path === null ? null : [
                'url' => route('condominium.billing.bank-account.qr', ['v' => $account->updated_at?->getTimestamp()]),
                'expires_on' => $account->qr_expires_on?->toDateString(),
                'expired' => $qr->isExpired($account),
            ],
            'qr_max_kb' => CollectionQrRequest::IMAGE_MAX_KB,
            'today' => $qr->today()->toDateString(),
            'pending_requests' => PaymentRequestController::pendingCount(),
            'qr_review' => QrReviewController::reviewCount(),
        ]);
    }

    public function update(BankAccountRequest $request, SaveBankAccount $save): RedirectResponse
    {
        $save->handle($request->accountData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cuenta bancaria guardada: los residentes ya la ven en "Mis pagos".')]);

        return to_route('condominium.billing.bank-account.edit');
    }

    /** Bloque U: el QR propio, también vencido, para quien lo administra. */
    public function qr(): StreamedResponse
    {
        return CollectionQr::stream(BankAccount::query()->first());
    }

    public function saveQr(CollectionQrRequest $request, SaveCollectionQr $save): RedirectResponse
    {
        $image = $request->qrImage();
        // La extensión sale del contenido, no del nombre que mandó el navegador.
        $save->handle(BankAccount::query()->firstOrFail(), $image, $image?->extension() ?? '', $request->expiresOn());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('QR guardado: los residentes ya lo ven en "Mis pagos".')]);

        return to_route('condominium.billing.bank-account.edit');
    }

    public function removeQr(RemoveCollectionQr $remove): RedirectResponse
    {
        $remove->handle(BankAccount::query()->firstOrFail());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('QR quitado.')]);

        return to_route('condominium.billing.bank-account.edit');
    }
}
