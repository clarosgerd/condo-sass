<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\DeleteAccount;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\UpdateAccount;
use App\Modules\Billing\Exceptions\SystemAccountLocked;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\CreateCondominium;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * E1 (BIL-01): catálogo de cuentas de cobranza.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->inCondominium = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
});

it('un condominio nuevo nace con su cuenta EXPEN de sistema', function () {
    $condominium = app(CreateCondominium::class)->handle(Organization::factory()->create(), [
        'name' => 'Nuevo', 'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz', 'unit_label' => 'vivienda',
    ]);

    $account = $this->tenant->run($condominium->id, fn () => Account::query()->sole());

    expect($account->code)->toBe('EXPEN')
        ->and($account->name)->toBe('Expensas')
        ->and($account->is_system)->toBeTrue()
        ->and($account->is_active)->toBeTrue();
});

it('asegurar las cuentas de sistema es idempotente y respeta el nombre', function () {
    ($this->inCondominium)(fn () => Account::query()->where('code', 'EXPEN')->sole()->update(['name' => 'Expensas comunes']));

    app(EnsureSystemAccounts::class)->handle($this->condominium->id);

    $accounts = ($this->inCondominium)(fn () => Account::query()->get());

    expect($accounts)->toHaveCount(1)
        ->and($accounts->sole()->name)->toBe('Expensas comunes');
});

it('lista las cuentas con las de sistema primero', function () {
    ($this->inCondominium)(fn () => Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']));

    ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/cuentas')
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/accounts/index')
            ->where('accounts.total', 2)
            ->where('accounts.data.0.code', 'EXPEN')
            ->where('accounts.data.0.is_system', true)
            ->where('accounts.data.1.code', 'AGUA')
            ->where('can.create', true));
});

it('crea una cuenta con el código en mayúsculas', function () {
    ($this->as)(CondominiumRole::Accountant)->post('/condominio/cobranza/cuentas', [
        'code' => ' extra ', 'name' => 'Cuotas extraordinarias', 'type' => 'income', 'is_active' => '1',
    ])->assertRedirect('/condominio/cobranza/cuentas');

    $account = ($this->inCondominium)(fn () => Account::query()->where('code', 'EXTRA')->sole());

    expect($account->name)->toBe('Cuotas extraordinarias')
        ->and($account->is_system)->toBeFalse();
});

it('valida el código: único en el condominio y sin espacios', function () {
    $as = ($this->as)(CondominiumRole::Admin);

    $as->post('/condominio/cobranza/cuentas', ['code' => 'EXPEN', 'name' => 'Otra', 'type' => 'income'])
        ->assertSessionHasErrors(['code' => 'Ya hay una cuenta con ese código en este condominio.']);
    $as->post('/condominio/cobranza/cuentas', ['code' => 'MI CUENTA', 'name' => 'Otra', 'type' => 'income'])
        ->assertSessionHasErrors('code');
    $as->post('/condominio/cobranza/cuentas', ['code' => 'OTRA', 'name' => 'Otra', 'type' => 'transferencia'])
        ->assertSessionHasErrors('type');
});

it('el mismo código puede existir en otro condominio', function () {
    $otro = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($otro->id);

    ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/cuentas', ['code' => 'AGUA', 'name' => 'Agua', 'type' => 'income'])
        ->assertSessionHasNoErrors();
    $this->tenant->run($otro->id, fn () => Account::factory()->create(['code' => 'AGUA']));

    expect(Account::query()->withoutGlobalScopes()->where('code', 'AGUA')->count())->toBe(2);
});

it('edita una cuenta común', function () {
    $account = ($this->inCondominium)(fn () => Account::factory()->create(['code' => 'AGUA']));

    ($this->as)(CondominiumRole::Admin)->put("/condominio/cobranza/cuentas/{$account->id}", [
        'code' => 'AGUA2', 'name' => 'Agua potable', 'type' => 'expense', 'is_active' => '0',
    ])->assertRedirect('/condominio/cobranza/cuentas');

    $account = ($this->inCondominium)(fn () => $account->fresh());

    expect($account?->code)->toBe('AGUA2')
        ->and($account?->name)->toBe('Agua potable')
        ->and($account?->type->value)->toBe('expense')
        ->and($account?->is_active)->toBeFalse();
});

it('en una cuenta de sistema solo cambia el nombre', function () {
    $expen = ($this->inCondominium)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    ($this->as)(CondominiumRole::Admin)->put("/condominio/cobranza/cuentas/{$expen->id}", [
        'code' => 'OTRO', 'name' => 'Expensas mensuales', 'type' => 'expense', 'is_active' => '0',
    ])->assertRedirect();

    $expen = ($this->inCondominium)(fn () => $expen->fresh());

    expect($expen?->code)->toBe('EXPEN')
        ->and($expen?->name)->toBe('Expensas mensuales')
        ->and($expen?->type->value)->toBe('income')
        ->and($expen?->is_active)->toBeTrue();
});

it('borra una cuenta común pero no una de sistema', function () {
    $agua = ($this->inCondominium)(fn () => Account::factory()->create(['code' => 'AGUA']));
    $expen = ($this->inCondominium)(fn () => Account::query()->where('code', 'EXPEN')->sole());
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get("/condominio/cobranza/cuentas/{$expen->id}/editar")->assertInertia(fn (Assert $page) => $page->where('can.delete', false));
    $as->delete("/condominio/cobranza/cuentas/{$expen->id}")->assertForbidden();
    $as->delete("/condominio/cobranza/cuentas/{$agua->id}")->assertRedirect('/condominio/cobranza/cuentas');

    expect(($this->inCondominium)(fn () => Account::query()->pluck('code')->all()))->toBe(['EXPEN']);
});

it('la Action tampoco cambia el código, el tipo ni el estado de una cuenta de sistema', function () {
    $expen = ($this->inCondominium)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    ($this->inCondominium)(fn () => app(UpdateAccount::class)->handle($expen, [
        'code' => 'OTRO', 'name' => 'Expensas', 'type' => 'expense', 'is_active' => false,
    ]));

    $expen = ($this->inCondominium)(fn () => $expen->fresh());

    expect($expen?->code)->toBe('EXPEN')
        ->and($expen?->type->value)->toBe('income')
        ->and($expen?->is_active)->toBeTrue();
});

it('la Action tampoco borra una cuenta de sistema', function () {
    $expen = ($this->inCondominium)(fn () => Account::query()->where('code', 'EXPEN')->sole());

    ($this->inCondominium)(fn () => app(DeleteAccount::class)->handle($expen));
})->throws(SystemAccountLocked::class);

it('la base no deja desactivar una cuenta de sistema', function () {
    ($this->inCondominium)(fn () => DB::table('accounts')->where('code', 'EXPEN')->update(['is_active' => false]));
})->throws(QueryException::class);

it('directorio solo lee; guardia y propietario no entran', function () {
    $account = ($this->inCondominium)(fn () => Account::factory()->create(['code' => 'AGUA']));

    $board = ($this->as)(CondominiumRole::Board);
    $board->get('/condominio/cobranza/cuentas')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.create', false)->where('accounts.data.1.can_update', false));
    $board->get('/condominio/cobranza/cuentas/crear')->assertForbidden();
    $board->post('/condominio/cobranza/cuentas', ['code' => 'X1', 'name' => 'X', 'type' => 'income'])->assertForbidden();
    $board->put("/condominio/cobranza/cuentas/{$account->id}", ['code' => 'X1', 'name' => 'X', 'type' => 'income'])->assertForbidden();
    $board->delete("/condominio/cobranza/cuentas/{$account->id}")->assertForbidden();

    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/cuentas')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get('/condominio/cobranza/cuentas')->assertForbidden();
});

it('registra en la auditoría el alta y el cambio de una cuenta', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $as->post('/condominio/cobranza/cuentas', ['code' => 'AGUA', 'name' => 'Agua', 'type' => 'income', 'is_active' => '1']);
    $agua = ($this->inCondominium)(fn () => Account::query()->where('code', 'AGUA')->sole());
    $as->put("/condominio/cobranza/cuentas/{$agua->id}", ['code' => 'AGUA', 'name' => 'Consumo de agua', 'type' => 'income', 'is_active' => '1']);

    $events = DB::table('activity_log')->where('subject_type', $agua->getMorphClass())->where('subject_id', $agua->id)->orderBy('id')->pluck('event')->all();

    expect($events)->toBe(['created', 'updated']);
});
