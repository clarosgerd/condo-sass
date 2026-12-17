<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use App\Modules\Billing\Models\UnitRateOverride;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * E3 (BIL-02): tarifas por cuenta con vigencia mensual y ajustes por vivienda.
 */

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 16));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->shop] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '40']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '35.5']),
        Unit::factory()->create(['code' => 'L-1', 'type' => UnitType::Commercial, 'aliquot' => null]),
    ]);
    // No cobran: área común e inactiva.
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]));
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'Z-9', 'is_active' => false]));

    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('guarda una tarifa por alícuota y muestra lo que paga cada unidad', function () {
    $as = ($this->as)(CondominiumRole::Accountant);

    $as->put("/condominio/cobranza/tarifas/{$this->expen->id}", [
        'effective_from' => '2026-12', 'method' => 'aliquot', 'amount' => '4000,00',
    ])->assertRedirect("/condominio/cobranza/tarifas/{$this->expen->id}?mes=2026-12");

    $as->get("/condominio/cobranza/tarifas/{$this->expen->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/rates/show')
            ->where('rate.method', 'aliquot')
            ->where('rate.amount', 400_000)
            ->where('rate.amount_input', '4000.00')
            ->where('units', fn ($units) => collect($units)->pluck('code')->all() === ['A-101', 'A-102', 'L-1'])
            ->where('units.0.amount', 160_000)
            ->where('units.1.amount', 142_000)
            ->where('units.2.amount', null)
            ->where('totals.amount', 302_000)
            ->where('totals.without_amount', 1)
            ->where('totals.aliquot', '75.50000')
            ->where('can.manage', true));
});

it('fijo y por tipo, con ajustes que se pueden quitar', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $url = "/condominio/cobranza/tarifas/{$this->expen->id}";

    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '150', 'overrides' => [$this->a102->id => '75.5', $this->shop->id => '']]);
    $as->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('units.0.amount', 15_000)
        ->where('units.1.calculated', 15_000)
        ->where('units.1.override', 7_550)
        ->where('units.1.amount', 7_550)
        ->where('units.2.override', null));

    $as->put($url, ['effective_from' => '2026-12', 'method' => 'by_type', 'amounts_by_type' => ['dwelling' => '200', 'commercial' => '350']]);
    $as->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('rate.amount', null)
        ->where('units.1.amount', 20_000)
        ->where('units.2.amount', 35_000));

    // Misma vigencia: se reemplaza, no se suma otra versión; el ajuste que no vino se quitó.
    expect(($this->inCondo)(fn () => AccountRate::query()->count()))->toBe(1)
        ->and(($this->inCondo)(fn () => UnitRateOverride::query()->count()))->toBe(0);
});

it('cada mes usa la versión vigente; las anteriores no cambian', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $url = "/condominio/cobranza/tarifas/{$this->expen->id}";

    $as->put($url, ['effective_from' => '2026-06', 'method' => 'fixed', 'amount' => '100']);
    $as->put($url, ['effective_from' => '2027-01', 'method' => 'fixed', 'amount' => '120']);

    $as->get($url)->assertInertia(fn (Assert $page) => $page->where('month', '2026-12')->where('rate.effective_from', '2026-06')->where('units.0.amount', 10_000));
    $as->get("{$url}?mes=2027-03")->assertInertia(fn (Assert $page) => $page->where('rate.effective_from', '2027-01')->where('units.0.amount', 12_000));
    $as->get("{$url}?mes=2026-05")->assertInertia(fn (Assert $page) => $page->where('rate', null)->where('units.0.amount', null));

    $as->get('/condominio/cobranza/tarifas')->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/rates/index')
        ->where('accounts.0.code', 'EXPEN')
        ->where('accounts.0.current.amount', 10_000)
        ->where('accounts.0.next_from', '2027-01'));
});

it('quitar una versión vuelve a la anterior', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $url = "/condominio/cobranza/tarifas/{$this->expen->id}";
    $as->put($url, ['effective_from' => '2026-06', 'method' => 'fixed', 'amount' => '100']);
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '120', 'overrides' => [$this->a101->id => '1']]);
    $december = ($this->inCondo)(fn () => AccountRate::query()->where('effective_from', '2026-12-01')->sole());

    $as->delete("{$url}/{$december->id}")->assertRedirect($url);

    $as->get($url)->assertInertia(fn (Assert $page) => $page->where('rate.effective_from', '2026-06')->where('units.0.amount', 10_000));
    expect(($this->inCondo)(fn () => UnitRateOverride::query()->count()))->toBe(0);
});

it('valida montos, mes, forma y que los ajustes sean de unidades que cobran', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $url = "/condominio/cobranza/tarifas/{$this->expen->id}";
    $common = ($this->inCondo)(fn () => Unit::query()->where('code', 'PISCINA')->sole());

    $as->put($url, ['effective_from' => '2026-13', 'method' => 'fixed', 'amount' => '1'])->assertSessionHasErrors('effective_from');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'otro', 'amount' => '1'])->assertSessionHasErrors('method');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed'])->assertSessionHasErrors('amount');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '-5'])->assertSessionHasErrors('amount');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1.999'])->assertSessionHasErrors('amount');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'by_type', 'amounts_by_type' => ['dwelling' => '1']])->assertSessionHasErrors('amounts_by_type.commercial');
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1', 'overrides' => [$this->a101->id => 'diez']])->assertSessionHasErrors("overrides.{$this->a101->id}");
    $as->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1', 'overrides' => [$common->id => '5']])
        ->assertSessionHasErrors(['overrides' => 'Hay ajustes para unidades que no reciben cargos en este condominio.']);

    expect(($this->inCondo)(fn () => AccountRate::query()->count()))->toBe(0);
});

it('la base exige que la vigencia empiece el primer día del mes', function () {
    ($this->inCondo)(fn () => AccountRate::query()->create([
        'account_id' => $this->expen->id, 'effective_from' => '2026-12-15', 'method' => RateMethod::Fixed, 'amount' => 1,
    ]));
})->throws(QueryException::class);

it('una cuenta con tarifas no se borra; una inactiva no recibe tarifas nuevas', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $agua = ($this->inCondo)(fn () => Account::factory()->create(['code' => 'AGUA']));
    $as->put("/condominio/cobranza/tarifas/{$agua->id}", ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '10']);

    $as->get("/condominio/cobranza/cuentas/{$agua->id}/editar")->assertInertia(fn (Assert $page) => $page->where('can.delete', false));
    $as->delete("/condominio/cobranza/cuentas/{$agua->id}")->assertForbidden();

    ($this->inCondo)(fn () => $agua->update(['is_active' => false]));
    $as->get("/condominio/cobranza/tarifas/{$agua->id}")->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    $as->put("/condominio/cobranza/tarifas/{$agua->id}", ['effective_from' => '2027-01', 'method' => 'fixed', 'amount' => '10'])->assertForbidden();
});

it('directorio ve las tarifas sin cambiarlas; guardia y propietario no entran', function () {
    $board = ($this->as)(CondominiumRole::Board);
    $url = "/condominio/cobranza/tarifas/{$this->expen->id}";

    $board->get('/condominio/cobranza/tarifas')->assertOk();
    $board->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    $board->put($url, ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1'])->assertForbidden();

    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/tarifas')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get($url)->assertForbidden();
});

it('no muestra ni toca tarifas de otro condominio, ni ajusta sus unidades', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    [$otherExpen, $otherUnit] = $this->tenant->run($other->id, fn () => [Account::query()->sole(), Unit::factory()->create(['code' => 'B-1'])]);
    $otherRate = $this->tenant->run($other->id, fn () => AccountRate::query()->create([
        'account_id' => $otherExpen->id, 'effective_from' => '2026-12-01', 'method' => RateMethod::Fixed, 'amount' => 1,
    ]));
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get("/condominio/cobranza/tarifas/{$otherExpen->id}")->assertNotFound();
    $as->put("/condominio/cobranza/tarifas/{$otherExpen->id}", ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1'])->assertNotFound();
    $as->delete("/condominio/cobranza/tarifas/{$otherExpen->id}/{$otherRate->id}")->assertNotFound();
    // La versión del otro condominio tampoco se alcanza desde una cuenta propia.
    $as->delete("/condominio/cobranza/tarifas/{$this->expen->id}/{$otherRate->id}")->assertNotFound();
    $as->put("/condominio/cobranza/tarifas/{$this->expen->id}", ['effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '1', 'overrides' => [$otherUnit->id => '5']])
        ->assertSessionHasErrors('overrides');

    $as->get('/condominio/cobranza/tarifas')->assertInertia(fn (Assert $page) => $page->where('accounts', fn ($accounts) => count($accounts) === 1));
    expect($this->tenant->run($other->id, fn () => AccountRate::query()->count()))->toBe(1);
});

it('la tarifa y sus ajustes quedan en la auditoría', function () {
    ($this->as)(CondominiumRole::Admin)->put("/condominio/cobranza/tarifas/{$this->expen->id}", [
        'effective_from' => '2026-12', 'method' => 'fixed', 'amount' => '100', 'overrides' => [$this->a101->id => '50'],
    ]);

    $types = DB::table('activity_log')->where('condominium_id', $this->condominium->id)
        ->whereIn('subject_type', [(new AccountRate)->getMorphClass(), (new UnitRateOverride)->getMorphClass()])
        ->pluck('event')->all();

    expect($types)->toBe(['created', 'created']);
});
