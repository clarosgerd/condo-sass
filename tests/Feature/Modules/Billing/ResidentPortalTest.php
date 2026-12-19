<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * I1 (web): el portal del residente en "Mis pagos". Ve sus unidades con la deuda, su estado de
 * cuenta y los recibos de sus abonos; nada de unidades ajenas ni de otro condominio.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    [$this->condominium, $this->other] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    app(EnsureSystemAccounts::class)->handle($this->other->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $charge = fn (Unit $unit, string $month, int $amount) => app(CreateCharge::class)->handle(Account::query()->where('code', 'EXPEN')->sole(), [
        'unit_id' => $unit->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
        'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
    ]);
    $pay = fn (Unit $unit, int $amount) => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Transfer, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse('2026-12-01'),
    ]);

    // Ana es dueña de A-101; Luis alquila A-102. Ana también vive en B-1 de otro condominio.
    [$this->a101, $this->a102, $this->anaPayment, $this->luisPayment] = ($this->inCondo)(function () use ($charge, $pay) {
        $a101 = Unit::factory()->create(['code' => 'A-101']);
        $a102 = Unit::factory()->create(['code' => 'A-102']);
        app(AddResident::class)->handle($a101, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true]);
        app(AddResident::class)->handle($a102, ['name' => 'Luis', 'email' => 'luis@demo.test', 'relation' => 'tenant', 'is_primary' => true]);
        foreach (['2026-10', '2026-11', '2026-12'] as $month) {
            $charge($a101, $month, 30_000);
            $charge($a102, $month, 20_000);
        }

        return [$a101, $a102, $pay($a101, 30_000), $pay($a102, 70_000)];
    });
    $this->b1 = $this->tenant->run($this->other->id, function () use ($charge) {
        $unit = Unit::factory()->create(['code' => 'B-1']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'tenant', 'is_primary' => true]);
        $charge($unit, '2026-12', 99_900);

        return $unit;
    });

    $this->ana = User::query()->where('email', 'ana@demo.test')->sole();
    // La web pide el correo verificado (en la invitación se verifica al registrarse).
    $this->ana->forceFill(['email_verified_at' => now()])->save();
    $this->as = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)
        ->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->condominium)->id]);
    $this->url = fn (string $path) => '/condominio/cobranza/mis-pagos'.$path;
});

it('ve solo sus unidades, con lo que deben hoy, y solo sus abonos', function () {
    ($this->as)($this->ana)->get(($this->url)(''))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/my-payments/index')
            ->has('my_units', 1)
            ->where('my_units.0', fn ($unit) => $unit['code'] === 'A-101'
                && $unit['debt'] === 60_000       // le faltan noviembre y diciembre
                && $unit['overdue'] === 60_000    // los dos ya vencieron (el 10)
                && $unit['months'] === 2
                && $unit['in_arrears'] === true   // tolerancia 1
                && $unit['balance'] === 60_000)
            ->has('payments', 1)
            ->where('payments.0.id', $this->anaPayment->id)
            ->where('payments.0.unit', 'A-101'));
});

it('en el otro condominio ve la unidad de allá', function () {
    ($this->as)($this->ana, $this->other)->get(($this->url)(''))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('my_units', 1)
            ->where('my_units.0.code', 'B-1')
            ->has('payments', 0));
});

it('ve el estado de cuenta de su unidad, en pantalla y en PDF', function () {
    ($this->as)($this->ana)->get(($this->url)('/estado-de-cuenta/'.$this->a101->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/statements/show')
            ->where('mode', 'resident')
            ->where('unit.code', 'A-101')
            ->where('statement.closing', 60_000));

    ($this->as)($this->ana)->get(($this->url)('/estado-de-cuenta/'.$this->a101->id.'/pdf'))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('no ve el estado de cuenta de otra unidad ni de otro condominio', function (Closure $unit) {
    $id = $unit($this);

    ($this->as)($this->ana)->get(($this->url)('/estado-de-cuenta/'.$id))->assertForbidden();
    ($this->as)($this->ana)->get(($this->url)('/estado-de-cuenta/'.$id.'/pdf'))->assertForbidden();
})->with([
    'la del vecino' => [fn ($test) => $test->a102->id],
    'la suya, pero de otro condominio' => [fn ($test) => $test->b1->id],
    'una que no existe' => [fn () => 999_999],
]);

it('baja el recibo de un abono suyo, no el de otro', function () {
    ($this->as)($this->ana)->get(($this->url)('/abonos/'.$this->anaPayment->id.'/recibo'))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    ($this->as)($this->ana)->get(($this->url)('/abonos/'.$this->luisPayment->id.'/recibo'))->assertForbidden();
});

it('quien ya no vive en la unidad deja de verla', function () {
    ($this->inCondo)(fn () => UnitResident::query()->where('unit_id', $this->a101->id)->update(['until' => '2026-12-15']));

    ($this->as)($this->ana)->get(($this->url)('/estado-de-cuenta/'.$this->a101->id))->assertForbidden();
    ($this->as)($this->ana)->get(($this->url)('/abonos/'.$this->anaPayment->id.'/recibo'))->assertForbidden();
});

it('la administración no entra por el portal a unidades que no son suyas', function () {
    $accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $accountant, CondominiumRole::Accountant);

    ($this->as)($accountant)->get(($this->url)('/estado-de-cuenta/'.$this->a101->id))->assertForbidden();
    ($this->as)($accountant)->get('/condominio/cobranza/estado-de-cuenta/'.$this->a101->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('mode', 'admin'));
});
