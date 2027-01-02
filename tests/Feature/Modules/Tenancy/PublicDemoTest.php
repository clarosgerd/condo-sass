<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Actions\SubmitSubscriptionReceipt;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/*
 * LP2: «Probá la demo» entra con un clic a la Demo desde la página comercial. Como las cuentas
 * @prueba.test las comparte todo el que la prueba, no cambian la cuenta; y la Demo no le escribe a
 * nadie de afuera.
 */

beforeEach(function () {
    Notification::fake();
    config(['platform.demo.public' => true]);

    $this->demo = Organization::factory()->create([
        'name' => 'Administradora Demo',
        'plan_id' => Plan::query()->where('is_demo', true)->value('id'),
    ]);
    $this->condominium = Condominium::factory()->create(['organization_id' => $this->demo->id]);

    $this->admin = User::factory()->create(['name' => 'Ana Administradora', 'email' => 'admin@prueba.test']);
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    app(AddOrganizationManager::class)->handle($this->demo, 'admin@prueba.test');
    $this->guard = User::factory()->create(['email' => 'guardia@prueba.test']);
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);

    $this->asAdmin = fn () => $this->actingAs($this->admin)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
});

it('la página comercial ofrece la demo y entra con un clic', function () {
    $this->get('/')->assertOk()->assertSee('id="demo"', false)->assertSee(route('demo.login', 'guardia'), false);

    $this->post('/demo/admin')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->admin);

    $this->post('/demo/guardia')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->guard);
});

it('cierra la sesión de una cuenta real antes de entrar', function () {
    $real = User::factory()->create();

    $this->actingAs($real)->post('/demo/admin')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->admin);
});

it('sin DEMO_PUBLIC, sin la Demo o con otro rol no entra', function () {
    $this->post('/demo/superadmin')->assertNotFound();

    config(['platform.demo.public' => false]);
    $this->post('/demo/admin')->assertNotFound();
    $this->get('/')->assertDontSee('id="demo"', false);

    config(['platform.demo.public' => true]);
    $this->demo->update(['plan_id' => Plan::query()->where('is_demo', false)->value('id')]);
    $this->post('/demo/admin')->assertNotFound();
    $this->assertGuest();
});

it('tiene límite de intentos', function () {
    foreach (range(1, 10) as $i) {
        $this->post('/demo/guardia')->assertRedirect();
    }

    $this->post('/demo/guardia')->assertTooManyRequests();
});

it('las cuentas de la demo no cambian la cuenta', function () {
    ($this->asAdmin)()->from('/settings/profile')
        ->patch('/settings/profile', ['name' => 'Otro nombre', 'email' => 'otro@ejemplo.bo'])
        ->assertRedirect('/settings/profile');
    expect($this->admin->fresh())->name->toBe('Ana Administradora')->email->toBe('admin@prueba.test');

    ($this->asAdmin)()->from('/settings/security')
        ->put('/settings/password', ['current_password' => 'password', 'password' => 'nueva-clave-123', 'password_confirmation' => 'nueva-clave-123'])
        ->assertRedirect('/settings/security');

    ($this->asAdmin)()->delete('/settings/profile', ['password' => 'password'])->assertRedirect();
    expect($this->admin->fresh())->not->toBeNull();

    ($this->asAdmin)()->postJson('/user/two-factor-authentication')->assertForbidden();
    ($this->asAdmin)()->postJson('/user/passkeys')->assertForbidden();
    ($this->asAdmin)()->postJson('/settings/notifications/device', ['token' => 'x'])->assertForbidden();
    expect($this->admin->fresh()->two_factor_secret)->toBeNull();
});

it('una cuenta real sí cambia su perfil', function () {
    $real = User::factory()->create(['name' => 'Rosa']);

    $this->actingAs($real)->patch('/settings/profile', ['name' => 'Rosa Quispe', 'email' => $real->email])->assertSessionHasNoErrors();

    expect($real->fresh()->name)->toBe('Rosa Quispe');
});

it('en la demo solo se invitan cuentas @prueba.test', function () {
    ($this->asAdmin)()->post('/condominio/invitaciones', ['email' => 'alguien@gmail.com', 'role' => 'guard'])
        ->assertSessionHasErrors('email');

    ($this->asAdmin)()->post('/condominio/invitaciones', ['email' => 'nuevo@prueba.test', 'role' => 'guard'])
        ->assertSessionHasNoErrors();
});

it('fuera de la demo se invita a cualquier correo', function () {
    $other = Condominium::factory()->create();
    $admin = User::factory()->create();
    app(AddMember::class)->handle($other, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $other->id])
        ->post('/condominio/invitaciones', ['email' => 'alguien@gmail.com', 'role' => 'guard'])
        ->assertSessionHasNoErrors();
});

it('la demo no escribe al soporte ni paga el plan', function () {
    ($this->asAdmin)()->withHeader('User-Agent', 'Navegador de prueba')->post('/soporte', [
        'organization_id' => $this->demo->id, 'kind' => 'bug', 'priority' => 'high',
        'subject' => 'Hola', 'body' => 'Esto es una prueba desde la demo.',
    ])->assertForbidden();

    ($this->asAdmin)()->post("/mi-administradora/{$this->demo->id}/pagar")->assertSessionHasErrors('payment');

    expect(fn () => app(SubmitSubscriptionReceipt::class)->handle($this->demo, [], $this->admin->id))
        ->toThrow(ValidationException::class);
});

it('la demo se reinicia todos los días a las 03:00', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'plataforma:reiniciar-demo'));

    expect($event?->expression)->toBe('0 3 * * *');
});
