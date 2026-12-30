<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\BuildDebtReminders;
use App\Modules\Billing\Actions\RecordPaymentReminder;
use App\Modules\Billing\Actions\SaveBillingSettings;
use App\Modules\Billing\Http\Requests\DelinquencyToleranceRequest;
use App\Modules\Billing\Listings\DebtList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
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
    public function index(Request $request, BuildDebtReminders $reminders): Response
    {
        $list = new DebtList($request);
        $page = $list->listing->paginateItems($list->rows(), $request);
        // WP1: el recordatorio por WhatsApp, solo de las filas de esta página.
        $built = $reminders->handle(array_column($page->items(), 'unit_id'), $list->today);

        return Inertia::render('condominium/billing/debts/index', [
            'rows' => $page->through(fn (array $row): array => [...$row, 'reminder' => self::reminder($built[$row['unit_id']] ?? null)]),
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

    /**
     * WP1: anota que se abrió WhatsApp con el recordatorio (el enlace lo abre el navegador).
     */
    public function remind(Request $request, int $unit, RecordPaymentReminder $record, DescribeActiveCondominium $condominium): RedirectResponse
    {
        $record->handle($unit, (int) $request->user()?->id, CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay());

        return back();
    }

    /**
     * Lo que el frente necesita del recordatorio; null si la vivienda no tiene nada vencido.
     *
     * @param  array{url: string|null, phone: string|null, contact: string|null, recipient_id: int|null, missing: 'contact'|'phone'|null, overdue: int, debt: int, last_at: string|null}|null  $reminder
     * @return array{url: string|null, phone: string|null, missing: 'contact'|'phone'|null, last_at: string|null}|null
     */
    public static function reminder(?array $reminder): ?array
    {
        return $reminder === null ? null : [
            'url' => $reminder['url'],
            'phone' => $reminder['phone'],
            'missing' => $reminder['missing'],
            'last_at' => $reminder['last_at'],
        ];
    }

    public function updateTolerance(DelinquencyToleranceRequest $request, SaveBillingSettings $save): RedirectResponse
    {
        $save->handle(['delinquency_tolerance_months' => $request->integer('delinquency_tolerance_months')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tolerancia de mora guardada.')]);

        return back();
    }
}
