<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveExpenseTemplate;
use App\Modules\Billing\Http\Requests\ExpenseTemplateRequest;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Support\ExpenseOptions;
use App\Modules\Billing\Support\FixedExpenses;
use App\Modules\Staff\Actions\ListCondominiumStaff;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * EG2 (EGR-04): gastos fijos del condominio. Cada uno propone un egreso por mes, que la
 * administración revisa y confirma en la carga del mes; nada se registra solo.
 */
final class ExpenseTemplateController extends Controller
{
    public function index(DescribeActiveCondominium $condominium): Response
    {
        $month = CarbonImmutable::now($condominium->handle()['timezone'])->startOfMonth();

        $staff = app(ListCondominiumStaff::class)->handle(activeOnly: false);
        $templates = ExpenseTemplate::query()
            ->with(['account:id,code,name', 'supplier:id,name'])
            ->withCount(['expenses' => fn ($query) => $query->whereNull('voided_at')])
            ->orderByDesc('is_active')->orderBy('day')->orderBy('description')
            ->get();

        return Inertia::render('condominium/billing/expenses/fixed/index', [
            'templates' => $templates->map(fn (ExpenseTemplate $template) => [
                'id' => $template->id,
                'description' => $template->description,
                'account' => $template->account->code.' · '.$template->account->name,
                'supplier' => $template->supplier?->name,
                'staff_member' => $template->staff_member_id === null ? null : ($staff[$template->staff_member_id] ?? null),
                'amount' => $template->amount,
                'method_label' => $template->method->label(),
                'day' => $template->day,
                'is_active' => $template->is_active,
                'expenses_count' => $template->expenses_count ?? 0,
            ])->values(),
            'period' => $month->format('Y-m'),
            'pending' => FixedExpenses::pending($month),
            'monthly_total' => (int) $templates->where('is_active', true)->sum('amount'),
            'can' => [
                'manage' => Gate::allows('create', ExpenseTemplate::class),
                'load' => Gate::allows('create', Expense::class),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/billing/expenses/fixed/create', $this->formOptions());
    }

    public function store(ExpenseTemplateRequest $request, SaveExpenseTemplate $save): RedirectResponse
    {
        $template = $save->handle($request->templateData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Gasto fijo «:name» guardado.', ['name' => $template->description])]);

        return to_route('condominium.billing.fixed-expenses.index');
    }

    public function edit(ExpenseTemplate $template): Response
    {
        return Inertia::render('condominium/billing/expenses/fixed/edit', [
            ...$this->formOptions($template),
            'template' => [
                'id' => $template->id,
                'account_id' => $template->account_id,
                'supplier_id' => $template->supplier_id,
                'staff_member_id' => $template->staff_member_id,
                'description' => $template->description,
                'amount' => $template->amount,
                'method' => $template->method->value,
                'day' => $template->day,
                'is_active' => $template->is_active,
            ],
            'can' => ['delete' => Gate::allows('delete', $template)],
        ]);
    }

    public function update(ExpenseTemplateRequest $request, ExpenseTemplate $template, SaveExpenseTemplate $save): RedirectResponse
    {
        $save->handle($request->templateData(), $template);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Gasto fijo actualizado. Los egresos ya cargados no cambian.')]);

        return to_route('condominium.billing.fixed-expenses.index');
    }

    public function destroy(ExpenseTemplate $template): RedirectResponse
    {
        // Los egresos ya cargados quedan: solo pierden la referencia al gasto fijo.
        $template->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Gasto fijo eliminado. Sus egresos siguen registrados.')]);

        return to_route('condominium.billing.fixed-expenses.index');
    }

    /**
     * Opciones del formulario. Al editar, la cuenta y el proveedor actuales siguen en la lista aunque
     * se hayan desactivado, para no perderlos al guardar otro cambio.
     *
     * @return array{accounts: list<array{value: int, label: string}>, suppliers: list<array{value: int, label: string}>, staff: list<array{value: int, label: string}>, methods: list<array{value: string, label: string}>}
     */
    private function formOptions(?ExpenseTemplate $template = null): array
    {
        $keep = fn (array $all, array $active, ?int $current) => array_values(array_filter(
            $all,
            fn (array $option) => $option['value'] === $current || in_array($option['value'], array_column($active, 'value'), true),
        ));
        $accounts = $keep(ExpenseOptions::accounts(onlyActive: false), ExpenseOptions::accounts(onlyActive: true), $template?->account_id);
        $suppliers = $keep(ExpenseOptions::suppliers(onlyActive: false), ExpenseOptions::suppliers(onlyActive: true), $template?->supplier_id);

        return ['accounts' => $accounts, 'suppliers' => $suppliers, 'staff' => ExpenseOptions::staff($template?->staff_member_id), 'methods' => ExpenseOptions::methods()];
    }
}
