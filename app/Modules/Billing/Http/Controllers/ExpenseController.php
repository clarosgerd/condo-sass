<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Http\Requests\ExpenseRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Listings\ExpenseList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * EG1 (EGR-01, EGR-03): egresos del condominio: listado, registro, detalle con su comprobante y
 * anulación. La autorización va en cada ruta (`can:`).
 */
final class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $list = new ExpenseList($request);

        return Inertia::render('condominium/billing/expenses/index', [
            'expenses' => $list->listing->paginate($list->query())->through(fn (Expense $expense) => $this->present($expense)),
            'totals' => $list->totals(),
            'filters' => $list->filters(),
            'accounts' => $this->accountOptions(onlyActive: false),
            'suppliers' => $this->supplierOptions(onlyActive: false),
            'methods' => $this->methodOptions(),
            'can' => ['create' => Gate::allows('create', Expense::class)],
        ]);
    }

    public function create(DescribeActiveCondominium $condominium): Response
    {
        return Inertia::render('condominium/billing/expenses/create', [
            'accounts' => $this->accountOptions(onlyActive: true),
            'suppliers' => $this->supplierOptions(onlyActive: true),
            'methods' => $this->methodOptions(),
            'today' => CarbonImmutable::now($condominium->handle()['timezone'])->toDateString(),
            'receipt_max_kb' => ExpenseRequest::RECEIPT_MAX_KB,
            'can' => [
                'create_account' => Gate::allows('create', Account::class),
                'create_supplier' => Gate::allows('create', Supplier::class),
            ],
        ]);
    }

    public function store(ExpenseRequest $request, RegisterExpense $register): RedirectResponse
    {
        $expense = $register->handle($request->expenseData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Egreso :number registrado.', ['number' => $expense->label()])]);

        return to_route('condominium.billing.expenses.show', $expense);
    }

    public function show(Expense $expense): Response
    {
        $expense->load(['account:id,code,name', 'supplier:id,name,nit', 'recorder:id,name', 'voider:id,name']);

        return Inertia::render('condominium/billing/expenses/show', [
            'expense' => [
                ...$this->present($expense),
                'supplier_nit' => $expense->supplier?->nit,
                'invoice_number' => $expense->invoice_number,
                'invoice_nit' => $expense->invoice_nit,
                'invoice_authorization' => $expense->invoice_authorization,
                'receipt_name' => $expense->receipt_name,
                'recorded_by' => $expense->recorder?->name,
                'created_at' => $expense->created_at?->toIso8601String(),
                'voided_at' => $expense->voided_at?->toIso8601String(),
                'voided_by' => $expense->voider?->name,
                'void_reason' => $expense->void_reason,
            ],
            'can' => ['void' => Gate::allows('void', $expense)],
        ]);
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        abort_if($expense->receipt_path === null, 404);

        $disk = Storage::disk(ReceiptFiles::DISK);
        abort_unless($disk->exists($expense->receipt_path), 404);

        return $disk->download($expense->receipt_path, $expense->receipt_name ?? basename($expense->receipt_path));
    }

    public function void(VoidChargeRequest $request, Expense $expense, VoidExpense $void): RedirectResponse
    {
        $void->handle($expense, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Egreso anulado: ya no cuenta en los totales.')]);

        return to_route('condominium.billing.expenses.show', $expense);
    }

    /**
     * @return array{id: int, number: string, spent_on: string, account: string, supplier: string|null, supplier_id: int|null, description: string, amount: int, method: string, method_label: string, reference: string|null, has_receipt: bool, void: bool}
     */
    private function present(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'number' => $expense->label(),
            'spent_on' => $expense->spent_on->toDateString(),
            'account' => $expense->account->code.' · '.$expense->account->name,
            'supplier' => $expense->supplier?->name,
            'supplier_id' => $expense->supplier_id,
            'description' => $expense->description,
            'amount' => $expense->amount,
            'method' => $expense->method->value,
            'method_label' => $expense->method->label(),
            'reference' => $expense->reference,
            'has_receipt' => $expense->receipt_path !== null,
            'void' => $expense->isVoid(),
        ];
    }

    /**
     * Las cuentas de egreso (al registrar, solo las activas).
     *
     * @return list<array{value: int, label: string}>
     */
    private function accountOptions(bool $onlyActive): array
    {
        return array_values(Account::query()
            ->where('type', AccountType::Expense)
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])
            ->all());
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function supplierOptions(bool $onlyActive): array
    {
        return array_values(Supplier::query()
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier) => ['value' => $supplier->id, 'label' => $supplier->name])
            ->all());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function methodOptions(): array
    {
        return array_map(fn (ExpenseMethod $method) => ['value' => $method->value, 'label' => $method->label()], ExpenseMethod::cases());
    }
}
