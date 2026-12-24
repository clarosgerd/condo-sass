<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ApproveBudget;
use App\Modules\Billing\Actions\DiscardBudget;
use App\Modules\Billing\Actions\ObserveBudget;
use App\Modules\Billing\Actions\PublishBudget;
use App\Modules\Billing\Actions\ReformulateBudget;
use App\Modules\Billing\Actions\SaveBudget;
use App\Modules\Billing\Actions\SubmitBudget;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Http\Requests\BudgetRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Listings\BudgetExecutionList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Support\BudgetExecution;
use App\Modules\Billing\Support\Budgets;
use App\Modules\Billing\Support\BudgetSuggestions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PR1 (PRE-01, PRE-02): el presupuesto anual. La administración lo carga y lo manda; el directorio lo
 * aprueba u observa; uno aprobado se reformula como versión nueva. La ruta pide ver la cobranza; cada
 * acción revisa su habilidad acá, porque el presupuesto de un año puede no existir todavía.
 * PR2 (PRE-03, PRE-05): la ejecución del aprobado y su publicación para residentes.
 */
final class BudgetController extends Controller
{
    public function index(): Response
    {
        $budgets = Budget::query()->orderByDesc('year')->orderByDesc('version')->get();
        $years = array_values(array_unique([...Budgets::editableYears(), ...$budgets->pluck('year')->map(fn (mixed $year): int => (int) $year)->all()]));
        rsort($years);

        return Inertia::render('condominium/billing/budgets/index', [
            'years' => array_map(function (int $year) use ($budgets): array {
                $ofYear = $budgets->where('year', $year);
                $approved = $ofYear->firstWhere('status', BudgetStatus::Approved);
                $open = $ofYear->first(fn (Budget $budget): bool => $budget->status->isOpen());

                return [
                    'year' => $year,
                    'approved_version' => $approved?->version,
                    'open_status' => $open?->status->value,
                    'open_status_label' => $open?->status->label(),
                ];
            }, $years),
            'can' => ['manage' => Gate::allows('create', Budget::class)],
        ]);
    }

    public function show(int $year, BudgetSuggestions $suggestions): Response
    {
        $approved = Budgets::approved($year);
        $open = Budgets::open($year);
        $manage = Gate::allows('create', Budget::class);
        $editable = $manage && in_array($year, Budgets::editableYears(), true) && ($open === null ? $approved === null : $open->status->isEditable());
        abort_if($approved === null && $open === null && ! $editable, 404);
        $inBudget = array_keys(($open ?? $approved)?->amounts() ?? []);

        return Inertia::render('condominium/billing/budgets/show', [
            'year' => $year,
            'accounts' => Account::query()
                ->whereIn('type', [AccountType::Income, AccountType::Expense])
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $inBudget))
                ->orderBy('type')->orderBy('code')
                ->get(['id', 'code', 'name', 'type'])
                ->map(fn (Account $account): array => ['id' => $account->id, 'label' => $account->code.' · '.$account->name, 'type' => $account->type->value])
                ->values(),
            'approved' => $approved === null ? null : $this->present($approved),
            'open' => $open === null ? null : $this->present($open),
            'versions' => Budget::query()->where('year', $year)->orderByDesc('version')->with('approver:id,name')->get()
                ->map(fn (Budget $budget): array => [
                    'version' => $budget->version,
                    'status' => $budget->status->value,
                    'status_label' => $budget->status->label(),
                    'approved_at' => $budget->approved_at?->toIso8601String(),
                    'approved_by' => $budget->approver?->name,
                ])->values(),
            'suggestions' => $editable ? $suggestions->for($year) : null,
            'can' => [
                'edit' => $editable,
                'submit' => $manage && $open !== null && $open->status->isEditable(),
                'discard' => $manage && $open !== null && $open->status->isEditable(),
                'reformulate' => $manage && $approved !== null && $open === null && in_array($year, Budgets::editableYears(), true),
                'review' => $open !== null && Gate::allows('review', $open),
                'publish' => $approved !== null && Gate::allows('publish', $approved),
            ],
        ]);
    }

    public function update(BudgetRequest $request, int $year, SaveBudget $save): RedirectResponse
    {
        Gate::authorize('create', Budget::class);
        $save->handle($year, $request->lines(), $request->notes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Presupuesto de :year guardado.', ['year' => $year])]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    public function submit(Request $request, int $year, SubmitBudget $submit): RedirectResponse
    {
        Gate::authorize('create', Budget::class);
        $submit->handle($this->openOrFail($year), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Presupuesto enviado al directorio.')]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    public function observe(VoidChargeRequest $request, int $year, ObserveBudget $observe): RedirectResponse
    {
        $budget = $this->openOrFail($year);
        Gate::authorize('review', $budget);
        $observe->handle($budget, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Presupuesto devuelto a la administración.')]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    public function approve(Request $request, int $year, ApproveBudget $approve): RedirectResponse
    {
        $budget = $this->openOrFail($year);
        Gate::authorize('review', $budget);
        $approve->handle($budget, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Presupuesto de :year aprobado.', ['year' => $year])]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    public function reformulate(int $year, ReformulateBudget $reformulate): RedirectResponse
    {
        Gate::authorize('create', Budget::class);
        Budgets::assertYear($year);
        $approved = Budgets::approved($year);
        abort_if($approved === null, 404);
        $reformulate->handle($approved);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Versión nueva en borrador. El aprobado sigue rigiendo hasta que el directorio apruebe esta.')]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    public function discard(int $year, DiscardBudget $discard): RedirectResponse
    {
        Gate::authorize('create', Budget::class);
        $discard->handle($this->openOrFail($year));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Borrador descartado.')]);

        return Budgets::approved($year) === null
            ? to_route('condominium.billing.budgets.index')
            : to_route('condominium.billing.budgets.show', $year);
    }

    public function execution(Request $request, int $year): Response
    {
        $list = new BudgetExecutionList($request->merge(['year' => $year]));
        $approved = Budgets::approved($list->year);
        abort_if($list->year !== $year || $approved === null, 404);
        $execution = BudgetExecution::for($year, $list->month, $approved);

        return Inertia::render('condominium/billing/budgets/execution', [
            'year' => $year,
            'month' => $list->month,
            'execution' => $execution === null ? null : BudgetExecution::summary($execution),
            'years' => Budget::query()->where('status', BudgetStatus::Approved)->orderByDesc('year')->pluck('year')->map(fn (mixed $value): int => (int) $value)->values(),
        ]);
    }

    public function publish(Request $request, int $year, PublishBudget $publish): RedirectResponse
    {
        $budget = Budgets::approved($year);
        abort_if($budget === null, 404);
        Gate::authorize('publish', $budget);
        $publish->handle($budget, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Presupuesto publicado en Documentos, con aviso a los residentes.')]);

        return to_route('condominium.billing.budgets.show', $year);
    }

    private function openOrFail(int $year): Budget
    {
        $budget = Budgets::open($year);
        abort_if($budget === null, 404);

        return $budget;
    }

    /**
     * @return array{version: int, status: string, status_label: string, notes: string|null, amounts: array<int, list<int>>, submitted_at: string|null, observation: string|null, observed_at: string|null, observed_by: string|null, approved_at: string|null, approved_by: string|null, published_at: string|null}
     */
    private function present(Budget $budget): array
    {
        $budget->loadMissing(['observer:id,name', 'approver:id,name']);

        return [
            'version' => $budget->version,
            'status' => $budget->status->value,
            'status_label' => $budget->status->label(),
            'notes' => $budget->notes,
            'amounts' => $budget->amounts(),
            'submitted_at' => $budget->submitted_at?->toIso8601String(),
            'observation' => $budget->observation,
            'observed_at' => $budget->observed_at?->toIso8601String(),
            'observed_by' => $budget->observer?->name,
            'approved_at' => $budget->approved_at?->toIso8601String(),
            'approved_by' => $budget->approver?->name,
            'published_at' => $budget->published_at?->toIso8601String(),
        ];
    }
}
