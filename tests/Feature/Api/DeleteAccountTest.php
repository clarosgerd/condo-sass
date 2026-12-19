<?php

declare(strict_types=1);

use App\Models\DeviceToken;
use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Audit\Activity;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * D7: eliminar la cuenta anonimiza y revoca todo; no borra la fila.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();

    // Ana es propietaria en A y, además, de la directiva en B (sin vivienda).
    $this->tenant->run($this->a->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.bo', 'relation' => 'owner', 'is_primary' => true]);
        $other = Unit::factory()->create(['code' => 'A-102']);
        app(AddResident::class)->handle($other, ['name' => 'Luis', 'email' => 'luis@ejemplo.bo', 'relation' => 'tenant']);
    });

    $this->ana = User::query()->where('email', 'ana@ejemplo.bo')->sole();
    $this->ana->forceFill(['password' => 'secreta-123', 'email_verified_at' => now()])->save();
    $this->tenant->run($this->b->id, fn () => app(AddMember::class)->handle($this->b, $this->ana, CondominiumRole::Board));

    $this->token = $this->ana->createToken('iPhone')->plainTextToken;
    $this->withToken($this->token)->postJson('/api/v1/devices', ['platform' => 'ios', 'token' => 'fcm-ana'])->assertCreated();
    $this->ana->createToken('Tablet');
    DB::table('sessions')->insert(['id' => 'web-ana', 'user_id' => $this->ana->id, 'payload' => '', 'last_activity' => time()]);
    app('auth')->forgetGuards();
});

function deleteMe(array $body = ['password' => 'secreta-123']): TestResponse
{
    return test()->withToken(test()->token)->deleteJson('/api/v1/me', $body);
}

it('anonimiza la cuenta y revoca sesiones, tokens push y sesiones web', function () {
    deleteMe()->assertNoContent();

    $ana = $this->ana->fresh();

    expect($ana)->not->toBeNull()
        ->and($ana->name)->toBe('Cuenta eliminada')
        ->and($ana->email)->toBe("eliminada-{$ana->id}@cuentas.invalid")
        ->and($ana->email_verified_at)->toBeNull()
        ->and($ana->anonymized_at)->not->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(DeviceToken::query()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $ana->id)->count())->toBe(0);

    app('auth')->forgetGuards();
    $this->withToken($this->token)->getJson('/api/v1/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', ['email' => 'ana@ejemplo.bo', 'password' => 'secreta-123', 'device_name' => 'iPhone'])->assertUnprocessable();
});

it('deja los condominios: sin viviendas, sin roles y con la membresía inactiva', function () {
    deleteMe()->assertNoContent();

    expect(Membership::query()->where('user_id', $this->ana->id)->pluck('status')->unique()->all())->toBe([Membership::STATUS_INACTIVE]);

    foreach ([$this->a, $this->b] as $condominium) {
        $this->tenant->run($condominium->id, function () {
            expect(UnitResident::query()->where('user_id', $this->ana->id)->count())->toBe(0)
                ->and($this->ana->fresh()->getRoleNames()->all())->toBe([]);
        });
    }

    // Los demás residentes no se tocan.
    $this->tenant->run($this->a->id, fn () => expect(UnitResident::query()->count())->toBe(1));
});

it('queda en la auditoría de cada condominio', function () {
    deleteMe()->assertNoContent();

    $events = fn (Condominium $c) => Activity::query()->where('condominium_id', $c->id)->where('created_at', '>=', now()->subMinute())->pluck('event')->all();

    expect($events($this->a))->toContain('deleted', 'role_removed')
        ->and($events($this->b))->toContain('role_removed');
});

it('pide la contraseña correcta', function () {
    deleteMe(['password' => 'otra'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.fields.password.0', 'La contraseña es incorrecta.');

    deleteMe([])->assertUnprocessable();

    expect($this->ana->fresh()->anonymized_at)->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(2);
});

it('una cuenta de superadmin no se elimina', function () {
    $this->ana->forceFill(['is_superadmin' => true])->save();

    deleteMe()->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    expect($this->ana->fresh()->anonymized_at)->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(2);
});

it('desde la web hace la misma baja y no borra la fila', function () {
    $this->withoutToken();
    // El beforeEach usó la API; un request web real arranca con el guard web.
    app('auth')->shouldUse('web');
    app('auth')->forgetGuards();

    $this->actingAs($this->ana)
        ->delete(route('profile.destroy'), ['password' => 'secreta-123'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();

    expect($this->ana->fresh()?->anonymized_at)->not->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(Membership::query()->where('user_id', $this->ana->id)->where('status', Membership::STATUS_ACTIVE)->count())->toBe(0);
});

it('desde la web, el superadmin ve el error y sigue con su sesión', function () {
    $this->ana->forceFill(['is_superadmin' => true])->save();
    $this->withoutToken();
    // El beforeEach usó la API; un request web real arranca con el guard web.
    app('auth')->shouldUse('web');

    $this->actingAs($this->ana)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'secreta-123'])
        ->assertSessionHasErrors(['password' => 'Una cuenta de superadmin no se puede eliminar.'])
        ->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($this->ana);
});
