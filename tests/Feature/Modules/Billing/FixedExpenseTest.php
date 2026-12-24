<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * EG2 (EGR-04): gastos fijos y su carga mensual, revisada y confirmada por la administración.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->services, $this->staff, $this->income, $this->closed, $this->cleaning, $this->gone] = ($this->inCondo)(fn () => [
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'SEGU', 'name' => 'Seguridad', 'type' => AccountType::Expense]),
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'VIEJA', 'name' => 'Cuenta cerrada', 'type' => AccountType::Expense, 'is_active' => false]),
        Supplier::query()->create(['name' => 'Limpiezas Illimani']),
        Supplier::query()->create(['name' => 'Ya no trabaja', 'is_active' => false]),
    ]);

    $this->template = fn (array $data = []) => ($this->inCondo)(fn () => ExpenseTemplate::query()->create([
        'account_id' => $this->staff->id, 'description' => 'Sueldo de portería', 'amount' => 320_000,
        'method' => ExpenseMethod::Transfer, 'day' => 5, 'is_active' => true, ...$data,
    ]));
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);
        $this->actor = $user;

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->valid = fn (array $data = []) => [
        'account_id' => $this->services->id, 'supplier_id' => $this->cleaning->id, 'description' => 'Servicio de limpieza',
        'amount' => '1500', 'method' => 'transfer', 'day' => '5', 'is_active' => '1', ...$data,
    ];
});

describe('gastos fijos', function () {
    it('se cargan, se editan y se listan con el total del mes', function () {
        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos', ($this->valid)())
            ->assertRedirect('/condominio/cobranza/egresos/fijos');

        $template = ($this->inCondo)(fn () => ExpenseTemplate::query()->sole());
        expect($template->amount)->toBe(150_000)
            ->and($template->supplier_id)->toBe($this->cleaning->id)
            ->and($template->day)->toBe(5)
            ->and($template->is_active)->toBeTrue();

        $this->actingAs($this->actor)->put("/condominio/cobranza/egresos/fijos/{$template->id}", ($this->valid)(['amount' => '1650.50', 'day' => '31', 'is_active' => null]))
            ->assertRedirect('/condominio/cobranza/egresos/fijos');
        expect($template->refresh()->amount)->toBe(165_050)
            ->and($template->day)->toBe(31)
            ->and($template->is_active)->toBeFalse();

        ($this->template)();

        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos')
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/fixed/index')
                ->has('templates', 2)
                ->where('templates.0.description', 'Sueldo de portería')
                ->where('templates.1.is_active', false)
                ->where('monthly_total', 320_000)
                ->where('pending', 1)
                ->where('period', '2026-12')
                ->where('can.manage', true));
    });

    it('exige una cuenta de egreso activa y un proveedor activo', function (array $data, string $field) {
        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos', ($this->valid)($data))
            ->assertSessionHasErrors($field);

        expect(($this->inCondo)(fn () => ExpenseTemplate::query()->count()))->toBe(0);
    })->with([
        'cuenta de ingreso' => [fn () => ['account_id' => $this->income->id], 'account_id'],
        'cuenta inactiva' => [fn () => ['account_id' => $this->closed->id], 'account_id'],
        'proveedor inactivo' => [fn () => ['supplier_id' => $this->gone->id], 'supplier_id'],
        'proveedor inexistente' => [fn () => ['supplier_id' => 999_999], 'supplier_id'],
        'monto cero' => [['amount' => '0'], 'amount'],
        'día 32' => [['day' => '32'], 'day'],
        'forma de pago rara' => [['method' => 'bitcoin'], 'method'],
    ]);

    it('al editar conserva la cuenta y el proveedor que se desactivaron después', function () {
        $template = ($this->template)(['account_id' => $this->services->id, 'supplier_id' => $this->cleaning->id]);
        ($this->inCondo)(function () {
            $this->services->update(['is_active' => false]);
            $this->cleaning->update(['is_active' => false]);
        });

        ($this->as)(CondominiumRole::Admin)->get("/condominio/cobranza/egresos/fijos/{$template->id}/editar")
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/fixed/edit')
                ->where('accounts', fn ($accounts) => collect($accounts)->pluck('value')->contains($this->services->id))
                ->where('suppliers', fn ($suppliers) => collect($suppliers)->pluck('value')->contains($this->cleaning->id)));

        $this->actingAs($this->actor)->put("/condominio/cobranza/egresos/fijos/{$template->id}", ($this->valid)(['amount' => '1800']))
            ->assertSessionHasNoErrors();
        expect($template->refresh()->amount)->toBe(180_000);
    });

    it('al eliminar uno, sus egresos quedan sin la referencia', function () {
        $template = ($this->template)();
        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $template->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->actor)->delete("/condominio/cobranza/egresos/fijos/{$template->id}")
            ->assertRedirect('/condominio/cobranza/egresos/fijos');

        $expense = ($this->inCondo)(fn () => Expense::query()->sole());
        expect($expense->template_id)->toBeNull()
            ->and($expense->period?->toDateString())->toBe('2026-12-01')
            ->and(($this->inCondo)(fn () => ExpenseTemplate::query()->count()))->toBe(0);
    });
});

describe('carga del mes', function () {
    it('propone los activos con su fecha en el mes, sin pasar de hoy', function () {
        ($this->template)(['day' => 5]);
        ($this->template)(['description' => 'Luz', 'account_id' => $this->services->id, 'amount' => 38_500, 'day' => 20]);
        ($this->template)(['description' => 'Jardinería', 'is_active' => false]);

        ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/egresos/fijos/cargar')
            ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/fixed/load')
                ->where('period', '2026-12')
                ->where('today', '2026-12-16')
                ->has('proposals', 2)
                ->where('proposals.0.description', 'Sueldo de portería')
                ->where('proposals.0.spent_on', '2026-12-05')
                ->where('proposals.0.expense', null)
                ->where('proposals.1.description', 'Luz')
                ->where('proposals.1.spent_on', '2026-12-16'));

        // Un mes pasado: el día tal cual, o el último si el mes es más corto.
        ($this->template)(['description' => 'Fin de mes', 'day' => 31]);
        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/cargar?period=2026-11')
            ->assertInertia(fn (Assert $page) => $page->where('period', '2026-11')
                ->where('proposals.1.spent_on', '2026-11-20')
                ->where('proposals.2.description', 'Fin de mes')
                ->where('proposals.2.spent_on', '2026-11-30'));

        // Un mes futuro o mal escrito vuelve al actual.
        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/cargar?period=2027-01')
            ->assertInertia(fn (Assert $page) => $page->where('period', '2026-12'));
        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/cargar?period=diciembre')
            ->assertInertia(fn (Assert $page) => $page->where('period', '2026-12'));
    });

    it('confirma los elegidos con el monto y la fecha revisados', function () {
        $staff = ($this->template)(['supplier_id' => $this->cleaning->id]);
        $light = ($this->template)(['description' => 'Luz', 'account_id' => $this->services->id, 'amount' => 38_500, 'day' => 8]);
        ($this->template)(['description' => 'Jardinería', 'amount' => 20_000]);

        ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-11',
            'items' => [
                ['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-02'],
                ['template_id' => $light->id, 'amount' => '412,30', 'spent_on' => '2026-11-08'],
            ],
        ])->assertRedirect('/condominio/cobranza/egresos/fijos/cargar?period=2026-11')
            ->assertInertiaFlash('toast.message', 'Se cargaron 2 gastos fijos.');

        $expenses = ($this->inCondo)(fn () => Expense::query()->orderBy('number')->get());
        expect($expenses)->toHaveCount(2)
            ->and($expenses[0]->template_id)->toBe($staff->id)
            ->and($expenses[0]->period?->toDateString())->toBe('2026-11-01')
            ->and($expenses[0]->spent_on->toDateString())->toBe('2026-12-02')
            ->and($expenses[0]->description)->toBe('Sueldo de portería')
            ->and($expenses[0]->account_id)->toBe($this->staff->id)
            ->and($expenses[0]->supplier_id)->toBe($this->cleaning->id)
            ->and($expenses[0]->method)->toBe(ExpenseMethod::Transfer)
            ->and($expenses[0]->recorded_by)->toBe($this->actor->id)
            ->and($expenses[1]->amount)->toBe(41_230);

        // La plantilla no cambia con el monto ajustado.
        expect($light->refresh()->amount)->toBe(38_500);

        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/cargar?period=2026-11')
            ->assertInertia(fn (Assert $page) => $page
                ->where('proposals.0.description', 'Jardinería')
                ->where('proposals.0.expense', null)
                ->where('proposals.1.expense.number', $expenses[0]->label())
                ->where('proposals.2.description', 'Luz')
                ->where('proposals.2.expense.amount', 41_230));
    });

    it('no carga dos veces el mismo mes, salvo que se anule', function () {
        $staff = ($this->template)();
        $post = fn () => $this->actingAs($this->actor)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
        ]);

        ($this->as)(CondominiumRole::Admin);
        $post()->assertSessionHasNoErrors();
        $post()->assertSessionHasErrors(['items.0.template_id' => 'Sueldo de portería: ese gasto fijo ya está cargado en el mes.']);
        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(1);

        ($this->inCondo)(fn () => app(VoidExpense::class)->handle(Expense::query()->sole(), 'Monto equivocado'));
        $post()->assertSessionHasNoErrors();
        expect(($this->inCondo)(fn () => Expense::query()->whereNull('voided_at')->count()))->toBe(1);

        // Y la base lo impide aunque se saltee la acción.
        expect(fn () => ($this->inCondo)(fn () => Expense::query()->create([
            'number' => 99, 'account_id' => $this->staff->id, 'template_id' => $staff->id, 'period' => '2026-12-01',
            'spent_on' => '2026-12-05', 'description' => 'Duplicado', 'amount' => 1, 'method' => ExpenseMethod::Cash,
            'treasury_id' => Treasuries::cash()->id,
        ])))->toThrow(UniqueConstraintViolationException::class);
    });

    it('es todo o nada: si uno falla, no se carga ninguno', function () {
        $staff = ($this->template)();
        $off = ($this->template)(['description' => 'Jardinería', 'is_active' => false]);

        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12',
            'items' => [
                ['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05'],
                ['template_id' => $off->id, 'amount' => '200', 'spent_on' => '2026-12-05'],
            ],
        ])->assertSessionHasErrors('items.1.template_id');

        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(0);
    });

    it('si la cuenta del gasto fijo se desactivó, avisa en esa fila', function () {
        $staff = ($this->template)();
        ($this->inCondo)(fn () => $this->staff->update(['is_active' => false]));

        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
        ])->assertSessionHasErrors('items.0.template_id');

        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(0);
    });

    it('valida el mes, los montos y las fechas', function (array $payload, string $field) {
        $staff = ($this->template)();
        $item = ['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05'];

        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [[...$item, ...$payload['item'] ?? []]], ...$payload['root'] ?? [],
        ])->assertSessionHasErrors($field);

        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(0);
    })->with([
        'mes futuro' => [['root' => ['period' => '2027-01']], 'period'],
        'sin elegir' => [['root' => ['items' => []]], 'items'],
        'fecha futura' => [['item' => ['spent_on' => '2026-12-17']], 'items.0.spent_on'],
        'monto cero' => [['item' => ['amount' => '0']], 'items.0.amount'],
        'monto mal escrito' => [['item' => ['amount' => 'mil']], 'items.0.amount'],
        'gasto fijo inexistente' => [['item' => ['template_id' => 999_999]], 'items.0.template_id'],
    ]);

    it('un egreso suelto no choca con los gastos fijos', function () {
        $staff = ($this->template)();
        ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
            'account_id' => $this->staff->id, 'spent_on' => CarbonImmutable::parse('2026-12-05'), 'description' => 'Sueldo de portería',
            'amount' => 320_000, 'method' => ExpenseMethod::Transfer,
        ]));

        ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
        ])->assertSessionHasNoErrors();

        expect(($this->inCondo)(fn () => Expense::query()->count()))->toBe(2);
    });
});

describe('panel', function () {
    it('avisa los gastos fijos que faltan cargar en el mes', function () {
        $indicator = fn () => collect($this->actingAs($this->actor)->get('/dashboard')->viewData('page')['props']['indicators'])
            ->flatMap(fn (array $group) => $group['items'])->firstWhere('key', 'fixed_expenses_pending');

        ($this->as)(CondominiumRole::Admin);
        expect($indicator())->toBeNull();

        $staff = ($this->template)();
        ($this->template)(['description' => 'Luz', 'account_id' => $this->services->id]);
        ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
            'account_id' => $this->staff->id, 'spent_on' => CarbonImmutable::parse('2026-12-05'), 'description' => 'Sueldo',
            'amount' => 320_000, 'method' => ExpenseMethod::Transfer, 'template_id' => $staff->id, 'period' => CarbonImmutable::parse('2026-12-01'),
        ]));

        expect($indicator())->toMatchArray(['value' => 1, 'tone' => 'warning'])
            ->and($indicator()['href'])->toEndWith('/condominio/cobranza/egresos/fijos/cargar?period=2026-12');

        // El directorio no carga egresos: no lo ve.
        ($this->as)(CondominiumRole::Board);
        expect($indicator())->toBeNull();
    });
});

describe('permisos y aislamiento', function () {
    it('el directorio ve los gastos fijos pero no los cambia ni los carga', function () {
        $staff = ($this->template)();

        ($this->as)(CondominiumRole::Board)->get('/condominio/cobranza/egresos/fijos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', false)->where('can.load', false));
        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/nuevo')->assertForbidden();
        $this->actingAs($this->actor)->post('/condominio/cobranza/egresos/fijos', ($this->valid)())->assertForbidden();
        $this->actingAs($this->actor)->get("/condominio/cobranza/egresos/fijos/{$staff->id}/editar")->assertForbidden();
        $this->actingAs($this->actor)->delete("/condominio/cobranza/egresos/fijos/{$staff->id}")->assertForbidden();
        $this->actingAs($this->actor)->get('/condominio/cobranza/egresos/fijos/cargar')->assertForbidden();
        $this->actingAs($this->actor)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $staff->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
        ])->assertForbidden();

        ($this->as)(CondominiumRole::Owner)->get('/condominio/cobranza/egresos/fijos')->assertForbidden();
    });

    it('no se ven ni se cargan gastos fijos de otro condominio', function () {
        $other = Condominium::factory()->create();
        app(EnsureSystemAccounts::class)->handle($other->id);
        $foreign = $this->tenant->run($other->id, fn () => ExpenseTemplate::query()->create([
            'account_id' => Account::factory()->create(['type' => AccountType::Expense])->id, 'description' => 'Ajeno',
            'amount' => 1_000, 'method' => ExpenseMethod::Cash, 'day' => 1, 'is_active' => true,
        ]));

        ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/egresos/fijos')
            ->assertInertia(fn (Assert $page) => $page->has('templates', 0));
        $this->actingAs($this->actor)->get("/condominio/cobranza/egresos/fijos/{$foreign->id}/editar")->assertNotFound();
        $this->actingAs($this->actor)->post('/condominio/cobranza/egresos/fijos/cargar', [
            'period' => '2026-12', 'items' => [['template_id' => $foreign->id, 'amount' => '10', 'spent_on' => '2026-12-05']],
        ])->assertSessionHasErrors('items.0.template_id');

        expect(DB::table('expenses')->count())->toBe(0);
    });
});
