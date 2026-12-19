<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * B8 para E1: el administrador del condominio A no ve ni toca cuentas del B, aunque conozca los ids.
 */

beforeEach(function () {
    $tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    app(EnsureSystemAccounts::class)->handle($this->a->id);
    app(EnsureSystemAccounts::class)->handle($this->b->id);
    $this->adminA = User::factory()->create();
    app(AddMember::class)->handle($this->a, $this->adminA, CondominiumRole::Admin);

    $this->accountB = $tenant->run($this->b->id, fn () => Account::factory()->create(['code' => 'AGUAB', 'name' => 'Agua B']));
    $this->expenB = $tenant->run($this->b->id, fn () => Account::query()->where('code', 'EXPEN')->sole());

    $this->asAdminA = fn () => $this->actingAs($this->adminA)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
});

it('no muestra cuentas de otro condominio', function () {
    ($this->asAdminA)()->get('/condominio/cobranza/cuentas')
        ->assertInertia(fn (Assert $page) => $page->where('accounts.total', 1)->where('accounts.data.0.code', 'EXPEN'));

    ($this->asAdminA)()->get('/condominio/cobranza/cuentas?q=AGUAB')
        ->assertInertia(fn (Assert $page) => $page->where('accounts.total', 0));
});

it('no abre, edita ni borra una cuenta de otro condominio', function () {
    foreach ([$this->accountB->id, $this->expenB->id] as $id) {
        ($this->asAdminA)()->get("/condominio/cobranza/cuentas/{$id}/editar")->assertNotFound();
        ($this->asAdminA)()->put("/condominio/cobranza/cuentas/{$id}", ['code' => 'ROBADA', 'name' => 'X', 'type' => 'income'])->assertNotFound();
        ($this->asAdminA)()->delete("/condominio/cobranza/cuentas/{$id}")->assertNotFound();
    }

    $codes = app(TenantContext::class)->run($this->b->id, fn () => Account::query()->orderBy('code')->pluck('code')->all());
    expect($codes)->toBe(['AGUAB', 'EXPEN']);
});
