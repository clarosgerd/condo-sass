<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SD1 (ACC-21): los proveedores que recomienda la administración. Los residentes ven nombre, rubro,
 * contacto, teléfono y la nota para ellos; nunca el NIT, el correo, las notas internas ni egresos.
 */

beforeEach(function () {
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->board = ($this->member)(CondominiumRole::Board);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->rosa = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => 'Rosa Vecina', 'email' => Str::random(6).'@example.test', 'relation' => 'owner', 'is_primary' => true]))->user;
    $this->rosa->forceFill(['email_verified_at' => now()])->save();
    $this->plumber = ['name' => 'Plomería Los Pinos', 'nit' => '1234567', 'contact_name' => 'Don Ramiro', 'phone' => '71112233', 'email' => 'pinos@example.test', 'notes' => 'Le debemos la factura de noviembre', 'is_active' => true, 'category' => 'plumbing', 'recommended' => true, 'public_note' => 'Atiende fines de semana'];
    $this->directory = function (User $user, string $query = ''): array {
        $props = [];
        ($this->login)($user)->get('/condominio/proveedores-recomendados'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

        return $props;
    };
});

it('la administración lo recomienda con rubro y teléfono; el residente ve solo lo necesario', function () {
    ($this->login)($this->admin)->post('/condominio/cobranza/proveedores', [...$this->plumber, 'phone' => '', 'category' => ''])
        ->assertSessionHasErrors(['phone' => 'Para recomendarlo hace falta el teléfono.', 'category' => 'Para recomendarlo elegí el rubro.']);
    ($this->login)($this->admin)->post('/condominio/cobranza/proveedores', $this->plumber)->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post('/condominio/cobranza/proveedores', ['name' => 'Electricidad del Valle', 'phone' => '2222200', 'category' => 'electrical', 'is_active' => true]);
    ($this->login)($this->admin)->post('/condominio/cobranza/proveedores', ['name' => 'Gas Ya', 'phone' => '70000000', 'category' => 'gas', 'recommended' => true]);
    ($this->in)(fn () => Supplier::query()->create(['name' => 'Otro condominio', 'phone' => '1', 'category' => 'plumbing', 'recommended' => true]), $this->b);

    $seen = ($this->directory)($this->rosa);
    expect($seen['suppliers'])->toBe([[
        'id' => ($this->in)(fn () => Supplier::query()->where('name', 'Plomería Los Pinos')->value('id')),
        'name' => 'Plomería Los Pinos', 'category' => 'plumbing', 'category_label' => 'Plomería',
        'contact_name' => 'Don Ramiro', 'phone' => '71112233', 'public_note' => 'Atiende fines de semana',
    ]])->and($seen['categories'])->toBe([['value' => 'plumbing', 'label' => 'Plomería']])
        ->and($seen['can'])->toBe(['manage' => false]);
    expect(($this->directory)($this->rosa, '?rubro=gas')['suppliers'])->toBe([])
        ->and(($this->directory)($this->admin)['can'])->toBe(['manage' => true]);

    ($this->login)($this->board)->get('/condominio/proveedores-recomendados')->assertForbidden();
    ($this->login)($this->guard)->get('/condominio/proveedores-recomendados')->assertForbidden();

    // Al editar, la administración ve rubro y nota; desmarcarlo lo saca de la lista.
    $plumber = ($this->in)(fn () => Supplier::query()->where('name', 'Plomería Los Pinos')->firstOrFail());
    ($this->login)($this->admin)->get("/condominio/cobranza/proveedores/{$plumber->id}/editar")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('supplier.category', 'plumbing')->where('supplier.recommended', true)->has('categories', 13));
    ($this->login)($this->admin)->put("/condominio/cobranza/proveedores/{$plumber->id}", [...$this->plumber, 'recommended' => false])->assertSessionHasNoErrors();
    expect(($this->directory)($this->rosa)['suppliers'])->toBe([]);
});

it('la base no deja recomendar sin teléfono', function () {
    ($this->in)(fn () => Supplier::query()->create(['name' => 'Sin teléfono', 'phone' => null, 'category' => 'gas', 'recommended' => true]));
})->throws(QueryException::class);

it('la app lista los recomendados por rubro', function () {
    ($this->in)(function () {
        Supplier::query()->create(['name' => 'Plomería Los Pinos', 'phone' => '71112233', 'category' => 'plumbing', 'recommended' => true, 'nit' => '123']);
        Supplier::query()->create(['name' => 'Cerrajería 24 horas', 'phone' => '76655443', 'category' => 'locksmith', 'recommended' => true]);
    });
    $api = function (User $user, string $uri): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->getJson('/api/v1/'.$uri, ['X-Condominium-Id' => (string) $this->a->id]);
    };

    $api($this->rosa, 'suppliers/recommended')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Plomería Los Pinos')->assertJsonMissingPath('data.0.nit');
    $api($this->rosa, 'suppliers/recommended?category=locksmith')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.phone', '76655443');
    $api($this->board, 'suppliers/recommended')->assertForbidden();
});
