<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RE5: un egreso aplicado a una tarea (EGR-06) y el sueldo de una persona del personal como gasto
 * fijo (PER-10).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->organization = Organization::factory()->create();
    [$this->condominium, $this->other] = Condominium::factory()->count(2)->create(['organization_id' => $this->organization->id, 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->condominium)->id, $callback);

    foreach ([$this->condominium, $this->other] as $condominium) {
        app(EnsureSystemAccounts::class)->handle($condominium->id);
        app(EnsureDefaultCatalogs::class)->handle($condominium->id);
    }

    $this->account = ($this->in)(fn () => Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]));
    $this->task = fn (string $title, ?Condominium $condominium = null): Task => ($this->in)(fn () => app(SaveTask::class)->handle(null, [
        'title' => $title, 'description' => null, 'priority' => TaskPriority::Medium,
        'category_id' => TaskCategory::query()->where('name', 'Ascensores')->sole()->id,
        'location_id' => null, 'assignee_id' => null, 'due_date' => null, 'notes' => null,
    ]), $condominium);
    $this->person = function (string $name, ?Condominium $condominium = null, bool $active = true): StaffMember {
        $member = new StaffMember(['name' => $name, 'position' => 'security', 'is_active' => $active]);
        $member->forceFill(['organization_id' => $this->organization->id])->save();
        ($this->in)(function () use ($member): void {
            $assignment = new StaffAssignment(['position' => 'security', 'starts_on' => '2026-01-01']);
            $assignment->forceFill(['staff_member_id' => $member->id, 'organization_id' => $this->organization->id])->save();
        }, $condominium);

        return $member;
    };
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->expense = fn (array $data = []) => [
        'account_id' => $this->account->id, 'spent_on' => '2026-12-15', 'description' => 'Repuesto del ascensor',
        'amount' => '850', 'method' => 'cash', ...$data,
    ];
});

it('aplica un egreso a una tarea y la tarea muestra lo gastado', function () {
    $elevator = ($this->task)('Ruido en el ascensor');
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/cobranza/egresos/nuevo?task='.$elevator->id)
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/expenses/create')
            ->where('task_id', $elevator->id)
            ->where('tasks.0.label', $elevator->label().' · Ruido en el ascensor'));

    $admin->post('/condominio/cobranza/egresos', ($this->expense)(['task_id' => $elevator->id]))->assertSessionHasNoErrors();
    $admin->post('/condominio/cobranza/egresos', ($this->expense)(['task_id' => $elevator->id, 'amount' => '150']))->assertSessionHasNoErrors();
    $expense = ($this->in)(fn () => Expense::query()->orderBy('id')->firstOrFail());

    $admin->get("/condominio/cobranza/egresos/{$expense->id}")
        ->assertInertia(fn (Assert $page) => $page->where('expense.task.title', 'Ruido en el ascensor')->where('expense.task.can_view', true));
    $admin->get("/condominio/tareas/{$elevator->id}")
        ->assertInertia(fn (Assert $page) => $page->where('expenses.total', 100_000)->has('expenses.expenses', 2)->where('expenses.can_add', true));

    // Quien la tiene asignada pero no ve los egresos no ve lo gastado.
    $worker = ($this->as)(CondominiumRole::Maintenance);
    ($this->in)(fn () => $elevator->forceFill(['assignee_id' => auth()->id()])->save());
    $worker->get("/condominio/tareas/{$elevator->id}")
        ->assertInertia(fn (Assert $page) => $page->where('expenses', null));
});

it('no acepta tareas ni personas de otro condominio', function () {
    $foreign = ($this->task)('De otro', $this->other);
    $outsider = ($this->person)('Persona de otro', $this->other);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->post('/condominio/cobranza/egresos', ($this->expense)(['task_id' => $foreign->id]))->assertSessionHasErrors('task_id');
    $admin->post('/condominio/cobranza/egresos', ($this->expense)(['staff_member_id' => $outsider->id]))->assertSessionHasErrors('staff_member_id');
    expect(($this->in)(fn () => Expense::query()->count()))->toBe(0);
});

it('el sueldo de una persona va en el gasto fijo y pasa a cada egreso del mes', function () {
    $juan = ($this->person)('Juan Quispe');
    ($this->person)('Ya no trabaja', active: false);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/cobranza/egresos/fijos/nuevo')
        ->assertInertia(fn (Assert $page) => $page->has('staff', 1)->where('staff.0.label', 'Juan Quispe · Guardia'));

    $admin->post('/condominio/cobranza/egresos/fijos', [
        'account_id' => $this->account->id, 'staff_member_id' => $juan->id, 'description' => 'Sueldo de portería',
        'amount' => '3200', 'method' => 'transfer', 'day' => '5', 'is_active' => '1',
    ])->assertSessionHasNoErrors();
    $template = ($this->in)(fn () => ExpenseTemplate::query()->sole());
    expect($template->staff_member_id)->toBe($juan->id);

    // Aunque después deje de estar activa, el sueldo del mes se carga igual.
    $juan->forceFill(['is_active' => false])->save();
    $admin->post('/condominio/cobranza/egresos/fijos/cargar', [
        'period' => '2026-12', 'items' => [['template_id' => $template->id, 'amount' => '3200', 'spent_on' => '2026-12-05']],
    ])->assertSessionHasNoErrors();
    $expense = ($this->in)(fn () => Expense::query()->sole());

    expect($expense->staff_member_id)->toBe($juan->id);
    $admin->get("/condominio/cobranza/egresos/{$expense->id}")
        ->assertInertia(fn (Assert $page) => $page->where('expense.staff_member', 'Juan Quispe · Guardia'));
    $admin->get('/condominio/cobranza/egresos/fijos')
        ->assertInertia(fn (Assert $page) => $page->where('templates.0.staff_member', 'Juan Quispe · Guardia'));
});
