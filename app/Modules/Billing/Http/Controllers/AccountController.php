<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\CreateAccount;
use App\Modules\Billing\Actions\DeleteAccount;
use App\Modules\Billing\Actions\UpdateAccount;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Http\Requests\AccountRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LateFeeRule;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * E1 (BIL-01): catálogo de cuentas del condominio activo. La autorización va en cada ruta (`can:`).
 */
final class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, [
            'code' => 'code',
            'name' => 'name',
            'type' => 'type',
        ], defaultSort: 'code');
        $type = AccountType::tryFrom((string) $request->query('type', ''));

        $query = Account::query()
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            // Las de sistema primero.
            ->orderByDesc('is_system');

        $listing->search($query, ['code', 'name']);
        $listing->sort($query)->orderBy('id');

        return Inertia::render('condominium/billing/accounts/index', [
            'accounts' => $listing->paginate($query)->through(fn (Account $account) => [
                ...$this->present($account),
                'can_update' => Gate::allows('update', $account),
            ]),
            'filters' => [...$listing->filters(), 'type' => $type?->value],
            'types' => self::types(),
            'can' => ['create' => Gate::allows('create', Account::class), 'import' => Gate::allows('import', Account::class)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/billing/accounts/create', ['types' => self::types()]);
    }

    public function store(AccountRequest $request, CreateAccount $create): RedirectResponse
    {
        $account = $create->handle($request->accountData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cuenta :code creada.', ['code' => $account->code])]);

        return to_route('condominium.billing.accounts.index');
    }

    public function edit(Account $account): Response
    {
        return Inertia::render('condominium/billing/accounts/edit', [
            'account' => $this->present($account),
            'types' => self::types(),
            'can' => ['delete' => Gate::allows('delete', $account), 'late_fee' => Gate::allows('update', LateFeeRule::class)],
            // H2: la regla de mora de la cuenta y a qué cuentas puede ir la multa.
            'late_fee_rule' => self::presentRule(LateFeeRule::query()->where('account_id', $account->id)->first()),
            'fee_accounts' => Account::query()
                ->where('type', AccountType::Income)->where('is_active', true)->whereKeyNot($account->id)
                ->whereNotIn('id', LateFeeRule::query()->select('account_id'))
                ->orderBy('code')->get()
                ->map(fn (Account $fee) => ['value' => $fee->id, 'label' => $fee->code.' · '.$fee->name])->values(),
            'fee_types' => array_map(fn (LateFeeType $type) => ['value' => $type->value, 'label' => $type->label()], LateFeeType::cases()),
            'is_fee_account' => LateFeeRule::query()->where('fee_account_id', $account->id)->exists(),
        ]);
    }

    /**
     * @return array{fee_account_id: int, grace_days: int, type: string, value: string, is_active: bool}|null
     */
    private static function presentRule(?LateFeeRule $rule): ?array
    {
        return $rule === null ? null : [
            'fee_account_id' => $rule->fee_account_id,
            'grace_days' => $rule->grace_days,
            'type' => $rule->type->value,
            // Como se escribe: "50.00" o "2.50".
            'value' => number_format($rule->value / 100, 2, '.', ''),
            'is_active' => $rule->is_active,
        ];
    }

    public function update(AccountRequest $request, Account $account, UpdateAccount $update): RedirectResponse
    {
        /** @var array{code?: string, name: string, type?: string, is_active?: bool, due_day?: int} $data */
        $data = $request->validated();
        $update->handle($account, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cuenta actualizada.')]);

        return to_route('condominium.billing.accounts.index');
    }

    public function destroy(Account $account, DeleteAccount $delete): RedirectResponse
    {
        $delete->handle($account);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cuenta :code borrada.', ['code' => $account->code])]);

        return to_route('condominium.billing.accounts.index');
    }

    /**
     * @return array{id: int, code: string, name: string, type: string, type_label: string, is_system: bool, is_active: bool, due_day: int}
     */
    private function present(Account $account): array
    {
        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'type' => $account->type->value,
            'type_label' => $account->type->label(),
            'is_system' => $account->is_system,
            'is_active' => $account->is_active,
            'due_day' => $account->due_day,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function types(): array
    {
        return array_map(fn (AccountType $type) => ['value' => $type->value, 'label' => $type->label()], AccountType::cases());
    }
}
