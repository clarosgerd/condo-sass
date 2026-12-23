<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PR1 (PRE-01, PRE-02): el presupuesto anual por cuenta, su aprobación por el directorio y la
 * reformulación.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    [$this->condominium, $this->other] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->condominium)->id, $callback);

    foreach ([$this->condominium, $this->other] as $condominium) {
        app(EnsureSystemAccounts::class)->handle($condominium->id);
    }

    [$this->expen, $this->services, $this->garan, $this->closed] = ($this->in)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'GARAN', 'name' => 'Garantías', 'type' => AccountType::Custody]),
        Account::factory()->create(['code' => 'VIEJA', 'name' => 'Cuenta cerrada', 'type' => AccountType::Expense, 'is_active' => false]),
    ]);
    $this->foreign = ($this->in)(fn () => Account::factory()->create(['code' => 'SERV', 'name' => 'De otro', 'type' => AccountType::Expense]), $this->other);

    $this->users = [];
    $this->as = function (CondominiumRole $role) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create();
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->url = fn (int $year, string $action = '') => '/condominio/cobranza/presupuestos/'.$year.($action === '' ? '' : '/'.$action);
    $this->months = fn (string $amount) => array_fill(0, 12, $amount);
    $this->save = fn (int $year, array $lines, CondominiumRole $role = CondominiumRole::Admin) => ($this->as)($role)->put(($this->url)($year), [
        'lines' => $lines, 'notes' => 'Con aumento de la expensa en marzo.',
    ]);
    $this->valid = fn () => [
        ['account_id' => $this->expen->id, 'amounts' => ($this->months)('4000')],
        ['account_id' => $this->services->id, 'amounts' => ['500', '500', '', '', '', '', '', '', '', '', '', '600.50']],
    ];
    $this->budgets = fn () => ($this->in)(fn () => Budget::query()->orderBy('version')->get());
    $this->props = function (int $year, CondominiumRole $role = CondominiumRole::Admin): array {
        $props = [];
        ($this->as)($role)->get(($this->url)($year))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('condominium/billing/budgets/show');
                $props = $page->toArray()['props'];
            });

        return $props;
    };
});

it('la administración lo carga, el directorio lo aprueba y rige', function () {
    ($this->save)(2027, ($this->valid)())->assertSessionHasNoErrors()->assertRedirect(($this->url)(2027));

    $budget = ($this->budgets)()->sole();
    expect($budget->status)->toBe(BudgetStatus::Draft)
        ->and($budget->year)->toBe(2027)
        ->and(($this->in)(fn () => $budget->load('lines')->amounts()))->toBe([
            $this->expen->id => array_fill(0, 12, 400_000),
            $this->services->id => [50_000, 50_000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 60_050],
        ])
        // Los meses en cero no guardan fila.
        ->and(($this->in)(fn () => $budget->lines()->count()))->toBe(15);

    // El directorio no lo cambia ni lo aprueba en borrador; la administración no lo aprueba.
    ($this->save)(2027, ($this->valid)(), CondominiumRole::Board)->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'aprobar'))->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'))->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'aprobar'))->assertForbidden();
    ($this->save)(2027, ($this->valid)())->assertSessionHasErrors('lines');

    expect(($this->props)(2027, CondominiumRole::Board)['can'])->toMatchArray(['edit' => false, 'review' => true]);
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'aprobar'))->assertSessionHasNoErrors();

    $budget = ($this->budgets)()->sole();
    expect($budget->status)->toBe(BudgetStatus::Approved)
        ->and($budget->approved_by)->toBe($this->users['board']->id);

    $props = ($this->props)(2027, CondominiumRole::Board);
    expect($props['approved']['version'])->toBe(1)
        ->and($props['open'])->toBeNull()
        ->and($props['can'])->toMatchArray(['edit' => false, 'reformulate' => false, 'review' => false])
        ->and(($this->props)(2027, CondominiumRole::Accountant)['can']['reformulate'])->toBeTrue();
});

it('el directorio lo observa con motivo y vuelve a la administración', function () {
    ($this->save)(2027, ($this->valid)());
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'));
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'observar'), ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'observar'), ['reason' => 'Falta el seguro del edificio.'])->assertSessionHasNoErrors();

    $budget = ($this->budgets)()->sole();
    expect($budget->status)->toBe(BudgetStatus::Observed)->and($budget->observation)->toBe('Falta el seguro del edificio.');

    // Se corrige y se manda de nuevo.
    ($this->save)(2027, ($this->valid)())->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'))->assertSessionHasNoErrors();
    expect(($this->budgets)()->sole()->status)->toBe(BudgetStatus::Submitted);
});

it('reformular abre una versión nueva y el aprobado rige hasta que se apruebe', function () {
    ($this->save)(2027, ($this->valid)());
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'));
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'aprobar'));

    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'reformular'))->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'reformular'))->assertSessionHasErrors('budget');
    [$first, $second] = ($this->budgets)()->all();
    expect($second->version)->toBe(2)->and($second->status)->toBe(BudgetStatus::Draft)
        ->and(($this->in)(fn () => $second->lines()->count()))->toBe(15);

    ($this->save)(2027, [['account_id' => $this->expen->id, 'amounts' => ($this->months)('4400')]])->assertSessionHasNoErrors();
    $props = ($this->props)(2027);
    expect($props['approved']['amounts'][$this->expen->id][0])->toBe(400_000)
        ->and($props['open']['amounts'][$this->expen->id][0])->toBe(440_000)
        ->and($props['open']['amounts'])->not->toHaveKey($this->services->id);

    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'));
    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'aprobar'))->assertSessionHasNoErrors();

    expect(($this->budgets)()->pluck('status')->all())->toBe([BudgetStatus::Superseded, BudgetStatus::Approved])
        ->and(($this->props)(2027)['versions'])->toHaveCount(2);

    // Un borrador de reformulación se descarta y queda el aprobado.
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'reformular'));
    ($this->as)(CondominiumRole::Admin)->delete(($this->url)(2027, 'borrador'))->assertRedirect(($this->url)(2027));
    expect(($this->budgets)()->pluck('status')->all())->toBe([BudgetStatus::Superseded, BudgetStatus::Approved]);
});

it('solo acepta cuentas de ingreso y egreso activas del condominio, y años cercanos', function () {
    foreach ([$this->garan, $this->closed, $this->foreign] as $account) {
        ($this->save)(2027, [['account_id' => $account->id, 'amounts' => ($this->months)('100')]])->assertSessionHasErrors('lines');
    }

    ($this->save)(2027, [['account_id' => $this->expen->id, 'amounts' => ['100']]])->assertSessionHasErrors('lines.0.amounts');
    ($this->save)(2027, [['account_id' => $this->expen->id, 'amounts' => ($this->months)('-5')]])->assertSessionHasErrors('lines.0.amounts.0');
    ($this->save)(2029, ($this->valid)())->assertSessionHasErrors('year');
    ($this->save)(2024, ($this->valid)())->assertSessionHasErrors('year');
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'))->assertNotFound();

    // Vacío se guarda, pero no se manda.
    ($this->save)(2026, [])->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2026, 'enviar'))->assertSessionHasErrors('budget');
    expect(($this->budgets)())->toHaveCount(1);
});

it('propone lo del año anterior, lo real y lo que emiten las tarifas', function () {
    [$a101, $a102] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'A-102'])]);
    ($this->in)(function () use ($a101) {
        app(SaveAccountRate::class)->handle($this->expen, [
            'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Fixed,
            'amount' => 30_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);
        app(SaveAccountRate::class)->handle($this->expen, [
            'effective_from' => CarbonImmutable::parse('2027-03-01'), 'method' => RateMethod::Fixed,
            'amount' => 33_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);
        app(CreateCharge::class)->handle($this->expen, [
            'unit_id' => $a101->id, 'concept' => 'Expensa', 'amount' => 30_000,
            'period' => CarbonImmutable::parse('2026-11-01'), 'due_date' => CarbonImmutable::parse('2026-11-10'),
        ]);
        app(RegisterPayment::class)->handle(['unit_id' => $a101->id, 'method' => PaymentMethod::Cash, 'amount' => 30_000, 'paid_on' => CarbonImmutable::parse('2026-11-05')]);
        app(RegisterExpense::class)->handle([
            'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse('2026-11-09'), 'description' => 'Luz',
            'amount' => 12_000, 'method' => ExpenseMethod::Transfer,
        ]);
    });
    ($this->save)(2026, ($this->valid)());

    $suggestions = ($this->props)(2027)['suggestions'];

    expect($suggestions['previous'][$this->expen->id])->toBe(array_fill(0, 12, 400_000))
        ->and($suggestions['actual'][$this->expen->id][10])->toBe(30_000)
        ->and($suggestions['actual'][$this->services->id][10])->toBe(12_000)
        // Dos viviendas: Bs. 600 hasta febrero y Bs. 660 desde marzo.
        ->and($suggestions['rates'][$this->expen->id])->toBe([60_000, 60_000, ...array_fill(0, 10, 66_000)])
        ->and($suggestions['rates'])->not->toHaveKey($this->services->id);
});

it('el panel avisa al directorio y a la administración', function () {
    ($this->save)(2027, ($this->valid)());
    ($this->as)(CondominiumRole::Admin)->post(($this->url)(2027, 'enviar'));

    $indicators = fn (CondominiumRole $role) => collect(($this->as)($role)->get('/dashboard')->viewData('page')['props']['indicators'])
        ->flatMap(fn (array $group) => $group['items'])->pluck('key')->all();
    expect($indicators(CondominiumRole::Board))->toContain('budget_to_approve')
        ->and($indicators(CondominiumRole::Admin))->not->toContain('budget_to_approve');

    ($this->as)(CondominiumRole::Board)->post(($this->url)(2027, 'observar'), ['reason' => 'Revisar la luz.']);
    expect($indicators(CondominiumRole::Admin))->toContain('budget_observed');
});

it('lo ven quienes ven la cobranza', function (CondominiumRole $role, int $status) {
    ($this->save)(2027, ($this->valid)());
    ($this->as)($role)->get('/condominio/cobranza/presupuestos')->assertStatus($status);
})->with([
    'contador' => [CondominiumRole::Accountant, 200],
    'directorio' => [CondominiumRole::Board, 200],
    'propietario' => [CondominiumRole::Owner, 403],
    'guardia' => [CondominiumRole::Guard, 403],
]);
