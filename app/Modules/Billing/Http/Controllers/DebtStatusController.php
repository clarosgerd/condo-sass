<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveBillingSettings;
use App\Modules\Billing\Http\Requests\DelinquencyToleranceRequest;
use App\Modules\Billing\Listings\DebtList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BillingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H1 (BIL-11): estado de deudas por vivienda, hoy. Cada vivienda que recibe cargos, con sus meses en
 * mora, la deuda total y lo vencido; EN MORA si los meses superan la tolerancia del condominio. Es la
 * primera pestaña de Abonos. La autorización va en cada ruta (`can:`).
 */
final class DebtStatusController extends Controller
{
    public function index(Request $request): Response
    {
        $list = new DebtList($request);

        return Inertia::render('condominium/billing/debts/index', [
            'rows' => $list->listing->paginateItems($list->rows(), $request),
            'filters' => $list->filters(),
            'accounts' => $list->accounts->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])->values(),
            'totals' => $list->totals(),
            'tolerance' => $list->tolerance,
            'max_tolerance' => BillingSettings::MAX_TOLERANCE_MONTHS,
            'today' => $list->today->toDateString(),
            'pending_requests' => PaymentRequestController::pendingCount(),
            'qr_review' => QrReviewController::reviewCount(),
            'can' => [
                'manage_bank' => Gate::allows('update', BankAccount::class),
                'update_tolerance' => Gate::allows('update', BillingSettings::class),
            ],
        ]);
    }

    public function updateTolerance(DelinquencyToleranceRequest $request, SaveBillingSettings $save): RedirectResponse
    {
        $save->handle(['delinquency_tolerance_months' => $request->integer('delinquency_tolerance_months')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tolerancia de mora guardada.')]);

        return back();
    }
}
