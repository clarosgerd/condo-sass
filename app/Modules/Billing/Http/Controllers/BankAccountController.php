<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveBankAccount;
use App\Modules\Billing\Http\Requests\BankAccountRequest;
use App\Modules\Billing\Models\BankAccount;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * G3: la cuenta bancaria del condominio, la que ven los residentes en "Mis pagos" para transferir.
 */
final class BankAccountController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('condominium/billing/bank-account/edit', [
            'account' => BankAccount::query()->first()?->present(),
            'pending_requests' => PaymentRequestController::pendingCount(),
        ]);
    }

    public function update(BankAccountRequest $request, SaveBankAccount $save): RedirectResponse
    {
        $save->handle($request->accountData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cuenta bancaria guardada: los residentes ya la ven en "Mis pagos".')]);

        return to_route('condominium.billing.bank-account.edit');
    }
}
