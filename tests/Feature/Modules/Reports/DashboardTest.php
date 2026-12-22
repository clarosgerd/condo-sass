<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RE1 (REP-01, REP-02): el panel muestra los indicadores del condominio activo que cada uno puede ver y,
 * si trabaja en varios condominios, una fila por cada uno. Lunes 21/12/2026, 09:00 en La Paz.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00', 'America/La_Paz')->utc());
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->condominium)->id, $callback);
    $this->member = function (CondominiumRole $role, ?Condominium $condominium = null): User {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium ?? $this->condominium, $user, $role);

        return $user;
    };
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->get = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)
        ->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->condominium)->id])->get(route('dashboard'));
    $this->keys = fn (User $user) => collect(($this->get)($user)->viewData('page')['props']['indicators'])
        ->flatMap(fn (array $group) => array_column($group['items'], 'key'))->all();

    [$this->a101, $this->b201] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'B-201'])]);
    ($this->in)(function () {
        $fee = Account::query()->where('code', SystemAccounts::CREDIT)->sole();
        $deposits = app(EnsureSystemAccounts::class)->onDemand(SystemAccounts::DEPOSITS);
        $charge = fn (Unit $unit, Account $account, int $amount, string $period, string $due) => app(CreateCharge::class)->handle($account, [
            'unit_id' => $unit->id, 'concept' => 'Expensas', 'amount' => $amount,
            'period' => CarbonImmutable::parse($period), 'due_date' => CarbonImmutable::parse($due),
        ]);
        $charge($this->a101, $fee, 50000, '2026-11-01', '2026-11-10');
        $charge($this->a101, $fee, 100000, '2026-12-01', '2026-12-10');
        $charge($this->b201, $fee, 100000, '2026-12-01', '2026-12-10');
        // La garantía de una reserva no cuenta como expensa en la cobranza del mes.
        $charge($this->b201, $deposits, 30000, '2026-12-01', '2026-12-30');
        app(RegisterPayment::class)->handle([
            'unit_id' => $this->b201->id, 'method' => PaymentMethod::Transfer, 'amount' => 100000, 'paid_on' => CarbonImmutable::parse('2026-12-15'),
        ], $this->admin->id);

        $point = AccessPoint::query()->create(['name' => 'Portón principal']);
        foreach ([null, now()] as $exited) {
            Visit::query()->create(['client_uuid' => (string) Str::uuid7(), 'document' => '777', 'entered_at' => now()->subHour(), 'exited_at' => $exited, 'access_point_id' => $point->id]);
        }
    });
});

it('la administración ve la cobranza, lo de hoy y lo pendiente, cada uno con su listado', function () {
    ($this->get)($this->admin)->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->where('indicators.0.key', 'money')
        ->where('indicators.0.items.0', [
            'key' => 'collected_month', 'group' => 'money', 'label' => 'Cobrado este mes', 'value' => 100000, 'format' => 'money',
            'hint' => '1 abono', 'href' => route('condominium.billing.payments.index'), 'tone' => 'neutral',
        ])
        ->where('indicators.0.items.1.value', 50)
        ->where('indicators.0.items.1.hint', 'Bs. 1.000,00 de Bs. 2.000,00')
        ->where('indicators.0.items.1.tone', 'warning')
        ->where('indicators.0.items.2.value', 150000)
        ->where('indicators.0.items.2.hint', '1 vivienda')
        ->where('indicators.0.items.2.tone', 'danger')
        ->where('indicators.1.key', 'today')
        ->where('indicators.1.items.0.key', 'visits_today')
        ->where('indicators.1.items.0.value', 2)
        ->where('indicators.1.items.0.hint', '1 sigue adentro')
        ->where('indicators.2.key', 'pending')
        ->missing('summary'));

    expect(($this->keys)($this->admin))->toBe([
        'collected_month', 'collection_rate', 'overdue_amount', 'expenses_month',
        'visits_today', 'restricted_today', 'reservations_today',
        'tasks_overdue', 'requests_unanswered', 'reservation_requests', 'reservations_awaiting_payment', 'deposits_to_close',
    ]);
});

it('cada rol ve solo lo que puede abrir; el residente y el guardia no ven indicadores', function () {
    expect(($this->keys)(($this->member)(CondominiumRole::Accountant)))->toBe(['collected_month', 'collection_rate', 'overdue_amount', 'expenses_month'])
        ->and(($this->keys)(($this->member)(CondominiumRole::Guard)))->toBe([])
        ->and(($this->keys)(($this->member)(CondominiumRole::Maintenance)))->toBe([]);

    $rosa = User::factory()->create(['email' => 'rosa@demo.test']);
    ($this->in)(fn () => app(AddResident::class)->handle($this->a101, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']));
    expect(($this->keys)($rosa))->toBe([]);
});

it('quien trabaja en varios condominios ve una fila por cada uno, con sus números', function () {
    $other = Condominium::factory()->create(['name' => 'Altos del Valle', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($other->id);
    app(AddMember::class)->handle($other, $this->admin, CondominiumRole::Accountant);
    $alone = ($this->member)(CondominiumRole::Admin);

    ($this->get)($this->admin)->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->has('summary', 2)
        ->where('summary.0.name', 'Altos del Valle')
        ->where('summary.0.collection_rate', null)
        ->where('summary.0.overdue_amount', 0)
        ->where('summary.0.pending', null)
        ->where('summary.0.active', false)
        ->where('summary.1.name', 'Torres del Sur')
        ->where('summary.1.collection_rate', 50)
        ->where('summary.1.overdue_amount', 150000)
        ->where('summary.1.pending', 0)
        ->where('summary.1.active', true)));

    ($this->get)($alone)->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('summary', [])));
});

it('sin condominio activo el panel no tiene indicadores', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('indicators', []));
});
