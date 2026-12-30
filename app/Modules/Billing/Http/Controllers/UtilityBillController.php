<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\UploadUtilityBills;
use App\Modules\Billing\Actions\VerifyUtilityBill;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Http\Requests\UploadUtilityBillsRequest;
use App\Modules\Billing\Http\Requests\VerifyUtilityBillRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SP6 (doc 22): facturas de servicios leídas solas. Se suben, la cola las lee y cada una se
 * verifica en una vista dividida (el documento y el formulario ya llenado); al confirmarla se
 * cobra como una lectura de SP5. La autorización va en cada ruta (`plan.utilities` y `can:`).
 */
final class UtilityBillController extends Controller
{
    private const int PER_PAGE = 25;

    public function index(Request $request, BillReader $reader): Response
    {
        $open = $request->query('estado') !== 'todas';
        $bills = UtilityBill::query()
            ->with(['provider:id,name', 'unit:id,code', 'account:id,code,name'])
            ->when($open, fn ($query) => $query->whereIn('status', [UtilityBillStatus::Pending->value, UtilityBillStatus::Extracted->value, UtilityBillStatus::Failed->value]))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (UtilityBill $bill): array => self::summary($bill));

        return Inertia::render('condominium/billing/utilities/bills/index', [
            'bills' => $bills,
            'filter' => $open ? 'abiertas' : 'todas',
            'ai_enabled' => $reader->available(),
        ]);
    }

    public function store(UploadUtilityBillsRequest $request, UploadUtilityBills $upload): RedirectResponse
    {
        $bills = $upload->handle($request->bills(), $request->user()?->id);
        $count = count($bills);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{1} Factura subida: la estamos leyendo.|[2,*] :count facturas subidas: las estamos leyendo.', $count, ['count' => $count])]);

        return $count === 1
            ? to_route('condominium.billing.utilities.bills.show', $bills[0])
            : to_route('condominium.billing.utilities.bills');
    }

    public function show(UtilityBill $bill, DescribeActiveCondominium $condominium, ListBillableUnits $units): Response
    {
        $bill->load(['provider', 'account', 'unit']);
        $currentMonth = $condominium->handle()['current_month'];

        return Inertia::render('condominium/billing/utilities/bills/show', [
            'bill' => [
                ...self::summary($bill),
                'mime' => $bill->mime,
                'file_url' => route('condominium.billing.utilities.bills.file', $bill),
                'supply_number' => $bill->supply_number,
                'account_id' => $bill->account_id,
                'unit_id' => $bill->unit_id,
                'previous' => self::trim($bill->previous),
                'current' => self::trim($bill->current),
                'amount_input' => $bill->amount === null ? null : number_format($bill->amount / 100, 2, '.', ''),
                'due_date' => $bill->due_date?->toDateString(),
                'charge_id' => $bill->charge_id,
            ],
            'accounts' => Account::query()
                ->where('type', AccountType::Income)->where('is_active', true)->whereNotNull('service_type')
                ->orderBy('code')->get()
                ->map(fn (Account $account): array => ['value' => $account->id, 'label' => $account->code.' · '.$account->name, 'unit' => $account->service_type?->unit()])
                ->all(),
            'units' => array_map(fn (array $unit): array => ['value' => $unit['id'], 'label' => $unit['code']], $units->handle()),
            'max_month' => $currentMonth->addMonth()->format('Y-m'),
        ]);
    }

    public function file(UtilityBill $bill): StreamedResponse
    {
        abort_unless(Storage::disk(ReceiptFiles::DISK)->exists($bill->path), 404);

        return Storage::disk(ReceiptFiles::DISK)->response($bill->path, $bill->original_name, [
            'Content-Type' => $bill->mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function verify(VerifyUtilityBillRequest $request, UtilityBill $bill, VerifyUtilityBill $verify): RedirectResponse
    {
        $verify->handle($bill, $request->bill(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Factura confirmada: se generó el cargo.')]);

        return to_route('condominium.billing.utilities.bills');
    }

    public function discard(UtilityBill $bill): RedirectResponse
    {
        abort_unless($bill->status->isOpen() || $bill->status === UtilityBillStatus::Pending, 409);

        $bill->forceFill(['status' => UtilityBillStatus::Discarded])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Factura descartada.')]);

        return to_route('condominium.billing.utilities.bills');
    }

    /**
     * @return array{id: int, name: string, status: string, status_label: string, method: string|null, error: string|null, provider: string|null, unit: string|null, account: string|null, period: string|null, amount: int|null, created_at: string|null}
     */
    private static function summary(UtilityBill $bill): array
    {
        return [
            'id' => $bill->id,
            'name' => $bill->original_name,
            'status' => $bill->status->value,
            'status_label' => $bill->status->label(),
            'method' => $bill->method,
            'error' => $bill->error,
            'provider' => $bill->provider?->name,
            'unit' => $bill->unit?->code,
            'account' => $bill->account === null ? null : $bill->account->code.' · '.$bill->account->name,
            'period' => $bill->period?->format('Y-m'),
            'amount' => $bill->amount,
            'created_at' => $bill->created_at?->toIso8601String(),
        ];
    }

    private static function trim(?string $reading): ?string
    {
        return $reading === null ? null : rtrim(rtrim($reading, '0'), '.');
    }
}
